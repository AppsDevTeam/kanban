<?php

declare(strict_types=1);

use ADT\Kanbadt\DI\KanbadtExtension;
use Nette\Bridges\ApplicationDI\ApplicationExtension;
use Nette\Bridges\ApplicationDI\LatteExtension;
use Nette\Bridges\ApplicationDI\RoutingExtension;
use Nette\Bridges\HttpDI\HttpExtension;
use Nette\Bridges\HttpDI\SessionExtension;
use Nette\DI\Compiler;
use Nette\DI\ContainerLoader;

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/DemoEntityManagerFactory.php';
require __DIR__ . '/DemoSeeder.php';
require __DIR__ . '/DemoPresenter.php';

date_default_timezone_set('Europe/Prague');
$tempDir = __DIR__ . '/temp';
@mkdir($tempDir . '/attachments', 0777, true);

$loader = new ContainerLoader($tempDir . '/container', true);
$class = $loader->load(function (Compiler $compiler) use ($tempDir): void {
	$compiler->addConfig(['parameters' => ['tempDir' => $tempDir, 'appDir' => __DIR__]]);
	$compiler->addExtension('application', new ApplicationExtension(true, [__DIR__], $tempDir));
	// inject až za application: ta presenterům přidá tag inject v beforeCompile
	$compiler->addExtension('inject', new Nette\DI\Extensions\InjectExtension());
	$compiler->addExtension('routing', new RoutingExtension(true));
	$compiler->addExtension('http', new HttpExtension(false));
	$compiler->addExtension('session', new SessionExtension(true, false));
	$compiler->addExtension('latte', new LatteExtension($tempDir . '/latte', true));
	$compiler->addExtension('kanbadt', new KanbadtExtension());
	$compiler->loadConfig(__DIR__ . '/config.neon');
	$compiler->addConfig(['services' => [ADT\Kanbadt\Demo\DemoSeeder::class]]);
}, 'demo');

/** @var Nette\DI\Container $container */
$container = new $class();
$container->initialize();
$container->getByType(Nette\Application\Application::class)->run();
