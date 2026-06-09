<?php

namespace Maximaster\BitrixCliInstall\BitrixRestorer;

use DOMNode;
use Exception;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;
use Maximaster\BitrixCliInstall\BitrixInstaller\WizardConfig\Enum\WizardConfigPresetEnum;
use Maximaster\BitrixCliInstall\BitrixInstaller\WizardConfig\Enum\WizardConfigStepIdEnum;
use Maximaster\BitrixCliInstall\BitrixInstaller\WizardConfig\WizardConfig;
use Maximaster\BitrixCliInstall\BitrixInstaller\WizardConfig\WizardConfigFactory;
use Maximaster\BitrixCliInstall\BitrixRestorer\Enum\BackupLocationTypeEnum;
use Maximaster\BitrixCliInstall\BitrixRestorer\Enum\BitrixRestoreStageEnum;
use Maximaster\BitrixCliInstall\BitrixRestorer\Event\RestoreFinished;
use Maximaster\BitrixCliInstall\BitrixRestorer\Event\RestoreStepFinished;
use Maximaster\BitrixCliInstall\BitrixRestorer\Event\RestoreStepPrepared;
use Maximaster\BitrixCliInstall\ResourceProcessor\ResourceProcessorInterface;
use Maximaster\CliEnt\CliEntFactory;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\DomCrawler\Crawler;

class BitrixRestorer
{
    public const RESTORE_URI = '/restore.php';

    /** @var CliEntFactory */
    private $cliEntFactory;

    /** @var ResourceProcessorInterface */
    private $restoreScriptProcessor;

    /** @var ResourceProcessorInterface */

    /** @var WizardConfigFactory */
    private $wizardConfigFactory;

    /** @var EventDispatcherInterface|null */
    private $dispatcher;

    public function __construct(
        CliEntFactory $cliEntFactory,
        ResourceProcessorInterface $restoreScriptProcessor,
        WizardConfigFactory $wizardConfigFactory,
        EventDispatcherInterface $dispatcher = null
    ) {
        $this->cliEntFactory = $cliEntFactory;
        $this->restoreScriptProcessor = $restoreScriptProcessor;
        $this->wizardConfigFactory = $wizardConfigFactory;
        $this->dispatcher = $dispatcher;
    }

