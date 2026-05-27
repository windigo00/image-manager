<?php
/**
 * thumb.php - Thumbnail / image serving endpoint.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$filePath = $_GET['path'] ?? '';
$full     = isset($_GET['full']);

if (!$filePath || !file_exists($filePath)) {
    http_response_code(404);
    exit('Image not found');
}

if ($full) {
    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=86400');
    readfile($filePath);
    exit;
}

// Generate thumbnail
$hash = md5($filePath);
$dir  = THUMB_DIR . DIRECTORY_SEPARATOR . substr($hash, 0, 2);
$name = substr($hash, 2) . '.jpg';
$cached = $dir . DIRECTORY_SEPARATOR . $name;

if (is_file($cached)) {
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=604800');
    readfile($cached);
    exit;
}

if (!is_dir($dir)) mkdir($dir, 0755, true);

$img = null;
$ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
if ($ext === 'png') $img = @imagecreatefrompng($filePath);
elseif ($ext === 'jpg' || $ext === 'jpeg') $img = @imagecreatefromjpeg($filePath);
elseif ($ext === 'webp') $img = @imagecreatefromwebp($filePath);
elseif ($ext === 'bmp') $img = @imagecreatefrombmp($filePath);
if (!$img) {
    http_response_code(500);
    exit('Cannot decode image');
}

$w = imagesx($img);
$h = imagesy($img);

if ($w > THUMB_MAX_DIM || $h > THUMB_MAX_DIM) {
    $ratio = min(THUMB_MAX_DIM / $w, THUMB_MAX_DIM / $h);
    $nw = (int)($w * $ratio);
    $nh = (int)($h * $ratio);
} else {
    $nw = $w;
    $nh = $h;
}

$thumb = imagecreatetruecolor($nw, $nh);
imagecopyresampled($thumb, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
imagejpeg($thumb, $cached, 80);
imagedestroy($thumb);
imagedestroy($img);

header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=604800');
readfile($cached);
