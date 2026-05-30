<?php
declare(strict_types=1);

use AI\ImageManager\Services\ConfigurationService;

require_once __DIR__ . '/../vendor/autoload.php';
ConfigurationService::init(__DIR__ . '/config.test.env');