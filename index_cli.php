<?php
/**
 * index_cli.php - CLI script to recursively scan directory, read PNG metadata,
 * classify NSFW, store records in DB, and optionally move NSFW images.
 *
 * Usage:
 *   php index_cli.php                     # full scan
 *   php index_cli.php --dry-run           # log NSFW moves without executing
 *   php index_cli.php --execute-moves     # actually move NSFW images logged previously
 *   php index_cli.php --rescan            # re-read metadata for already-indexed files
 *   php index_cli.php --source /path      # override source directory
 *   php index_cli.php --nsfw-dir /path    # override NSFW destination directory
 */

declare(strict_types=1);

// Only load config and run when executed directly (not when included by tests)
if (php_sapi_name() !== 'cli' || realpath($argv[0] ?? '') !== realpath(__FILE__)) {
    return;
}

require_once __DIR__ . '/config.php';

// ---- CLI Argument Parsing ----
$opts = [
    'dry-run'       => false,
    'execute-moves' => false,
    'rescan'        => false,
    'source'        => IMAGE_SOURCE_DIR,
    'nsfw-dir'      => NSFW_DEST_DIR,
];

foreach ($argv as $i => $arg) {
    switch ($arg) {
        case '--dry-run':       $opts['dry-run'] = true; break;
        case '--execute-moves': $opts['execute-moves'] = true; break;
        case '--rescan':        $opts['rescan'] = true; break;
        case '--source':        $opts['source'] = $argv[++$i]; break;
        case '--nsfw-dir':      $opts['nsfw-dir'] = $argv[++$i]; break;
    }
}

$sourceDir    = rtrim($opts['source'], '/\\');
$nsfwDestDir  = rtrim($opts['nsfw-dir'], '/\\');
$dryRun       = $opts['dry-run'] || NSFW_DRY_RUN;

if ($opts['execute-moves']) {
    executePendingMoves();
    exit(0);
}

// ---- Bootstrap ----
$pdo = getDb();
$nsfwPatterns = loadNsfwPatterns();
$nsfwAllowlist = loadNsfwAllowlist();

if (!is_dir($sourceDir)) {
    fwrite(STDERR, "ERROR: Source directory does not exist: $sourceDir\n");
    exit(1);
}

ensureNsfwDirExists($nsfwDestDir);

// ---- Collect Image Files ----
fwrite(STDERR, "Scanning: {$sourceDir}\n");
$imageFiles = collectImageFiles($sourceDir);
$total = count($imageFiles);
fwrite(STDERR, "Found {$total} image files.\n\n");

if ($total === 0) {
    fwrite(STDERR, "Nothing to index.\n");
    exit(0);
}

// ---- Process ----
$processed = 0;
$indexed   = 0;
$skipped   = 0;
$nsfwCount = 0;
$batch     = [];