    /**
     * @param BitrixRestoreConfig $config
     *
     * @throws Exception
     */
    public function restore(BitrixRestoreConfig $config)
    {
        //Скопировать /restore.php из внешнего источника - проверка кто это сможет сделать.
        if (!$this->restoreScriptProcessor->supports($config->restoreScriptUri)) {
            throw new Exception(sprintf('Формат ссылки на скрипт восстановления не поддерживается: %s', $config->restoreScriptUri));
        }

        //Копирование /restore.php из внешнего источника
        $this->restoreScriptProcessor->process($config->restoreScriptUri, $config->documentRoot->getPathname());

        $client = $this->cliEntFactory->build($config->documentRoot->getPathname());

        //Вносим ряд исправлений в restore.php
        $this->patchRestore($config);

        //Инициализация восстановления если в конфиге указан этот этап. Первая страница выбора варианта скачивания бэкапа.
        if ($this->isAllowedStep(BitrixRestoreStageEnum::INIT_RESTORE(), $config)) {
            $this->initRestore($config, $client);
        }

        $backupFormat = pathinfo($config->backupUri, PATHINFO_EXTENSION);

        $backupLocationType = parse_url($config->backupUri, PHP_URL_SCHEME)
            ? BackupLocationTypeEnum::REMOTE()
            : BackupLocationTypeEnum::LOCAL();


        if ($backupLocationType->isRemote()) {
            //Скачивание бэкапа если разрешено в конфиге
            if ($this->isAllowedStep(BitrixRestoreStageEnum::DOWNLOAD_BACKUP(), $config)) {
                $this->downloadBackup($config, $client);
            }
        } else {
            //Копирование локального бэкапа в папку сайта
            $this->copyBackup($config->backupUri, $config->documentRoot->getPathname());
        }

        //Распаковка бэкапа
        if ($this->isAllowedStep(BitrixRestoreStageEnum::UNPACK_BACKUP(), $config) && $backupFormat !== 'sql') {
            $unpackResponse = $this->unpackBackup($config, $client);
        }

        if ($this->isAllowedStep(BitrixRestoreStageEnum::RESTORE_DATABASE(), $config) && $this->backupContainsDatabase($config->backupUri)) {
            // 1. Стартовый конфиг приложения (явный --wizard-config или дефолтный default.yaml + env/CLI-подстановки)
            // 2. Параметры из ответа скрипта распаковки, если он выполнялся
            // 3. Авто-определение параметров через запрос к restore.php
            $appWizardConfig = $this->tryLoadWizardConfig($config);

            if ($appWizardConfig && $this->hasValidWizardConnectionParameters($appWizardConfig)) {
                $restoreDatabaseRequest = $this->createRestoreDatabaseRequestFromWizardConfig($config, $appWizardConfig);
            } elseif (!empty($unpackResponse) && $this->isValidConnectionParameters($unpackResponse)) {
                $restoreDatabaseRequest = $this->createRestoreDatabaseRequestFromRestoreResponse($config, $unpackResponse);
            } else {
                $connectionParameters = $this->requestConnectionParameters($config, $client);

                if (!$this->isValidConnectionParameters($connectionParameters)) {
                    throw new Exception('Не удалось определить параметры подключения к базе данных. Попробуйте указать wizardConfig с данными подключения');
                }

                $restoreDatabaseRequest = $this->createRestoreDatabaseRequestFromRestoreResponse($config, $connectionParameters);
            }

            $this->restoreDatabase($config, $client, $restoreDatabaseRequest);
        }

        $this->dispatcher && $this->dispatcher->dispatch(new RestoreFinished($config));
    }

    private function isAllowedStep(BitrixRestoreStageEnum $step, BitrixRestoreConfig $config): bool
    {
        return !in_array($step->getValue(), $config->skips);
    }

    private function backupContainsDatabase(string $backupUri): bool
    {
        return stripos(basename($backupUri), 'nosql') === false;
    }

    private function isValidConnectionParameters(array $connectionParams): bool
    {
        return isset(
            $connectionParams['DBHost'],
            $connectionParams['DBLogin'],
            $connectionParams['DBPassword'],
            $connectionParams['DBName']
        );
    }

    /**
     * @param BitrixRestoreConfig $config
     * @param BitrixRestoreStageEnum $stage
     * @param ClientInterface $client
     * @param array $payload
     * @param callable|null $handler
     *
     * @return mixed ResponseInterface или то что вернёт $handler()
     *
     * @throws Exception
     */
    private function step(
        BitrixRestoreConfig $config,
        BitrixRestoreStageEnum $stage,
        ClientInterface $client,
        array $payload = [],
        callable $handler = null
    ) {
        //Событие для визуализации процесса в консоли (заголовок и прогресс бар этапов скачивания бэкапа или восстановления базы данных)
        $this->dispatcher && $this->dispatcher->dispatch(new RestoreStepPrepared($config, $stage, $payload));

        $response = $client->post(self::RESTORE_URI, [ RequestOptions::FORM_PARAMS => $payload ]);

        $restoreResponse = $this->parseRestoreResponse($response);

        //Проверить что статус 200 и нет ошибок в теле html, которые битрикс возвращает, иначе выбросит исключение.
        $this->validateResponse($restoreResponse);

        //Событие для визуализации процесса в консоли (прогресс бар этапов скачивания бэкапа или восстановления базы данных = 100%)
        $this->dispatcher && $this->dispatcher->dispatch(new RestoreStepFinished($config, $stage, $payload, $restoreResponse));

        if ($handler) {
            $handlerResult = $handler($restoreResponse);
            return $handlerResult === null ? $response : $handlerResult;
        }

        return $response;
    }

