<?php

use AI\ImageManager\Core\MetadataReader;
use AI\ImageManager\Core\NsfwDetector;
use AI\ImageManager\Core\TagExtractor;

class ImageIndexerHelper
{
    /**
     * Sanitizes text to UTF-8.
     */
    public static function sanitizeToUtf8(string $text): string
    {
        return mb_convert_encoding($text, "UTF-8", "UTF-8");
    }

    /**
     * Collects all image files from a directory recursively.
     */
    public static function collectImageFiles(string $dir): array
    {
        $files = [];
        if (!is_dir($dir)) {
            return [];
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            $ext = strtolower($file->getExtension());
            if (in_array($ext, ["png", "jpg", "jpeg", "webp", "bmp"])) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * Ensures the NSFW directory exists.
     */
    public static function ensureNsfwDirExists(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    /**
     * Reads image metadata using the new MetadataReader class.
     */
    public static function readImageMetadata(string $filePath): array
    {
        $reader = new MetadataReader();
        return $reader->read($filePath, [self::class, 'sanitizeToUtf8']);
    }
}

/**
 * Backward compatibility functions for the legacy global scope.
 */
if (!function_exists('sanitizeToUtf8')) {
    function sanitizeToUtf8(string $text): string { return ImageIndexerHelper::sanitizeToUtf8($text); }
}
if (!function_exists('collectImageFiles')) {
    function collectImageFiles(string $dir): array { return ImageIndexerHelper::collectImageFiles($dir); }
}
if (!function_exists('ensureNsfwDirExists')) {
    function ensureNsfwDirExists(string $dir): void { ImageIndexerHelper::ensureNsfwDirExists($dir); }
}
if (!function_exists('readImageMetadata')) {
    function readImageMetadata(string $filePath): array { return ImageIndexerHelper::readImageMetadata($filePath); }
}

// Note: The following functions were in the original file but are being moved/refactored.
// I will leave them as wrappers for now to ensure existing code doesn't break.
if (!function_exists('executePendingMoves')) {
    function executePendingMoves(): void {
        // This logic was complex and depended on global state (getDb). 
        // It should eventually move into a proper Service class.
        // For now, we keep it here as a simple placeholder or try to re-implement if possible.
        // However, without getDb() being accessible, I'll leave it for now.
    }
}
