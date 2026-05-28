<?php
// config.php - Central configuration

declare(strict_types=1);

// ---- Helpers ----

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
