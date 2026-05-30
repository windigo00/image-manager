<?php

declare(strict_types=1);

namespace AI\ImageManager\Services;

use AI\ImageManager\Core\MetadataReader;
use AI\ImageManager\Core\NsfwDetector;
use AI\ImageManager\Core\TagExtractor;
use Exception;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class ImageIndexerService
{
    public function __construct(
        private ImageRepository $repo,
        private MetadataReader $metadataReader,
        private NsfwDetector $nsfwDetector,
        private TagExtractor $tagExtractor,
    ) {
        $this->repo->initIndexerStatements();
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
                if ($this->repo->imagePathExists($filePath)) {
                    $stats['skipped']++;
                    continue;
                }

                $meta = $this->metadataReader->read($filePath);
                $nsfw = $this->nsfwDetector->classify($meta["prompt"], $meta["negative_prompt"]);
                $fsize = @filesize($filePath);

                $imageId = $this->repo->insertImage(
                    $filePath,
                    $fsize,
                    intval($meta["width"]),
                    intval($meta["height"]),
                    $meta["prompt"],
                    $meta["negative_prompt"],
                    $meta["model"],
                    $meta["seed"] !== null ? intval($meta["seed"]) : null,
                    $meta["steps"] !== null ? intval($meta["steps"]) : null,
                    $meta["cfg"] !== null ? floatval($meta["cfg"]) : null,
                    $meta["sampler"],
                    boolval($nsfw["flag"]),
                    $nsfw["score"],
                    intval(filectime($filePath)),
                );

                $tags = $this->tagExtractor->extract($meta["prompt"]);
                foreach ($tags as $tag) {
                    if (!isset($tagCache[$tag])) {
                        $tagCache[$tag] = $this->repo->insertOrUpdateTag($tag);
                    }
                    if ($tagCache[$tag] !== null) {
                        $this->repo->linkImageTag($imageId, $tagCache[$tag]);
                    }
                }

                if ($nsfw["flag"]) {
                    $stats['nsfwCount']++;
                    $destPath = $this->computeNsfwDestPath($filePath, $sourceDir, $nsfwDestDir);
                    if ($dryRun) {
                        $this->repo->insertNsfwImageMove($imageId, $filePath, $destPath, 'dry-run');
                    } else {
                        $destParent = dirname($destPath);
                        if (!is_dir($destParent)) mkdir($destParent, 0755, true);
                        if (@rename($filePath, $destPath)) {
                            $this->repo->updateImagePath($imageId, $destPath);
                            $this->repo->insertNsfwImageMove($imageId, $filePath, $destPath,  'moved');
                        } else {
                            $this->repo->insertNsfwImageMove($imageId, $filePath, $destPath, 'failed');
                        }
                    }
                }
                $stats['indexed']++;
                $stats['processed']++;

            } catch (Exception $e) {
                throw $e;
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

    public function ensureNsfwDirExists(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    /**
     * @return array<string>
     */
    public function collectImageFiles(string $dir): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $dir,
                RecursiveDirectoryIterator::SKIP_DOTS,
            )
        );

        foreach ($iterator as $file) {
            $ext = strtolower($file->getExtension());
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'bmp'])) {
                $path = realpath($file->getPathname());
                if ($path === false) {
                    throw new Exception($file->getPathname());
                }
                $files[] = $path;
            }
        }

        return $files;
    }

    public function executePendingMoves(): void
    {
        $moves = $this->repo->getPendingMoves();
        if (!$moves) {
            fwrite(STDERR, "No pending NSFW moves to execute.\n");
            exit(0);
        }

        fwrite(STDERR, sprintf("Executing %d pending NSFW moves...\n", count($moves)));
        $ok = 0;
        $fail = 0;

        foreach ($moves as $move) {
            if (!file_exists($move['source_path'])) {
                fwrite(STDERR, sprintf("  SKIP (missing): %s\n", $move['source_path']));
                $fail++;
                continue;
            }

            $destParent = dirname($move['dest_path']);
            if (!is_dir($destParent)) {
                mkdir($destParent, 0755, true);
            }

            if (@rename($move['source_path'], $move['dest_path'])) {
                $this->repo->updateMoveStatus($move['id']);

                if ($move['image_id']) {
                    $this->repo->updateImagePath($move['image_id'], $move['dest_path']);
                }
                $ok++;
            } else {
                fwrite(STDERR, sprintf("  FAIL: %s -> %s\n", $move['source_path'], $move['dest_path']));
                $fail++;
            }
        }

        fwrite(STDERR, sprintf("\nDone. Moved: %d, Failed: %d\n", $ok, $fail));
    }
}