    /**
     * Добавляет html строку с содержимым body
     * и текущий процент прогресс бара.
     * @param ResponseInterface $response
     * @return RestoreResponse
     */
    private function parseRestoreResponse(ResponseInterface $response): RestoreResponse
    {
        $responseBody = $response->getBody()->getContents();
        $crawler = new Crawler($responseBody);

        $progressBars = $crawler->filter('.progressbar-counter');

        return new RestoreResponse(
            $response,
            $responseBody,
            $progressBars->count() ? (int) $progressBars->first()->text() : null
        );
    }

    /**
     * @param ResponseInterface $response
     *
     * @throws Exception
     */
    private function validateResponse(RestoreResponse $response): void
    {
        $statusCode = $response->httpResponse->getStatusCode();
        if ($statusCode !== 200) {
            throw new Exception(sprintf('Ожидался код ответа 200, получен %d', $statusCode));
        }

        $crawler = new Crawler($response->responseBody);
        $errorNodes = $crawler->filter('[style="color:red"]');

        if (!$errorNodes->count()) {
            return;
        }

        // TODO: доработать контейнер вместо игнорирования этой ошибки?
        $errors = $errorNodes->text();
        $errors = str_replace(
            [
                'Your server is not configured for UTF-8 encoding.',
                'Please set mbstring.func_overload=2 and mbstring.internal_encoding=UTF-8 to continue.',
                // Информационное предупреждение restore.php при наличии .settings.php — не является ошибкой
                'The connection settings are read from .settings.php. If you don\'t change them, current database will be overwriten.',
            ],
            '',
            $errors
        );

        $errors = trim($errors);
        if (!$errors) {
            return;
        }

        throw new Exception(sprintf('Ошибка скрипта восстановления: %s', $errors));
    }

    /**
     * Вносит ряд исправлений в restore.php
     *
     * @param BitrixRestoreConfig $config
     *
     * @throws Exception
     */
    private function patchRestore(BitrixRestoreConfig $config)
    {
        // Заменить ВСЮ строку значением, если в сроке есть вхождение данного ключа
        $replaces = [
            // Под PHP 7.4 сыпется с огромным количеством E_DEPRECATED на стадии распаковки,
            // поэтому добавляем их в список исключений
            'error_reporting(' => 'error_reporting(E_ALL & ~E_NOTICE & ~E_STRICT & ~E_DEPRECATED);',
            // Чтобы чаще обновлялся прогресс восстановления. Чем больше число, тем быстрее пройдет распаковка бэкапа.
            // Но не должно превышать max_execution_time. Слишком маленькое значение будет чаще менять прогресс бар, но
            // будет проблема с большими архивами - не будет успевать за хит получать файлы для распаковки, которые ещё
            // не распаковались.
            'define("STEP_TIME"' => 'define("STEP_TIME", 30);',
        ];

        $restoreFile = $config->documentRoot->getPathname() . DIRECTORY_SEPARATOR . self::RESTORE_URI;
        $restoreFileContent = file_get_contents($restoreFile);

        foreach (file($restoreFile) as $restoreFileLine) {
            foreach ($replaces as $replaceMarker => $replaceValue) {
                if (strpos($restoreFileLine, $replaceMarker) !== 0) {
                    continue;
                }

                $restoreFileContent = str_replace($restoreFileLine, $replaceValue, $restoreFileContent);
            }
        }

        if (!file_put_contents($restoreFile, $restoreFileContent)) {
            throw new Exception('Не удалось сохранить изменения в restore.php');
        }
    }

    /**
     * Пустой запрос в котором Битрикс инициализирует IP_LIMIT
     *
     * @param BitrixRestoreConfig $config
     * @param ClientInterface $client
     *
     * @throws Exception
     */
    private function initRestore(BitrixRestoreConfig $config, ClientInterface $client)
    {
        $this->step($config, BitrixRestoreStageEnum::INIT_RESTORE(), $client);
    }

