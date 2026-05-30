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
        $config = ConfigurationService::getInstance();
        $configProd = ConfigurationService::getInstanceFromFile(__DIR__ . '/../../config.env');
        if ($configProd->getDbName() === $config->getDbName()) {
            throw new Exception('Using production database name for tests!');
        }
        $testDbName = $config->getDbName();
        $originalDbName = $configProd->getDbName();
        unset($configProd); // so nobody uses it by accident!
        // Prepare schema
        $schema = file_get_contents(__DIR__ . '/../../schema.sql');
        if ($schema === false) {
            throw new Exception("Could not read schema.sql");
        }
        $testSchema = str_replace($originalDbName, $testDbName, $schema);
        if (strpos($testSchema, $originalDbName) !== false) {
            throw new Exception('Using production database name for tests! Rename failed!!');
        }
        try {
            // Connect to MySQL server without selecting a database
            $testConnection = $this->getTestConnection();
            $testConnection->getPDO()->exec(implode("\n", [
                sprintf('DROP DATABASE IF EXISTS `%s`;', $testDbName),
                // Replace original DB name with test DB name in schema if it exists
                // This is a simple replacement, might be risky if the name appears in strings
                // but for a schema it's usually okay.
                $testSchema,
            ]));

        } catch (Exception $e) {
            $this->fail("Failed to setup test database: " . $e->getMessage());
        }
    }

    protected function getTestConnection(): DbConnectionService
    {
        if ($this->testConnection === null) {
            $this->testConnection = DbConnectionService::getDb(ConfigurationService::getInstance(), false);
        }

        return $this->testConnection;
    }
}
