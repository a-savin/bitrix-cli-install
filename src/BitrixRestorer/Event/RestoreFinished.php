<?php

namespace Maximaster\BitrixCliInstall\BitrixRestorer\Event;

use Maximaster\BitrixCliInstall\BitrixRestorer\BitrixRestoreConfig;

class RestoreFinished
{
    /** @var BitrixRestoreConfig */
    public $config;

    public function __construct(BitrixRestoreConfig $config)
    {
        $this->config = $config;
    }
}
