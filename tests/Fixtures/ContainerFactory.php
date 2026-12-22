<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures;

use ADT\Kanbadt\DI\KanbadtExtension;
use Nette\Bridges\ApplicationDI\ApplicationExtension;
use Nette\Bridges\ApplicationDI\LatteExtension;
use Nette\Bridges\ApplicationDI\RoutingExtension;
use Nette\Bridges\HttpDI\HttpExtension;
use Nette\Bridges\HttpDI\SessionExtension;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;

/**
 * Skutečný DI kontejner jako v projektu: KanbadtExtension, Doctrine nad SQLite v paměti
 * a základ Nette aplikace (http, session, latte), aby šly vykreslit komponenty.
 */
final class ContainerFactory
{
	/**
	 * @param list<string> $configFiles další neon soubory
	 * @param array<string, mixed> $config konfigurace navíc (přepíše soubory)
	 */
	public static function create(array $configFiles = [], array $config = [], bool $withDefaultConfig = true): Container
	{
		$tempDir = TEMP_DIR;
		$loader = new ContainerLoader($tempDir . '/container', true);
		$files = $withDefaultConfig ? [__DIR__ . '/config.neon', ...$configFiles] : $configFiles;
		$class = $loader->load(function (Compiler $compiler) use ($files, $config, $tempDir): void {
			$compiler->addConfig(['parameters' => ['tempDir' => $tempDir, 'appDir' => __DIR__]]);
			$compiler->addExtension('application', new ApplicationExtension(false, [], $tempDir));
			$compiler->addExtension('routing', new RoutingExtension(false));
			$compiler->addExtension('http', new HttpExtension(true));
			$compiler->addExtension('session', new SessionExtension(false, true));
			$compiler->addExtension('latte', new LatteExtension($tempDir . '/latte'));
			$compiler->addExtension('kanbadt', new KanbadtExtension());
			foreach ($files as $file) {
				$compiler->loadConfig($file);
			}
			$compiler->addConfig($config);
		}, [$files, $config, $tempDir]);

		/** @var Container */
		return new $class();
	}
}
