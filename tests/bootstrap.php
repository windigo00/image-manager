<?php
declare(strict_types=1);

use AI\ImageManager\Services\ConfigurationService;

require_once __DIR__ . '/../vendor/autoload.php';
$ini_array = parse_ini_file(__DIR__ . '/config.test.env');
if ($ini_array === false) {
    throw new Exception("Error Processing Request", 1);
}
ConfigurationService::init($ini_array);