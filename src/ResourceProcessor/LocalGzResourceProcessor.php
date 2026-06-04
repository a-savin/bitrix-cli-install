<?php declare(strict_types=1);

namespace Maximaster\BitrixCliInstall\ResourceProcessor;

use Exception;
use Maximaster\BitrixCliInstall\PathResolver;
use PharData;

class LocalGzResourceProcessor implements ResourceProcessorInterface
{
    public function supports(string $resourceUri): bool
    {
        return extension_loaded('zlib')
            && extension_loaded('phar')
            && is_file($resourceUri)
            && str_ends_with($resourceUri, '.tar.gz');
    }

    /**
     * @param string $resourceUri
     * @param string|null $workingDirectory
     *
     * @return string|null
     *
     * @throws Exception
     */
    public function process(string $resourceUri, string $workingDirectory = null): ?string
    {
        $resourceUri = PathResolver::forDir($workingDirectory)->resolve($resourceUri)->getPathname();

        exec(sprintf('tar -xzf %s -C %s 2>&1', escapeshellarg($resourceUri), escapeshellarg($workingDirectory)), $output, $returnCode);

        if ($returnCode === 1) {
            throw new Exception(sprintf('Не удалось распаковать архив (есть предупреждения) "%s": %s', $resourceUri, implode("\n", $output)));
        } elseif ($returnCode !== 0) {
            throw new Exception(sprintf('Не удалось распаковать архив "%s": %s', $resourceUri, implode("\n", $output)));
        }

        return $workingDirectory;
    }
}
