<?php
declare(strict_types=1);

namespace Tests\Src;

use PHPUnit\Framework\TestCase;
use AI\ImageManager\Services\ConfigurationService;
use AI\ImageManager\Services\DbConnectionService;
use Exception;

abstract class ImageManagerTestCase extends TestCase
{
    private ?DbConnectionService $testConnection = null;

    protected function setUp(): void
    {
    }

    protected function getTestConnection(): DbConnectionService
    {
        if ($this->testConnection === null) {
            $this->testConnection = DbConnectionService::getDb(ConfigurationService::getInstance(), false);
        }

        return $this->testConnection;
    }
}
