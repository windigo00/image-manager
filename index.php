<?php
/**
 * AI Image Indexer
 * Scans PNG images, extracts A1111/ForgeUI metadata, indexes into MySQL,
 * and detects NSFW content based on category-based regex patterns.
 *
 * Usage: php index.php <source_directory> [--dry-run|--execute] [--move-dir=<path>]
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'vendor/autoload.php';

$indexer = new \AI\ImageManager\Indexer();

// ---- CLI Argument Parsing ----

$sourceDir = null;
$mode = 'dry-run';
$moveDir = NSFW_DEST_DIR;
$stats = [
    'scanned' => 0,
    'indexed' => 0,
    'nsfw' => 0,
    'errors' => 0,
    'skipped' => 0,
];

$args = array_slice($argv, 1);
foreach ($args as $arg) {
    if (strpos($arg, '--') === 0) {
        if ($arg === '--dry-run') {
            $mode = 'dry-run';
        } elseif ($arg === '--execute') {
            $mode = 'execute';
        } elseif (strpos($arg, '--move-dir=') === 0) {
            $moveDir = substr($arg, 11);
        } else {
            echo "Unknown option: $arg\n";
            exit(1);
        }
    } else {
        $sourceDir = $arg;
    }
}

if (!$sourceDir) {
    echo "Usage: php index.php <source_directory> [--dry-run|--execute] [--move-dir=<path>]\n";
    exit(1);
}

$sourceDir = rtrim($sourceDir, '\\/');
if (!is_dir($sourceDir)) {
    echo "Error: Directory not found: $sourceDir\n";
    exit(1);
}

echo "========================================\n";
echo " AI Image Indexer\n";
echo "========================================\n";
echo " Source:    $sourceDir\n";
echo " Mode:      $mode\n";
echo " Move dir:  $moveDir\n";
echo " Sensitivity: " . NSFW_SENSITIVITY . "\n";
echo "========================================\n\n";

// ---- Database Connection ----

try {
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    echo "Database connection failed: " . $e->getMessage() . "\n";
    exit(1);
}

// ---- Load NSFW Patterns ----

$patternCategories = $indexer->loadPatternCategories(NSFW_PATTERNS_FILE);
$allowlistPatterns = $indexer->loadPatternList(NSFW_ALLOWLIST_FILE);

echo "Loaded " . count($patternCategories) . " NSFW categories, " . count($allowlistPatterns) . " allowlist patterns\n\n";

// ---- Prepare Statements ----

$stmtInsert = $pdo->prepare("
    INSERT INTO images (file_path, file_name, file_size, width, height,
        prompt, negative_prompt, model, seed, steps, cfg_scale, sampler,
        nsfw_flag, nsfw_reason, nsfw_score)
    VALUES (:file_path, :file_name, :file_size, :width, :height,
        :prompt, :negative_prompt, :model, :seed, :steps, :cfg_scale, :sampler,
        :nsfw_flag, :nsfw_reason, :nsfw_score)
");

$stmtInsertTags = $pdo->prepare("
    INSERT INTO tags (name) VALUES (:tag) ON DUPLICATE KEY UPDATE name = VALUES(name)
");

$stmtMappingInsert = $pdo->prepare("
    INSERT IGNORE INTO image_tag_mapping (image_id, tag_id) VALUES (:image_id, :tag_id)
");

$stmtInsertMove = $pdo->prepare("
    INSERT INTO nsfw_moves (image_id, source_path, dest_path, status)
    VALUES (:image_id, :source_path, :dest_path, :status)
");

$stmtCheckExists = $pdo->prepare("SELECT id FROM images WHERE file_path = :file_path LIMIT 1");

// ---- Open Moves Log ----

$logFile = fopen(MOVES_LOG_FILE, 'a');
if ($logFile) {
    fwrite($logFile, "\n--- Index run: " . date('Y-m-d H:i:s') . " (mode: $mode) ---\n");
}

// ---- Scan and Index ----

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);

foreach ($iterator as $file) {
    if (strtolower($file->getExtension()) !== 'png') {
        continue;
    }

    $stats['scanned']++;
    $filePath = $file->getPathname();

    if ($stats['scanned'] % 500 === 0) {
        echo "Progress: {$stats['scanned']} files scanned, {$stats['indexed']} indexed, {$stats['nsfw']} NSFW, {$stats['errors']} errors\n";
    }

    try {
        $stmtCheckExists->execute([':file_path' => $filePath]);
        if ($stmtCheckExists->fetch()) {
            $stats['skipped']++;
            continue;
        }

        $meta = parsePngMetadata($filePath, $indexer);
        if (!$meta) {
            $stats['errors']++;
            continue;
        }

        $nsfwResult = $indexer->checkNsfw($meta['prompt'] . ' ' . ($meta['negative_prompt'] ?? ''), $patternCategories, $allowlistPatterns, NSFW_SENSITIVITY);

        $params = [
            ':file_path' => $filePath,
            ':file_name' => $file->getFilename(),
            ':file_size' => $file->getSize(),
            ':width' => $meta['width'] ?? null,
            ':height' => $meta['height'] ?? null,
            ':prompt' => $meta['prompt'] ?? null,
            ':negative_prompt' => $meta['negative_prompt'] ?? null,
            ':model' => $meta['model'] ?? null,
            ':seed' => $meta['seed'] ?? null,
            ':steps' => $meta['steps'] ?? null,
            ':cfg_scale' => $meta['cfg_scale'] ?? null,
            ':sampler' => $meta['sampler'] ?? null,
            ':nsfw_flag' => $nsfwResult['flag'] ? 1 : 0,
            ':nsfw_reason' => $nsfwResult['reason'],
            ':nsfw_score' => $nsfwResult['score'],
        ];

        $stmtInsert->execute($params);
        $imageId = (int)$pdo->lastInsertId();
        $stats['indexed']++;

        if ($nsfwResult['flag']) {
            $stats['nsfw']++;
            handleNsfwMove($imageId, $filePath, $sourceDir, $moveDir, $mode, $stmtInsertMove, $logFile);
        }

        if (!empty($meta['prompt'])) {
            $tags = $indexer->extractTags($meta['prompt']);
            foreach ($tags as $tag) {
                $stmtInsertTags->execute([':tag' => $tag]);
                $tagId = $pdo->lastInsertId() ?: $pdo->query("SELECT id FROM tags WHERE name = '" . $pdo->quote($tag) . "'")->fetchColumn();
                if ($tagId) {
                    $stmtMappingInsert->execute([':image_id' => $imageId, ':tag_id' => (int)$tagId]);
                }
            }
        }
    } catch (Exception $e) {
        $stats['errors']++;
        if ($stats['errors'] <= 20) {
            echo "Error processing $filePath: " . $e->getMessage() . "\n";
        }
    }
}

// ---- Summary ----

if ($logFile) {
    fclose($logFile);
}

echo "\n========================================\n";
echo " Indexing Complete\n";
echo "========================================\n";
echo " Scanned:   {$stats['scanned']}\n";
echo " Indexed:   {$stats['indexed']}\n";
echo " Skipped:   {$stats['skipped']}\n";
echo " NSFW:      {$stats['nsfw']}\n";
echo " Errors:    {$stats['errors']}\n";
echo " Mode:      $mode\n";
if ($mode === 'dry-run') {
    echo " Moves logged to: " . MOVES_LOG_FILE . "\n";
}
echo "========================================\n";

// ---- Helper Functions ----

function parsePngMetadata(string $filePath, \AI\ImageManager\Indexer $indexer): ?array
{
    $fh = fopen($filePath, 'rb');
    if (!$fh) {
        return null;
    }

    $sig = fread($fh, 8);
    if ($sig === false || strlen($sig) !== 8) {
        fclose($fh);
        return null;
    }
    if ($sig[0] !== "\x89" || substr($sig, 1, 4) !== 'PNG') {
        fclose($fh);
        return null;
    }

    $width = null;
    $height = null;
    $parsed = null;

    while (!feof($fh)) {
        $header = fread($fh, 8);
        if ($header === false || strlen($header) < 8) {
            break;
        }

        $lenArr = unpack('Nlen', $header[0] . $header[1] . $header[2] . $header[3]);
        $length = $lenArr['len'] ?? null;
        if ($length === null) break;
        $chunkType = $header[4] . $header[5] . $header[6] . $header[7];

        if ($chunkType === 'IHDR') {
            $ihdrData = fread($fh, $length);
            if ($ihdrData && strlen($ihdrData) >= 4) {
                $wArr = unpack('Nw', $ihdrData[0] . $ihdrData[1] . $ihdrData[2] . $ihdrData[3]);
                $hArr = unpack('Nh', $ihdrData[4] . $ihdrData[5] . $ihdrData[6] . $ihdrData[7]);
                $width  = $wArr['w'] ?? null;
                $height = $hArr['h'] ?? null;
            }
            fread($fh, 4);
            continue;
        }

        if ($chunkType === 'tEXt' || $chunkType === 'iTXt') {
            $chunkData = fread($fh, $length);
            if ($chunkType === 'tEXt') {
                $nullPos = strpos($chunkData, "\0");
                if ($nullPos !== false) {
                    $keyword = substr($chunkData, 0, $nullPos);
                    $textData = substr($chunkData, $nullPos + 1);
                    if (strtolower($keyword) === 'parameters') {
                        $parsed = $indexer->parseA1111Parameters($textData);
                    }
                    if ($parsed === null) {
                        foreach (PROMPT_KEYS as $key) {
                            if (strcasecmp($keyword, $key) === 0) {
                                $parsed = ['prompt' => $textData];
                                break;
                            }
                        }
                    }
                    if ($parsed === null) {
                        foreach (NEGPROMPT_KEYS as $key) {
                            if (strcasecmp($keyword, $key) === 0) {
                                if ($parsed === null) $parsed = [];
                                $parsed['negative_prompt'] = $textData;
                                break;
                            }
                        }
                    }
                    if ($parsed === null) {
                        foreach (MODEL_KEYS as $key) {
                            if (strcasecmp($keyword, $key) === 0) {
                                if ($parsed === null) $parsed = [];
                                $parsed['model'] = $textData;
                                break;
                            }
                        }
                    }
                }
            } elseif ($chunkType === 'iTXt') {
                $nullPos = strpos($chunkData, "\0");
                if ($nullPos !== false) {
                    $keyword = substr($chunkData, 0, $nullPos);
                    $rest = substr($chunkData, $nullPos + 1);
                    $compressionFlag = ord($rest[0]);
                    $compressionMethod = ord($rest[1]);
                    $pos = 2;
                    $langEnd = strpos($rest, "\0", $pos);
                    if ($langEnd === false) continue;
                    $pos = $langEnd + 1;
                    $translatedEnd = strpos($rest, "\0", $pos);
                    if ($translatedEnd === false) continue;
                    $pos = $translatedEnd + 1;
                    $textData = substr($rest, $pos);
                    if (strtolower($keyword) === 'parameters') {
                        $parsed = $indexer->parseA1111Parameters($textData);
                    }
                    if ($parsed === null) {
                        foreach (PROMPT_KEYS as $key) {
                            if (strcasecmp($keyword, $key) === 0) {
                                $parsed = ['prompt' => $textData];
                                break;
                            }
                        }
                    }
                    if ($parsed === null) {
                        foreach (NEGPROMPT_KEYS as $key) {
                            if (strcasecmp($keyword, $key) === 0) {
                                if ($parsed === null) $parsed = [];
                                $parsed['negative_prompt'] = $textData;
                                break;
                            }
                        }
                    }
                    if ($parsed === null) {
                        foreach (MODEL_KEYS as $key) {
                            if (strcasecmp($keyword, $key) === 0) {
                                if ($parsed === null) $parsed = [];
                                $parsed['model'] = $textData;
                                break;
                            }
                        }
                    }
                }
            }
            fread($fh, 4);
            continue;
        }

        fread($fh, $length + 4);
    }

    fclose($fh);

    if ($parsed === null && $width === null) {
        return null;
    }

    return [
        'width' => $width,
        'height' => $height,
        'prompt' => $parsed['prompt'] ?? null,
        'negative_prompt' => $parsed['negative_prompt'] ?? null,
        'model' => $parsed['model'] ?? null,
        'seed' => $parsed['seed'] ?? null,
        'steps' => $parsed['steps'] ?? null,
        'cfg_scale' => $parsed['cfg_scale'] ?? null,
        'sampler' => $parsed['sampler'] ?? null,
    ];
}

function handleNsfwMove(int $imageId, string $filePath, string $sourceDir,
    string $moveDir, string $mode, $stmtInsertMove, $logFile): void
{
    $relativePath = str_replace($sourceDir, '', $filePath);
    $relativePath = ltrim($relativePath, '\\/');
    $destPath = rtrim($moveDir, '\\/') . DIRECTORY_SEPARATOR . $relativePath;
    $destPath = str_replace('/', '\\', $destPath);

    $status = 'dry-run';

    if ($mode === 'execute') {
        $destFileDir = dirname($destPath);
        if (!is_dir($destFileDir)) {
            @mkdir($destFileDir, 0777, true);
        }
        if (@rename($filePath, $destPath)) {
            $status = 'moved';
            $newStmt = $GLOBALS['pdo']->prepare("UPDATE images SET file_path = :new_path WHERE id = :id");
            $newStmt->execute([':new_path' => $destPath, ':id' => $imageId]);
        } else {
            $status = 'failed';
        }
    }

    $stmtInsertMove->execute([
        ':image_id' => $imageId,
        ':source_path' => $filePath,
        ':dest_path' => $destPath,
        ':status' => $status,
    ]);

    if ($logFile) {
        fwrite($logFile, "[$status] $filePath -> $destPath\n");
    }
}
