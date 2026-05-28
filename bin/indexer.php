<?php
declare(strict_types=1);

/*
 * indexer.php - CLI script to recursively scan directory, read PNG metadata,
 * classify NSFW, store records in DB, and optionally move NSFW images.
 *
 * Usage:
 *   php indexer.php                     # full scan
 *   php indexer.php --dry-run           # log NSFW moves without executing
 *   php indexer.php --execute-moves     # actually move NSFW images logged previously
 *   php indexer.php --rescan            # re-read metadata for already-indexed files
 *   php indexer.php --source /path      # override source directory
 *   php indexer.php --nsfw-dir /path    # override NSFW destination directory
 */

// Only load config and run when executed directly (not when included by tests)
if (php_sapi_name() !== 'cli') {
    return;
}

require_once __DIR__ . '/../src/bootstrap.php';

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

require_once 'src/image_indexer_helpers.php';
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
