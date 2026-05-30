<?php
declare(strict_types=1);

use AI\ImageManager\Core\HttpRequest;
use AI\ImageManager\GalleryController;
use AI\ImageManager\Services\ImageRepository;
use AI\ImageManager\Services\ImageService;
use AI\ImageManager\Services\ConfigurationService;
use AI\ImageManager\Services\DbConnectionService;

require_once __DIR__ . '/../src/bootstrap.php';

$config = ConfigurationService::getInstance();
$controller = new GalleryController(
    new ImageRepository(DbConnectionService::getDb($config)),
    new ImageService(
        $config->getThumbnailDirectory(),
        $config->getThumbnailMaximalDimension(),
    ),
    new HttpRequest(),
);

$controller->handleRequest();