$stmtInsert = $pdo->prepare("
    INSERT INTO images (
        file_path, file_name, file_size, width, height,
        prompt, negative_prompt, model, seed, steps, cfg_scale, sampler,
        nsfw_flag, nsfw_reason, nsfw_score, indexed_at
    ) VALUES (
        :fp, :fn, :fs, :w, :h,
        :prompt, :negprompt, :model, :seed, :steps, :cfg, :sampler,
        :nsfw, :nsfwr, :nsfws, NOW()
    )
    ON DUPLICATE KEY UPDATE
        file_size       = VALUES(file_size),
        width           = VALUES(width),
        height          = VALUES(height),
        prompt          = VALUES(prompt),
        negative_prompt = VALUES(negative_prompt),
        model           = VALUES(model),
        seed            = VALUES(seed),
        steps           = VALUES(steps),
        cfg_scale       = VALUES(cfg_scale),
        sampler         = VALUES(sampler),
        nsfw_flag       = VALUES(nsfw_flag),
        nsfw_reason     = VALUES(nsfw_reason),
        nsfw_score      = VALUES(nsfw_score),
        indexed_at      = VALUES(indexed_at)
    ");

$stmtTagInsert = $pdo->prepare("
    INSERT INTO tags (name)
    VALUES (:tag)
    ON DUPLICATE KEY UPDATE name = VALUES(name)
    ");

$stmtMappingInsert = $pdo->prepare("
    INSERT IGNORE INTO image_tag_mapping (image_id, tag_id)
    VALUES (:image_id, :tag_id)
    ");

$stmtNsfwLog = $pdo->prepare("
    INSERT INTO nsfw_moves (image_id, source_path, dest_path, status, created_at)
    VALUES (:image_id, :src, :dst, :status, NOW())
    ");

$stmtPathExists = $pdo->prepare("SELECT id FROM images WHERE file_path = :fp LIMIT 1");

$tagCache = []; // Cache for tag IDs to avoid repeated SELECTs

foreach ($imageFiles as $idx => $filePath) {
    $batch[] = $filePath;

    if (count($batch) >= INDEX_BATCH_SIZE) {
        $pdo->beginTransaction();
        try {
                $processed += processBatch(
                    $batch, $sourceDir, $nsfwDestDir, $dryRun,
                    $pdo, $stmtInsert, $stmtTagInsert, $stmtMappingInsert, $stmtNsfwLog, $stmtPathExists,
                    $nsfwPatterns, $nsfwAllowlist,
                    $indexed, $skipped, $nsfwCount,
                    $tagCache
                );
            $pdo->commit();
        } catch (Exception $e) {

            $pdo->rollBack();
            fwrite(STDERR, "\nERROR in batch: " . $e->getMessage() . "\n");
        }
        $batch = [];
    }

    // Progress every 500 files
    if (($idx + 1) % 500 === 0 || $idx === $total - 1) {
        $pct = round(($idx + 1) / $total * 100, 1);
        fwrite(STDERR, "\r  Progress: {$pct}% ({$idx}/{$total})");
    }
}

// Remaining
if ($batch) {
    $pdo->beginTransaction();
    try {
        $processed += processBatch(
            $batch, $sourceDir, $nsfwDestDir, $dryRun,
            $pdo, $stmtInsert, $stmtTagInsert, $stmtMappingInsert, $stmtNsfwLog, $stmtPathExists,
            $nsfwPatterns, $nsfwAllowlist,
            $indexed, $skipped, $nsfwCount,
            $tagCache
        );
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        fwrite(STDERR, "\nERROR in final batch: " . $e->getMessage() . "\n");
    }
}

// ---- Summary ----
fwrite(STDERR, "\n\n=== Indexing Complete ===\n");
fwrite(STDERR, "  Processed : {$processed}\n");
fwrite(STDERR, "  New/Updated: {$indexed}\n");
fwrite(STDERR, "  Skipped   : {$skipped}\n");
fwrite(STDERR, "  NSFW flagged: {$nsfwCount}\n");
fwrite(STDERR, "  Move mode : " . ($dryRun ? 'DRY RUN (logged only)' : 'EXECUTED') . "\n");

// ============================================================
// Functions
// ============================================================

function collectImageFiles(string $dir): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $dir,
            RecursiveDirectoryIterator::SKIP_DOTS
        )
    );

    foreach ($iterator as $file) {
        $ext = strtolower($file->getExtension());
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'bmp'])) {
            $files[] = $file->getPathname();
        }
    }

    return $files;
}

function ensureNsfwDirExists(string $dir): void
{
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

function readImageMetadata(string $filePath): array
{
    $meta = [
        'prompt'        => '',
        'negative_prompt' => '',
        'model'         => '',
        'seed'          => null,
        'steps'         => null,
        'cfg_scale'     => null,
        'sampler'       => '',
        'width'         => null,
        'height'        => null,
    ];

    // Get dimensions
    $dims = @getimagesize($filePath);
    if ($dims) {
        $meta['width']  = $dims[0] ?? null;
        $meta['height'] = $dims[1] ?? null;
    }

    // Try EXIF
    $exif = @exif_read_data($filePath);
    if ($exif && isset($exif['UserComment'])) {
        $comment = $exif['UserComment'];
        // Strip UTF-8/UTF-16 prefix if present
        if (strpos($comment, 'UTF-8') === 0) {
            $comment = substr($comment, 5);
        } elseif (strpos($comment, 'Unicode') === 0) {
            $comment = mb_convert_encoding(substr($comment, 7), 'UTF-8', 'UTF-16LE');
        }
        extractPromptFromText($comment, $meta);
    }

    // Try PNG text chunks directly
    if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'png') {
        $chunkMeta = readPngTextChunks($filePath);
        if ($chunkMeta) {
            mergeChunkMeta($chunkMeta, $meta);
        }
    }

    return $meta;
}