    /**
     * @param BitrixRestoreConfig $config
     * @param ClientInterface $client
     *
     * @throws Exception
     */
    private function downloadBackup(BitrixRestoreConfig $config, ClientInterface $client): void
    {
        $payload = [
            'Step'          => 2,
            'source'        => 'download',
            'arc_down_url'  => $config->backupUri,
            'continue'      => 'Y',
        ];

        while (true) {
            $payload = $this->step(
                $config,
                BitrixRestoreStageEnum::DOWNLOAD_BACKUP(),
                $client,
                $payload,
                [$this, 'collectNextPayload']
            );

            if (isset($payload['source']) && $payload['source'] === 'download') {
                continue;
            }

            break;
        }
    }

    /**
     * @param BitrixRestoreConfig $config
     * @param ClientInterface $client
     *
     * @return array
     *
     * @throws Exception
     */
    private function unpackBackup(BitrixRestoreConfig $config, ClientInterface $client): array
    {
        $backupUrlUri = parse_url($config->backupUri, PHP_URL_PATH);
        if (!$backupUrlUri) {
            throw new Exception(sprintf('Не удалось определить имя файла по URI: "%s"', $config->backupUri));
        }

        $fixedPayload = $payload = array_filter([
            'Step' => 2,
            'arc_name' => basename($backupUrlUri),
            'EncryptKey' => $config->encryptKey,
        ]);

        while (true) {
            /**
             * Получаем респонс с последнего запроса, т.к. процесс распаковки происходит не за один хит.
             * И передаем в следующий хит пока не получим полностью распакованный бэкап или ошибку
             * @var array $payload
             */
            $payload = $this->step(
                $config,
                BitrixRestoreStageEnum::UNPACK_BACKUP(),
                $client,
                $fixedPayload + $payload,
                [$this, 'collectNextPayload']
            );

            // Прогресс распаковки
            if (!empty($payload['DataSize'])) {
                if (((int) $payload['Block'] < (int) $payload['DataSize'])) {
                    continue;
                }
            }

            // Прогресс очистки результатов
            if (!empty($payload['clear'])) {
                continue;
            }

            $hasProgressFields = array_key_exists('Block', $payload) && array_key_exists('DataSize', $payload);
            if (($hasProgressFields && ((int) $payload['Block'] < (int) $payload['DataSize']))
                || !empty($payload['clear'])
            ) {
                continue;
            }

            break;
        }

        return $payload;
    }

    /*
     * Подготавливает данные для следующего запроса - собирает данные из формы
     */
    private function collectNextPayload(RestoreResponse $response): array
    {
        $crawler = new Crawler($response->responseBody);

        $payload = [];
        foreach ($crawler->filter('form[name="restore"] input') as $input) {
            $nameAttr = $input->attributes->getNamedItem('name');
            $valueAttr = $input->attributes->getNamedItem('value');
            if ($nameAttr && $valueAttr && $nameAttr instanceof DOMNode && $valueAttr instanceof DOMNode) {
                $payload[ $nameAttr->nodeValue ] = $valueAttr->nodeValue;
            }
        }

        return $payload;
    }

    private function createRestoreDatabaseRequestFromRestoreResponse(
        BitrixRestoreConfig $config,
        array $unpackResponsePayload
    ): RestoreDatabaseRequest {
        $connectionParams = [];
        foreach ($unpackResponsePayload as $field => $value) {
            if (strpos($field, 'DB') === 0) {
                $connectionParams[$field] = $value;
            }
        }

        return new RestoreDatabaseRequest(
            $this->createDumpNameFromBackupUri($config->backupUri),
            $connectionParams['DBHost'],
            $connectionParams['DBLogin'],
            $connectionParams['DBPassword'],
            $connectionParams['DBName']
        );
    }

