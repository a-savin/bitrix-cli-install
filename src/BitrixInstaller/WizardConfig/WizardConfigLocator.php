<?php declare(strict_types=1);

namespace Maximaster\BitrixCliInstall\BitrixInstaller\WizardConfig;

use Exception;
use SplFileObject;

class WizardConfigLocator
{
    /** @var string[] - директории к конфигурационным файлам */
    private $configDirectories;

    public function __construct(array $configDirectories)
    {
        $this->configDirectories = $configDirectories;
    }

    /**
     * Ищет конфигурационный файл по относительному пути
     * @param string $configFilePath - относительный путь к конфигурационному файлу
     * @param array $configDirectories - дополнительные пути к конфигурационным файлам, где искать конфиг-файл
     * @param bool $useFallback - использовать дополнительные пути к конфигурационным файлам
     *
     * @return SplFileObject
     *
     * @throws Exception
     */
    public function locate(string $configFilePath, array $configDirectories = [], bool $useFallback = true): SplFileObject
    {
        //Если путь начинается с /, то скорее всего это абсолютный путь и надо сначала проверить его на существование
        if (str_starts_with($configFilePath, '/') && file_exists($configFilePath)) {
            return new SplFileObject(realpath($configFilePath));
        }

        if ($useFallback) {
            $configDirectories = array_merge($configDirectories, $this->configDirectories);
        }

        foreach ($configDirectories as $configDirectory) {
            $configPath = $configDirectory . DIRECTORY_SEPARATOR . $configFilePath;
            if (file_exists($configPath)) {
                return new SplFileObject(realpath($configPath));
            }
        }

        throw new Exception(sprintf(
            'Не удалось найти конфигурацию установки по адресу "%s" по следующим путям: %s',
            $configFilePath,
            implode(', ', $configDirectories)
        ));
    }
}
