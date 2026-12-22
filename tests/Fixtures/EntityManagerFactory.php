<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;

/** EntityManager nad SQLite v paměti se schématem z testovacích entit */
final class EntityManagerFactory
{
	public static function create(EventManager $eventManager): EntityManager
	{
		$config = ORMSetup::createAttributeMetadataConfig([__DIR__ . '/Entities'], true);
		$config->enableNativeLazyObjects(true);
		$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
		// Mazání sloupce a boardu spoléhá na ON DELETE CASCADE
		$connection->executeStatement('PRAGMA foreign_keys = ON');
		$em = new EntityManager($connection, $config, $eventManager);
		(new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

		return $em;
	}
}
