<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Demo;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;

/** EntityManager dema nad souborem SQLite; prázdnou DB založí a naplní ukázkovými daty */
final class DemoEntityManagerFactory
{
	public static function create(string $path, EventManager $eventManager): EntityManager
	{
		$config = ORMSetup::createAttributeMetadataConfig([dirname(__DIR__, 2) . '/tests/Fixtures/Entities'], true);
		$config->enableNativeLazyObjects(true);
		$isNew = !is_file($path);
		$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $path], $config);
		$connection->executeStatement('PRAGMA foreign_keys = ON');
		$em = new EntityManager($connection, $config, $eventManager);
		if ($isNew) {
			(new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
		}

		return $em;
	}
}
