<?php
declare(strict_types=1);

namespace AI\ImageManager\Services;

use PDO;

final class DbConnectionService
{
    private static self $instance;

    private PDO $connection;

    private function __construct() {
        $this->connection = new PDO(
            ConfigurationService::getDbConfig(),
            ConfigurationService::getDbUser(),
            ConfigurationService::getDbPassword(),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ],
        );
    }

    public static function getDb(): PDO
    {
        self::$instance = new self();
        return self::$instance->connection;
    }
}
