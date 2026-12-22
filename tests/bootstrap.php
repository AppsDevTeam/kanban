<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

Tester\Environment::setup();
Tester\Environment::setupFunctions();
date_default_timezone_set('Europe/Prague');

define('TEMP_DIR', __DIR__ . '/temp/' . getmypid());
Nette\Utils\FileSystem::delete(TEMP_DIR);
Nette\Utils\FileSystem::createDir(TEMP_DIR);
