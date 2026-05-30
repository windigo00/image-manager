<?php
declare(strict_types=1);

namespace AI\ImageManager\Services;

use PDO;

final class DbConnectionService
{
    private static ?self $instance = null;

    private PDO $connection;

    private function __construct(ConfigurationService $config, bool $useDb) {
        $this->connection = new PDO(
            $config->getDbConfig(),
            $config->getDbUser(),
            $config->getDbPassword(),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ],
        );
        if ($useDb) {
            $this->connection->prepare("USE ?;")->execute([$config->getDbName()]);
        }
    }

    public function getPDO(): PDO
    {
        return $this->connection;
    }

    public static function getDb(ConfigurationService $config, bool $useDb = true): DbConnectionService
    {
        if (self::$instance === null) {
            self::$instance = new self($config, $useDb);
        }
        return self::$instance;
    }
}
