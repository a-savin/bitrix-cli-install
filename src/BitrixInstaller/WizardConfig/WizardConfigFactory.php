<?php declare(strict_types=1);

namespace Maximaster\BitrixCliInstall\BitrixInstaller\WizardConfig;

use Exception;
use Maximaster\BitrixCliInstall\BitrixInstaller\WizardConfig\Parser\WizardConfigParserInterface;
use SplFileObject;

class WizardConfigFactory
{
    /** @var WizardConfigLocator */
    private $locator;

    /** @var WizardConfigParserInterface */
    private $parser;

    public function __construct(WizardConfigLocator $locator, WizardConfigParserInterface $parser)
    {
        $this->locator = $locator;
        $this->parser = $parser;
    }

    /**
     * @param string $configFilePath
     * @param array $configDirectories
     * @param bool $useFallback
     *
     * @return WizardConfig
     *
     * @throws Exception
     */
    public function createFromPath(
        string $configFilePath,
        array $configDirectories = [],
        bool $useFallback = true,
        array $overrideSubstitutions = []
    ): WizardConfig {
        $configFile = $this->findConfigFile($configFilePath)
            ?? $this->locator->locate($configFilePath, $configDirectories, $useFallback);
        return $this->parser->parse($configFile, $overrideSubstitutions);
    }

    /**
     * Поиск файла по прямому пути указанному в конфигурации и в рабочей директории
     * @param string $configFilePath
     * @return SplFileObject|null
     */
    protected function findConfigFile(string $configFilePath): ?SplFileObject
    {
        if (file_exists($configFilePath)) {
            return new SplFileObject(realpath($configFilePath));
        }

        $inWorkDir = getcwd() . DIRECTORY_SEPARATOR . $configFilePath;
        if (file_exists($inWorkDir)) {
            return new SplFileObject(realpath($inWorkDir));
        }

        return null;
    }
}
