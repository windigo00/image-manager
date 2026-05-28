<?php

declare(strict_types=1);

namespace AI\ImageManager\Services;

use AI\ImageManager\Core\MetadataReader;
use AI\ImageManager\Core\NsfwDetector;
use AI\ImageManager\Core\TagExtractor;
use AI\ImageManager\ImageRepository;
use Exception;

final class ImageIndexerService
{
    // ---- Process ----
    private int $processed = 0;
    private int $indexed = 0;
    private int $skipped = 0;
    private int $nsfwCount = 0;

    public function __construct(
        private ImageRepository $repo,
        private MetadataReader $metadataReader,
        private NsfwDetector $nsfwDetector,
        private TagExtractor $tagExtractor,
    ) {
    }

    public function getRepo(): ImageRepository
    {
        return $this->repo;
    }

    public function processBatch(
        array $batch,
        string $sourceDir,
        string $nsfwDestDir,
        bool $dryRun,
    ): array {
        $stats = [
            'processed' => 0,
            'indexed'   => 0,
            'skipped'   => 0,
            'nsfwCount' => 0,
        ];
        $tagCache = [];

        foreach ($batch as $filePath) {
            try {
                $stmtPathExists->execute([':fp' => $filePath]);
                if (!$stmtPathExists->fetchColumn()) {
                    $stats['skipped']++;
                    continue;
                }

                $meta = $this->metadataReader->read($filePath, [self::class, 'sanitizeToUtf8']);
                $nsfw = $this->nsfwDetector->classify($meta["prompt"], $meta["negative_prompt"]);
                $fsize = @filesize($filePath);

                $stmtInsert->execute([
                    ':fp' => $filePath, ':fn' => basename($filePath), ':fs' => $fsize,
                    ':w' => (int)$meta["width"], ':h' => (int)$meta["height"],
                    ':prompt' => $meta["prompt"], ':negprompt' => $meta["negative_prompt"],
                    ':model' => $meta["model"], ':seed' => $meta["seed"] !== null ? (int)$meta["seed"] : null,
                    ':steps' => $meta["steps"] !== null ? (int)$meta["steps"] : null,
                    ':cfg' => $meta["cfg_scale"] !== null ? (float)$meta["cfg_scale"] : null,
                    ':sampler' => $meta["sampler"], ':nsfw' => $nsfw["flag"] ? 1 : 0,
                    ':nsfwr' => $nsfw["reason"] ?? null, ':nsfws' => $nsfw["score"]
                ]);

                $stmtPathExists->execute([':fp' => $filePath]);
                $imageId = (int)$stmtPathExists->fetchColumn();

                $tags = $this->tagExtractor->extract($meta["prompt"]);
                foreach ($tags as $tag) {
                    if (!isset($tagCache[$tag])) {
                        $stmtTagInsert->execute([':tag' => $tag]);
                        $id = (int)$this->pdo->query("SELECT id FROM tags WHERE name = '" . $this->pdo->quote($tag) . "'")->fetchColumn();
                        if ($id) $tagCache[$tag] = $id; else $tagCache[$tag] = null;
                    }
                    if ($tagId = $tagCache[$tag]) {
                        $stmtMappingInsert->execute([':image_id' => $imageId, ':tag_id' => $tagId]);
                    }
                }

                if ($nsfw["flag"]) {
                    $stats['nsfwCount']++;
                    $destPath = $this->computeNsfwDestPath($filePath, $sourceDir, $nsfwDestDir);
                    if ($dryRun) {
                        $stmtNsfwLog->execute([':image_id' => $imageId, ':src' => $filePath, ':dst' => $destPath, ':status' => 'dry-run']);
                    } else {
                        $destParent = dirname($destPath);
                        if (!is_dir($destParent)) mkdir($destParent, 0755, true);
                        if (@rename($filePath, $destPath)) {
                            $up = $this->pdo->prepare("UPDATE images SET file_path = :new_fp WHERE id = :id");
                            $up->execute([':new_fp' => $destPath, ':id' => $imageId]);
                            $stmtNsfwLog->execute([':image_id' => $imageId, ':src' => $filePath, ':dst' => $destPath, ':status' => 'moved']);
                        } else {
                            $stmtNsfwLog->execute([':image_id' => $imageId, ':src' => $filePath, ':dst' => $destPath, ':status' => 'failed']);
                        }
                    }
                }
                $stats['indexed']++;
                $stats['processed']++;

            } catch (Exception $e) {
                // Log error in production
            }
        }

        return $stats;
    }

    private function computeNsfwDestPath(string $sourcePath, string $sourceRoot, string $nsfwDestRoot): string
    {
        $relative = str_replace($sourceRoot . DIRECTORY_SEPARATOR, "", $sourcePath);
        $parts = explode(DIRECTORY_SEPARATOR, $relative);
        if (count($parts) > 1) {
            return $nsfwDestRoot . DIRECTORY_SEPARATOR . $parts[0] . DIRECTORY_SEPARATOR . end($parts);
        }
        return $nsfwDestRoot . DIRECTORY_SEPARATOR . end($parts);
    }
}
