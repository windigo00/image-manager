<?php

declare(strict_types=1);

namespace AI\ImageManager\Services;

/**
 * @method static string getDbUser()
 * @method static string getDbPassword()
 * @method static string getDbConfig()
 * @method static string getThumbnailDirectory()
 * @method static int getThumbnailMaximalDimension()
 */
final class ConfigurationService
{
    private static self $instance;

    /**
     * @param array{
     *              DB_HOST: string,
     *              DB_PORT: string,
     *              DB_NAME: string,
     *              DB_USER: string,
     *              DB_PASS: string,
     *              IMAGE_SOURCE_DIR: string,
     *              NSFW_DEST_DIR: string,
     *              NSFW_DRY_RUN: string,
     *              INDEX_BATCH_SIZE: string,
     *              GALLERY_PAGE_SIZE: string,
     *              GALLERY_PER_PAGE: string,
     *              SERVER_HOST: string,
     *              SERVER_PORT: string,
     *              NSFW_SENSITIVITY: string,
     *              THUMB_DIR: string,
     *              THUMB_MAX_DIM: string,
     *              MOVES_LOG_FILE: string,
     *              PROMPT_KEYS: array<string>,
     *              NEGPROMPT_KEYS: array<string>,
     *              MODEL_KEYS: array<string>,
     *              SEED_KEYS: array<string>,
     *              STEPS_KEYS: array<string>,
     *              CFG_KEYS: array<string>,
     *              SAMPLER_KEYS: array<string>,
     *              NSFW_PATTERNS_FILE: string,
     *              NSFW_ALLOWLIST_FILE: string,
     *              NSFW_THRESHOLD: string
     *             } $cfg
     */
    public static function init(array $cfg): void
    {
        self::$instance = new self(...$cfg);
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
        private array $PROMPT_KEYS,
        private array $NEGPROMPT_KEYS,
        private array $MODEL_KEYS,
        private array $SEED_KEYS,
        private array $STEPS_KEYS,
        private array $CFG_KEYS,
        private array $SAMPLER_KEYS,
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

    /**
     * @param string $name
     * @param array<string, string> $arguments
     *
     * @return string|int|array<string>
     */
    public static function __callStatic(string $name, array $arguments)
    {
        $inst = self::getInstance();
        $privateName = $name . 'Private';
        if (!method_exists($inst, $privateName)) {
            throw new Exception("Method {$name} not supported");
        }
        if (count($arguments) > 0) {
            throw new Exception('Calls with arguments are not supported not supported');
        }
        return $inst->$privateName();
    }

    // --------------------- Database ---------------------------------

    public function getDbUserPrivate(): string
    {
        return $this->DB_USER;
    }

    public function getDbPasswordPrivate(): string
    {
        return $this->DB_PASS;
    }

    public function getDbConfigPrivate(): string
    {
        return "mysql:host={$this->DB_HOST};port={$this->DB_PORT};dbname={$this->DB_NAME};charset=utf8mb4";
    }

    // ------------------ Image Service -------------------------------

    public function getThumbnailDirectoryPrivate(): string
    {
        return $this->THUMB_DIR;
    }

    public function getThumbnailMaximalDimensionPrivate(): int
    {
        return intval($this->THUMB_MAX_DIM);
    }
}