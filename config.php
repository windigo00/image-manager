<?php
// config.php - Central configuration

declare(strict_types=1);

// ---- Database ----
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'image_gallery');
define('DB_USER', 'root');
define('DB_PASS', '1111');

// ---- Directories ----
// Source: where your AI images live (recursively scanned)
define('IMAGE_SOURCE_DIR', 'D:/AI_Images');

// NSFW destination: images flagged NSFW are moved here, preserving date subfolder
// e.g. D:/AI_Images/2024-01/cool.png -> D:/AI_Images_NSFW/2024-01/cool.png
define('NSFW_DEST_DIR', 'D:/AI_Images_NSFW');

// ---- Indexing ----
// If true, NSFW moves are only logged, not executed
define('NSFW_DRY_RUN', true);

// Batch size for DB inserts (INSERT ... ON DUPLICATE KEY UPDATE)
define('INDEX_BATCH_SIZE', 500);

// Images per page in gallery
define('GALLERY_PAGE_SIZE', 48);
define('GALLERY_PER_PAGE', 48);

// ---- Server ----
define('SERVER_HOST', '0.0.0.0');
define('SERVER_PORT', 8181);

// ---- NSFW ----
define('NSFW_SENSITIVITY', 'simple');

// ---- Thumbnails ----
define('THUMB_DIR', __DIR__ . '/thumbs');
define('THUMB_MAX_DIM', 400);

// ---- Logging ----
define('MOVES_LOG_FILE', __DIR__ . '/moves.log');

// ---- PNG Metadata Keys (tEXt/iTXt chunk keywords to try) ----
// Covers Stable Diffusion WebUI, Automatic1111, ComfyUI, Midjourney, etc.
define('PROMPT_KEYS', [
    'Parameters',
    'Prompt',
    'Description',
    'Comment',
    'subject',
    'ai_prompt',
    'generative-ai-prompt',
]);

define('NEGPROMPT_KEYS', [
    'Negative prompt',
    'NegativePrompt',
    'negative-prompt',
]);

define('MODEL_KEYS', [
    'Model',
    'model',
    'model_name',
    'Model hash',
    'sd_model',
    'ai_model',
]);

define('SEED_KEYS', ['Seed', 'seed', 'seed_used']);
define('STEPS_KEYS', ['Steps', 'steps', 'inference_steps']);
define('CFG_KEYS', ['CFG scale', 'cfg_scale', 'guidance']);
define('SAMPLER_KEYS', ['Sampler', 'sampler', 'scheduler']);

// ---- NSFW Detection ----
// Path to file with one regex pattern per line
define('NSFW_PATTERNS_FILE', __DIR__ . '/nsfw_patterns.txt');
define('NSFW_ALLOWLIST_FILE', __DIR__ . '/nsfw_allowlist.txt');

// Score threshold: if weighted NSFW score >= this, image is flagged
define('NSFW_THRESHOLD', 1);

// ---- Helpers ----

function getDb(): PDO
{
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ]);
    return $pdo;
}

function loadNsfwPatterns(): array
{
    $patterns = [];
    if (!file_exists(NSFW_PATTERNS_FILE)) return $patterns;
    foreach (file(NSFW_PATTERNS_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $patterns[] = $line;
    }
    return $patterns;
}

function loadNsfwAllowlist(): array
{
    $patterns = [];
    if (!file_exists(NSFW_ALLOWLIST_FILE)) return $patterns;
    foreach (file(NSFW_ALLOWLIST_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $patterns[] = $line;
    }
    return $patterns;
}
