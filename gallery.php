<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/src/ImageRepository.php';
require_once __DIR__ . '/src/ImageService.php';
require_once __DIR__ . '/src/GalleryController.php';

$pdo = getDb();
$imageRepo = new App\ImageRepository($pdo);
$imageService = new App\ImageService(THUMB_DIR, THUMB_MAX_DIM);
$controller = new App\GalleryController($imageRepo, $imageService);

$controller->handleRequest();
