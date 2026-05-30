<?php

declare(strict_types=1);

namespace AI\ImageManager\Services;

final class ConfigurationService
{
    private static self $instance;

    public static function init(string $configFilePath): void
    {
        self::$instance = new self(...self::parseConfigFile($configFilePath));
    }

    /**
     * @return array{
     *               DB_HOST: string,
     *               DB_PORT: string,
     *               DB_NAME: string,
     *               DB_USER: string,
     *               DB_PASS: string,
     *               IMAGE_SOURCE_DIR: string,
     *               NSFW_DEST_DIR: string,
     *               NSFW_DRY_RUN: string,
     *               INDEX_BATCH_SIZE: string,
     *               GALLERY_PAGE_SIZE: string,
     *               GALLERY_PER_PAGE: string,
     *               SERVER_HOST: string,
     *               SERVER_PORT: string,
     *               NSFW_SENSITIVITY: string,
     *               THUMB_DIR: string,
     *               THUMB_MAX_DIM: string,
     *               MOVES_LOG_FILE: string,
     *               NSFW_PATTERNS_FILE: string,
     *               NSFW_ALLOWLIST_FILE: string,
     *               NSFW_THRESHOLD: string
     *             }
     */
    private static function parseConfigFile(string $configFilePath): array
    {
        if (!file_exists($configFilePath)) {
            throw new \Exception('Error: config file does not exist.', 1);
        }
        $iniArray = parse_ini_file($configFilePath);
        if ($iniArray === false) {
            throw new \Exception('Error: config file parsing failed.', 1);
        }
        return $iniArray;
    }

    private function __construct(
        private string $DB_HOST,
        private string $DB_PORT,
        private string $DB_NAME,
        private string $DB_USER,
        private string $DB_PASS,
        private string $IMAGE_SOURCE_DIR,
        private string $NSFW_DEST_DIR,
        private string $NSFW_DRY_RUN,
        private string $INDEX_BATCH_SIZE,
        private string $GALLERY_PAGE_SIZE,
        private string $GALLERY_PER_PAGE,
        private string $SERVER_HOST,
        private string $SERVER_PORT,
        private string $NSFW_SENSITIVITY,
        private string $THUMB_DIR,
        private string $THUMB_MAX_DIM,
        private string $MOVES_LOG_FILE,
        private string $NSFW_PATTERNS_FILE,
        private string $NSFW_ALLOWLIST_FILE,
        private string $NSFW_THRESHOLD,
    )
    {
    }

    public static function getInstance(): self
    {
        return self::$instance;
    }

    public static function getInstanceFromFile(string $configFilePath): self
    {
        return new self(...self::parseConfigFile($configFilePath));
    }

    // --------------------- Database ---------------------------------

    public function getDbUser(): string
    {
        return $this->DB_USER;
    }

    public function getDbPassword(): string
    {
        return $this->DB_PASS;
    }

    public function getDbConfig(): string
    {
        return "mysql:host={$this->DB_HOST};port={$this->DB_PORT};dbname={$this->DB_NAME};charset=utf8mb4";
    }

    public function getDbName(): string
    {
        return $this->DB_NAME;
    }

    // ------------------ Image Service -------------------------------

    public function getSourceDirectory(): string
    {
        return $this->IMAGE_SOURCE_DIR;
    }

    public function getNsfwDestDirectory(): string
    {
        return $this->NSFW_DEST_DIR;
    }

    public function isNsfwDryRun(): bool
    {
        return intval($this->NSFW_DRY_RUN) === 1;
    }

    public function getThumbnailDirectory(): string
    {
        return $this->THUMB_DIR;
    }

    public function getThumbnailMaximalDimension(): int
    {
        return intval($this->THUMB_MAX_DIM);
    }

    public function getIndexBatchSize(): int
    {
        return intval($this->INDEX_BATCH_SIZE);
    }

    public function getNsfwPatternsFile(): string
    {
        return $this->NSFW_PATTERNS_FILE;
    }

    public function getNsfwAllowlistFile(): string
    {
        return $this->NSFW_ALLOWLIST_FILE;
    }
}