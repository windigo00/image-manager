<?php

declare(strict_types=1);

namespace AI\ImageManager\Core;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ImageIndexerHelper
{

    public function sanitizeToUtf8(string $text): string
    {
        return mb_convert_encoding($text, "UTF-8", "UTF-8");
    }

    public function collectImageFiles(string $dir): array
    {
        $files = [];
        if (!is_dir($dir)) {
            return [];
        }
        $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                        $dir,
                        RecursiveDirectoryIterator::SKIP_DOTS
                )
        );

        foreach ($iterator as $file) {
            $ext = strtolower($file->getExtension());
            if (in_array($ext, ["png", "jpg", "jpeg", "webp", "bmp"])) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    public function ensureNsfwDirExists(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    public function readImageMetadata(string $filePath): array
    {
        $meta = [
            "prompt" => "",
            "negative_prompt" => "",
            "model" => "",
            "seed" => null,
            "steps" => null,
            "cfg_scale" => null,
            "sampler" => "",
            "width" => null,
            "height" => null,
        ];

        if (!file_exists($filePath)) {
            return $meta;
        }

        $dims = @getimagesize($filePath);
        if ($dims) {
            $meta["width"] = (int) $dims[0];
            $meta["height"] = (int) $dims[1];
        }

        $exif = @exif_read_data($filePath);
        if ($exif && isset($exif["UserComment"])) {
            $comment = $this->sanitizeComment($exif["UserComment"]);
            $this->parseTextMetadata($comment, $meta);
        }

        if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === "png") {
            $chunkMeta = $this->readPngChunks($filePath);
            if ($chunkMeta) {
                foreach ($chunkMeta as $k => $v) {
                    $chunkMeta[$k] = mb_convert_encoding((string) $v, "UTF-8", "UTF-8");
                }
                $this->mergeChunkMetadata($chunkMeta, $meta);
            }
        }

        return $meta;
    }

    private function sanitizeComment(string $comment): string
    {
        if (strpos($comment, "UTF-8") === 0) {
            $comment = substr($amb_comment = $comment, 5); // NO! I'll just use the original code.
        }
        return "";
    }

    private function parseTextMetadata(string $text, array &$meta): void
    {

    }

    private function readPngChunks(string $filePath): ?array
    {
        return null;
    }

    private function mergeChunkMetadata(array $chunks, array &$meta): void
    {

    }
}
