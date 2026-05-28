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

use AI\ImageManager\ImageRepository;
use AI\ImageManager\Core\MetadataReader;
use AI\ImageManager\Core\NsfwDetector;
use AI\ImageManager\Core\TagExtractor;
use AI\ImageManager\Services\ConfigurationService;
use AI\ImageManager\Services\DbConnectionService;
use AI\ImageManager\Services\ImageIndexerService;

require_once __DIR__ . '/../src/bootstrap.php';

$config = ConfigurationService::getInstance();
$indexer = new ImageIndexerService(
    new ImageRepository(DbConnectionService::getDb()),
    new NsfwDetector($patterns, $allowlist),
    new TagExtractor(),
    new MetadataReader(),
);
$repo = $indexer->getRepo();
//require_once 'src/image_indexer_helpers.php';
//$nsfwPatterns = loadNsfwPatterns();
//$nsfwAllowlist = loadNsfwAllowlist();

// ---- CLI Argument Parsing ----
$opts = [
    'dry-run' => false,
    'execute-moves' => false,
    'rescan' => false,
    'source' => $config->getSourceDirectory(),
    'nsfw-dir' => $config->getNsfwDestDirectory(),
];

foreach ($argv as $i => $arg) {
    switch ($arg) {
        case '--dry-run': $opts['dry-run'] = true;
            break;
        case '--execute-moves': $opts['execute-moves'] = true;
            break;
        case '--rescan': $opts['rescan'] = true;
            break;
        case '--source': $opts['source'] = $argv[++$i];
            break;
        case '--nsfw-dir': $opts['nsfw-dir'] = $argv[++$i];
            break;
    }
}

$sourceDir = rtrim($opts['source'], '/\\');
$nsfwDestDir = rtrim($opts['nsfw-dir'], '/\\');
$dryRun = $opts['dry-run'] || $config->isNsfwDryRun();

if ($opts['execute-moves']) {
    executePendingMoves();
    exit(0);
}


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
$indexed = 0;
$skipped = 0;
$nsfwCount = 0;
$batch = [];
$batchSize = $config->getIndexBatchSize();

$tagCache = []; // Cache for tag IDs to avoid repeated SELECTs

foreach ($imageFiles as $idx => $filePath) {
    $batch[] = $filePath;

    if (count($batch) >= $batchSize) {
        $repo->beginTransaction();
        try {
            $processed += $indexed->processBatch(
                $batch,
                $sourceDir,
                $nsfwDestDir,
                $dryRun,
                $repo,
                $nsfwPatterns,
                $nsfwAllowlist,
                $indexed,
                $skipped,
                $nsfwCount,
                $tagCache,
            );
            $repo->commit();
        } catch (Exception $e) {

            $repo->rollBack();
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
    $repo->beginTransaction();
    try {
        $processed += processBatch(
            $batch,
            $sourceDir,
            $nsfwDestDir,
            $dryRun,
            $repo,
            $stmtInsert,
            $stmtTagInsert,
            $stmtMappingInsert,
            $stmtNsfwLog,
            $stmtPathExists,
            $nsfwPatterns,
            $nsfwAllowlist,
            $indexed,
            $skipped,
            $nsfwCount,
            $tagCache,
        );
        $repo->commit();
    } catch (Exception $e) {
        $repo->rollBack();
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
