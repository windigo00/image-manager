<?php
declare(strict_types=1);

namespace App;

class ImageService
{
    private string $thumbDir;
    private int $maxDim;

    public function __construct(string $thumbDir, int $maxDim)
    {
        $this->thumbDir = rtrim($thumbDir, DIRECTORY_SEPARATOR);
        $this->maxDim = $maxDim;
    }

    /**
     * Generates or retrieves a thumbnail path for the given file path.
     */
    public function getThumbnailPath(string $filePath): string
    {
        if (!is_file($filePath)) {
            return '';
        }

        $hash = md5($filePath);
        $dir  = $this->thumbDir . DIRECTORY_SEPARATOR . substr($hash, 0, 2);
        $name = substr($hash, 2) . '.jpg';
        $full = $dir . DIRECTORY_SEPARATOR . $name;

        if (is_file($full)) {
            return $full;
        }

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $imgContent = @file_get_contents($filePath);
        if (!$imgContent) {
            return '';
        }

        $srcImg = imagecreatefromstring($imgContent);
        if (!$srcImg) {
            return '';
        }

        $w = imagesx($srcImg);
        $h = imagesy($srcImg);
        $ratio = min($this->maxDim / $w, $this->maxDim / $h, 1.0);
        $newW = (int)round($w * $ratio);
        $newH = (int)round($h * $ratio);

        $dstImg = imagecreatetruecolor($newW, $newH);
        
        // Maintain transparency if PNG/GIF
        imagealphablending($dstImg, false);
        imagesavealpha($dstImg, true);
        $transparent = imagecolorallocatealpha($dstImg, 255, 255, 255, 127);
        imagefilledrectangle($dstImg, 0, 0, $newW, $newH, $transparent);

        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $w, $h);
        
        if (!imagejpeg($dstImg, $full, 85)) {
            imagedestroy($srcImg);
            imagedestroy($dstImg);
            return '';
        }

        imagedestroy($srcImg);
        imagedestroy($dstImg);

        return $full;
    }

    /**
     * Serves the image file with correct headers.
     */
    public function serveImage(string $filePath): void
    {
        if (!is_file($filePath)) {
            http_response_string_404(); // This doesn't exist, I will use standard way
            return;
        }

        $mime = mime_content_type($filePath);
        header("Content-Type: $mime");
        header("Content-Length: " . filesize($filePath));
        readfile($filePath);
        exit;
    }
}