function readPngTextChunks(string $filePath): ?array
{
    $fh = fopen($filePath, 'rb');
    if (!$fh) return null;

    // Skip PNG signature (8 bytes)
    if (fread($fh, 8) === false) { fclose($fh); return null; }

    $results = [];

    while (!feof($fh)) {
        $header = fread($fh, 8);
        if (strlen($header) < 8) break;

        $lenArr = unpack('Nlen', substr($header, 0, 4));
        $length = $lenArr['len'] ?? null;
        if ($length === null) break;
        $chunkType = substr($header, 4, 4);

        if ($chunkType === 'tEXt' || $chunkType === 'iTXt') {
            $data = fread($fh, $length);
            $nullPos = strpos($data, "\0");
            if ($nullPos !== false) {
                $keyword = substr($data, 0, $nullPos);
                $value = substr($data, $nullPos + 1);
                $results[$keyword] = $value;
            }
        } elseif ($chunkType === 'zTXt') {
            $data = fread($fh, $length);
            $nullPos = strpos($data, "\0");
            if ($nullPos !== false) {
                $keyword = substr($data, 0, $nullPos);
                $compressed = substr($data, $nullPos + 2);
                $value = @gzuncompress($compressed);
                if ($value !== false) {
                    $results[$keyword] = $value;
                }
            }
        } else {
            // Skip unknown chunk data + 4-byte CRC
            fseek($fh, $length + 4, SEEK_CUR);
            continue;
        }

        // Skip CRC
        fseek($fh, 4, SEEK_CUR);
    }

    fclose($fh);
    return $results ?: null;
}

function caseInsensitiveLookup(array $chunks, array $keys): ?string
{
    $lower = array_change_key_case($chunks, CASE_LOWER);
    foreach ($keys as $key) {
        $lk = strtolower($key);
        if (isset($lower[$lk])) {
            return $lower[$lk];
        }
    }
    return null;
}

function mergeChunkMeta(array $chunks, array &$meta): void
{
    // Check for A1111 "Parameters" block first (contains all metadata)
    $paramsVal = caseInsensitiveLookup($chunks, ['Parameters']);
    if ($paramsVal !== null) {
        extractPromptFromText($paramsVal, $meta);
    }

    // Fill remaining fields from individual chunk keys
    if ($meta['negative_prompt'] === '') {
        $val = caseInsensitiveLookup($chunks, NEGPROMPT_KEYS);
        if ($val !== null) $meta['negative_prompt'] = $val;
    }

    if ($meta['model'] === '') {
        $val = caseInsensitiveLookup($chunks, MODEL_KEYS);
        if ($val !== null) $meta['model'] = $val;
    }

    if ($meta['seed'] === null) {
        $val = caseInsensitiveLookup($chunks, SEED_KEYS);
        if ($val !== null) $meta['seed'] = (int)$val;
    }

    if ($meta['steps'] === null) {
        $val = caseInsensitiveLookup($chunks, STEPS_KEYS);
        if ($val !== null) $meta['steps'] = (int)$val;
    }

    if ($meta['cfg_scale'] === null) {
        $val = caseInsensitiveLookup($chunks, CFG_KEYS);
        if ($val !== null) $meta['cfg_scale'] = (float)$val;
    }

    if ($meta['sampler'] === '') {
        $val = caseInsensitiveLookup($chunks, SAMPLER_KEYS);
        if ($val !== null) $meta['sampler'] = $val;
    }

    // If no Parameters block found, try direct prompt keys
    if ($meta['prompt'] === '') {
        $promptKeys = array_diff(PROMPT_KEYS, ['Parameters']);
        $val = caseInsensitiveLookup($chunks, $promptKeys);
        if ($val !== null) $meta['prompt'] = $val;
    }
}