    /**
     * Пытается загрузить wizard config — явный из $config->wizardConfig или дефолтный default.yaml.
     * Возвращает null если файл не найден.
     */
    private function tryLoadWizardConfig(BitrixRestoreConfig $config): ?WizardConfig
    {
        $configPath = $config->wizardConfig ?? WizardConfigPresetEnum::DEFAULT;
        try {
            return $this->wizardConfigFactory->createFromPath(
                $configPath,
                [getcwd(), $config->documentRoot->getPathname()],
                true,
                $config->configSubstitutions
            );
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Проверяет что в wizard config заполнены параметры подключения к БД.
     */
    private function hasValidWizardConnectionParameters(WizardConfig $wizardConfig): bool
    {
        $step = $wizardConfig->findFirstStepOfId(WizardConfigStepIdEnum::CREATE_DATABASE());
        if (!$step) {
            return false;
        }

        $payload = $step->payload();
        return !empty($payload['__wiz_host'])
            && !empty($payload['__wiz_user'])
            && !empty($payload['__wiz_database']);
    }

    /**
     * Создание запроса на восстановление БД из wizard config.
     * @throws Exception
     */
    private function createRestoreDatabaseRequestFromWizardConfig(
        BitrixRestoreConfig $config,
        WizardConfig $wizardConfig
    ): RestoreDatabaseRequest {
        $connectionParams = $wizardConfig->getFirstStepOfId(WizardConfigStepIdEnum::CREATE_DATABASE())->payload();

        return new RestoreDatabaseRequest(
            $this->createDumpNameFromBackupUri($config->backupUri),
            $connectionParams['__wiz_host'],
            $connectionParams['__wiz_user'],
            $connectionParams['__wiz_password'],
            $connectionParams['__wiz_database']
        );
    }

    /**
     * //Подготавливает путь к sql файлу бэкапа БД.
     * @param string $backupUri
     * @return string
     */
    private function createDumpNameFromBackupUri(string $backupUri): string
    {
        if (pathinfo($backupUri, PATHINFO_EXTENSION) === 'sql') {
            return $backupUri;
        }

        $fileName = basename($backupUri);
        foreach (['.tar.gz', '.enc.gz'] as $ext) {
            if (substr($fileName, -strlen($ext)) === $ext) {
                return substr($fileName, 0, -strlen($ext)) . '.sql';
            }
        }

        return pathinfo($fileName, PATHINFO_FILENAME) . '.sql';
    }

    /**
     * @param BitrixRestoreConfig $config
     * @param ClientInterface $client
     * @param RestoreDatabaseRequest $request
     *
     * @throws Exception
     */
    private function restoreDatabase(BitrixRestoreConfig $config, ClientInterface $client, RestoreDatabaseRequest $request): void
    {
        $fixedPayload = $payload = [
            'Step' => 3,
            'dump_name' => $request->dumpName,
            'DBHost' => $request->host,
            'DBLogin' => $request->user,
            'DBPassword' => $request->password,
            'DBName' => $request->database,
        ];

        // $payload += ['d_pos' => 0];

        while (true) {
            $payload = $this->step(
                $config,
                BitrixRestoreStageEnum::RESTORE_DATABASE(),
                $client,
                $fixedPayload + $payload,
                [$this, 'collectNextPayload']
            );

            if (!array_key_exists('d_pos', $payload)) {
                break;
            }
        }
    }

    /**
     * @param BitrixRestoreConfig $config
     * @param ClientInterface $client
     *
     * @return array
     *
     * @throws Exception
     */
    private function requestConnectionParameters(BitrixRestoreConfig $config, ClientInterface $client): array
    {
        return $this->step(
            $config,
            BitrixRestoreStageEnum::REQUEST_CONNECTION_PARAMETERS(),
            $client,
            ['Step' => 2, 'source' => 'dump'],
            [$this, 'collectNextPayload']
        );
    }

    /**
     * @param string $backupUri
     * @param string $targetDirectory
     *
     * @throws Exception
     */
    private function copyBackup(string $backupUri, string $targetDirectory): void
    {
        $targetPath = $targetDirectory . DIRECTORY_SEPARATOR . basename($backupUri);

        // Случай когда бекап уже находится в публичной директории и переносить для распаковки его не нужно
        if ($backupUri === $targetPath) {
            return;
        }

        if (copy($backupUri, $targetPath) === false) {
            throw new Exception(sprintf('Не удалось скопировать бекап "%s" в директорию "%s"', $backupUri, $targetDirectory));
        }
    }
}
