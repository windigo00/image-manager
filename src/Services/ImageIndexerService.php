<?php

declare(strict_types=1);

namespace AI\ImageManager\Services;

use AI\ImageManager\Core\MetadataReader;
use AI\ImageManager\Core\NsfwDetector;
use AI\ImageManager\Core\TagExtractor;
use Exception;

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
                if ($this->repo->imagePathExists()) {
                    $stats['skipped']++;
                    continue;
                }

                $meta = $this->metadataReader->read($filePath, [self::class, 'sanitizeToUtf8']);
                $nsfw = $this->nsfwDetector->classify($meta["prompt"], $meta["negative_prompt"]);
                $fsize = @filesize($filePath);

                $imageId = $this->repo->insertImage(
                    $filePath,
                    $fsize,
                    $meta["width"],
                    $meta["height"],
                    $meta["prompt"],
                    $meta["negative_prompt"],
                    $meta["model"],
                    $meta["seed"] !== null ? (int)$meta["seed"] : null,
                    $meta["steps"] !== null ? (int)$meta["steps"] : null,
                    $meta["cfg_scale"] !== null ? (float)$meta["cfg_scale"] : null,
                    $meta["sampler"],
                    $nsfw["flag"] ? 1 : 0,
                    $nsfw["reason"] ?? null,
                    $nsfw["score"],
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
                            $this->repo->updateImagePath($destPath,);
                            $this->repo->insertNsfwImageMove($imageId, $filePath, $destPath,  'moved');
                        } else {
                            $this->repo->insertNsfwImageMove($imageId, $filePath, $destPath, 'failed');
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