function extractPromptFromText(string $text, array &$meta): void
{
    $lines = explode("\n", trim($text));

    foreach ($lines as $i => $line) {
        $line = trim($line);

        // Prompt label (vanilla A1111 format)
        if (preg_match('/^Prompt:\s*(.+)$/i', $line, $m)) {
            $meta['prompt'] = trim($m[1]);
            continue;
        }

        // Negative prompt
        if (preg_match('/^Negative prompt:\s*(.+)$/i', $line, $m)) {
            $meta['negative_prompt'] = trim($m[1]);
            continue;
        }

        // ForgeUI: comma-separated metadata line
        // e.g. "Steps: 20, Sampler: Euler a, CFG scale: 5.5, Seed: 123, Model: foo"
        if (preg_match('/Steps:\s*(\d+)/i', $line, $m)) {
            $meta['steps'] = (int)$m[1];
        }
        if (preg_match('/Sampler:\s*([^,\n]+)/i', $line, $m)) {
            $meta['sampler'] = trim($m[1]);
        }
        if (preg_match('/CFG scale:\s*([\d.]+)/i', $line, $m)) {
            $meta['cfg_scale'] = (float)$m[1];
        }
        if (preg_match('/Seed:\s*(\d+)/i', $line, $m)) {
            $meta['seed'] = (int)$m[1];
        }
        if (preg_match('/Model:\s*([^,\n]+)/i', $line, $m)) {
            $meta['model'] = trim($m[1]);
        }

        // Fallback: first unlabeled line is the prompt (ForgeUI format)
        if ($meta['prompt'] === '' && $line !== '' && !preg_match('/^(Negative\s+prompt|Steps|Sampler|CFG|Seed|Model)/i', $line)) {
            $meta['prompt'] = $line;
        }
    }

function classifyNsfw(string $prompt, string $negPrompt, array $patterns, array $allowlist): array
{
    $combined = strtolower($prompt . ' ' . $negPrompt);

    // Check allowlist first
    foreach ($allowlist as $pattern) {
        if (preg_match("/{$pattern}/i", $combined)) {
            return ['flag' => false, 'score' => 0, 'reason' => null];
        }
    }

    $score = 0;
    $matchedReason = null;

    foreach ($patterns as $pattern) {
        if (preg_match("/{$pattern}/i", $combined)) {
            $score++;
            if ($matchedReason === null) {
                $matchedReason = $pattern;
            }
            if ($score >= NSFW_THRESHOLD) break;
        }
    }

    return [
        'flag'   => $score >= NSFW_THRESHOLD,
        'score'  => $score,
        'reason' => $matchedReason,
    ];
}

function extractTags(string $prompt): array
{
    if ($prompt === '') return [];

    $raw = array_map('trim', explode(',', strtolower($prompt)));
    $tags = [];

    foreach ($raw as $token) {
        // Clean: keep alphanumeric, spaces, hyphens
        $token = preg_replace('/[^a-z0-9\s-]/', '', $token);
        $token = trim($token);

        if (strlen($token) < 2 || strlen($token) > 80) continue;
        if (preg_match('/^\d+$/', $token)) continue;

        $tags[] = $token;
    }

    return array_unique(array_filter($tags));
}

function computeNsfwDestPath(string $sourcePath, string $sourceRoot, string $nsfwDestRoot): string
{
    // Preserve date-based subfolder structure
    $relative = str_replace($sourceRoot . DIRECTORY_SEPARATOR, '', $sourcePath);
    $parts = explode(DIRECTORY_SEPARATOR, $relative);

    if (count($parts) > 1) {
        $subFolder = $parts[0];
        return $nsfwDestRoot . DIRECTORY_SEPARATOR . $subFolder . DIRECTORY_SEPARATOR . end($parts);
    }

    return $nsfwDestRoot . DIRECTORY_SEPARATOR . end($parts);
}

// ============================================================
// Batch Processing
// ============================================================

function processBatch(
    array $batch, string $sourceDir, string $nsfwDestDir, bool $dryRun,
    PDO $pdo, $stmtInsert, $stmtTagInsert, $stmtMappingInsert, $stmtNsfwLog, $stmtPathExists,
    array $nsfwPatterns, array $nsfwAllowlist,
    int &$indexed, int &$skipped, int &$nsfwCount,
    array &$tagCache
): int {


    $processed = 0;

    foreach ($batch as $filePath) {
        // Check if already indexed
        $stmtPathExists->execute([':fp' => $filePath]);
        $exists = $stmtPathExists->fetchColumn();

        $meta = readImageMetadata($filePath);
        $nsfw = classifyNsfw($meta['prompt'], $meta['negative_prompt'], $nsfwPatterns, $nsfwAllowlist);
        $fsize = @filesize($filePath);

        $stmtInsert->execute([
            ':fp'        => $filePath,
            ':fn'        => basename($filePath),
            ':fs'        => $fsize,
            ':w'         => $meta['width'],
            ':h'         => $meta['height'],
            ':prompt'    => $meta['prompt'],
            ':negprompt' => $meta['negative_prompt'],
            ':model'     => $meta['model'],
            ':seed'      => $meta['seed'],
            ':steps'     => $meta['steps'],
            ':cfg'       => $meta['cfg_scale'],
            ':sampler'   => $meta['sampler'],
            ':nsfw'      => $nsfw['flag'] ? 1 : 0,
            ':nsfwr'     => $nsfw['reason'],
            ':nsfws'     => $nsfw['score'],
        ]);

        // Get the image ID (for new or existing)
        $stmtPathExists->execute([':fp' => $filePath]);
        $imageId = (int)$stmtPathExists->fetchColumn();

        // Insert tags
        $tags = extractTags($meta['prompt']);
        foreach ($tags as $tag) {
            if (!isset($tagCache[$tag])) {
                // 1. Ensure tag exists and get its ID
                $stmtTagInsert->execute([':tag' => $tag]);
                $id = $pdo->lastInsertId() ?: $pdo->query("SELECT id FROM tags WHERE name = '" . $pdo->quote($tag) . "'")->fetchColumn();
                if ($id) {
                    $tagCache[$tag] = (int)$id;
                } else {
                    $tagCache[$tag] = null;
                }
            }

            $tagId = $tagCache[$tag] ?? null;
            if ($tagId) {
                $stmtMappingInsert->execute([':image_id' => $imageId, ':tag_id' => $tagId]);
            }
        }

        // Handle NSFW move
        if ($nsfw['flag']) {
            $nsfwCount++;
            $destPath = computeNsfwDestPath($filePath, $sourceDir, $nsfwDestDir);

            if ($dryRun) {
                $stmtNsfwLog->execute([
                    ':image_id' => $imageId,
                    ':src'      => $filePath,
                    ':dst'      => $destPath,
                    ':status'   => 'dry-run',
                ]);
            } else {
                $destParent = dirname($destPath);
                if (!is_dir($destParent)) {
                    mkdir($destParent, 0755, true);
                }

                if (@rename($filePath, $destPath)) {
                    // Update path in DB
                    $stmtUpdatePath = $pdo->prepare("UPDATE images SET file_path = :new_fp WHERE id = :id");
                    $stmtUpdatePath->execute([':new_fp' => $destPath, ':id' => $imageId]);

                    $stmtNsfwLog->execute([
                        ':image_id' => $imageId,
                        ':src'      => $filePath,
                        ':dst'      => $destPath,
                        ':status'   => 'moved',
                    ]);
                } else {
                    $stmtNsfwLog->execute([
                        ':image_id' => $imageId,
                        ':src'      => $filePath,
                        ':dst'      => $destPath,
                        ':status'   => 'failed',
                    ]);
                }
            }
        }

        $indexed++;
        $processed++;
    }

    return $processed;
}

// ============================================================
// Execute Pending Moves (from dry-run)
// ============================================================

function executePendingMoves(): void
{
    $pdo = getDb();
    $stmt = $pdo->query("
        SELECT id, image_id, source_path, dest_path
        FROM nsfw_moves
        WHERE status = 'dry-run'
    ");
    $moves = $stmt->fetchAll();

    if (!$moves) {
        fwrite(STDERR, "No pending NSFW moves to execute.\n");
        exit(0);
    }

    fwrite(STDERR, "Executing " . count($moves) . " pending NSFW moves...\n");
    $ok = 0;
    $fail = 0;

    foreach ($moves as $move) {
        if (!file_exists($move['source_path'])) {
            fwrite(STDERR, "  SKIP (missing): {$move['source_path']}\n");
            $fail++;
            continue;
        }

        $destParent = dirname($move['dest_path']);
        if (!is_dir($destParent)) {
            mkdir($destParent, 0755, true);
        }

        if (@rename($move['source_path'], $move['dest_path'])) {
            $update = $pdo->prepare("UPDATE nsfw_moves SET status = 'moved' WHERE id = :id");
            $update->execute([':id' => $move['id']]);

            if ($move['image_id']) {
                $upImg = $pdo->prepare("UPDATE images SET file_path = :fp WHERE id = :id");
                $upImg->execute([':fp' => $move['dest_path'], ':id' => $move['image_id']]);
            }
            $ok++;
        } else {
            fwrite(STDERR, "  FAIL: {$move['source_path']} -> {$move['dest_path']}\n");
            $fail++;
        }
    }

    fwrite(STDERR, "\nDone. Moved: {$ok}, Failed: {$fail}\n");
}
