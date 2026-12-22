<?php

declare(strict_types=1);

use ADT\Kanbadt\Model\Attachments\AttachmentStorage;
use ADT\Kanbadt\Model\Attachments\LocalAttachmentStorage;
use ADT\Kanbadt\Model\BoardService;
use ADT\Kanbadt\Model\EntityClasses;
use ADT\Kanbadt\Model\Entities\Ticket;
use ADT\Kanbadt\Tests\Fixtures\ContainerFactory;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestTicket;
use Doctrine\ORM\EntityManagerInterface;
use Nette\DI\InvalidConfigurationException;
use Nette\Http\FileUpload;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

final class CustomStorage implements AttachmentStorage
{
	public function store(FileUpload $upload): string
	{
		return 'x';
	}

	public function getPath(string $key): ?string
	{
		return null;
	}

	public function delete(string $key): void
	{
	}
}

test('služby, mapování rozhraní a výchozí úložiště', function () {
	$container = ContainerFactory::create();
	Assert::same(TestTicket::class, $container->getByType(EntityClasses::class)->get(Ticket::class));
	Assert::type(LocalAttachmentStorage::class, $container->getByType(AttachmentStorage::class));
	Assert::type(BoardService::class, $container->getByType(BoardService::class));
	// Asociace na rozhraní převedené na entity projektu
	$metadata = $container->getByType(EntityManagerInterface::class)->getClassMetadata(TestTicket::class);
	Assert::same('ADT\Kanbadt\Tests\Fixtures\Entities\TestLane', $metadata->getAssociationTargetClass('lane'));
	Assert::same('ADT\Kanbadt\Tests\Fixtures\Entities\TestMember', $metadata->getAssociationTargetClass('members'));
});

test('vlastní úložiště projektu nahradí výchozí, adresář pak není potřeba', function () {
	$container = ContainerFactory::create([], [
		'kanbadt' => ['attachments' => ['directory' => null]],
		'services' => ['storage' => CustomStorage::class],
	]);
	Assert::type(CustomStorage::class, $container->getByType(AttachmentStorage::class));
});

test('bez adresáře a bez vlastního úložiště chyba konfigurace', function () {
	Assert::exception(
		fn () => ContainerFactory::create([], ['kanbadt' => ['attachments' => ['directory' => null]]]),
		InvalidConfigurationException::class,
		'%a%attachments› directory%a%',
	);
});

test('chybějící nebo špatná entita', function () {
	Assert::exception(
		fn () => ContainerFactory::create([], ['kanbadt' => ['entities' => ['ticket' => 'App\Missing']]]),
		InvalidConfigurationException::class,
		"%a%entities› ticket%a%does not exist.",
	);
	Assert::exception(
		fn () => ContainerFactory::create([], ['kanbadt' => ['entities' => ['ticket' => 'ADT\Kanbadt\Tests\Fixtures\Entities\TestLane']]]),
		InvalidConfigurationException::class,
		'%a%must implement%a%',
	);
	Assert::exception(
		fn () => ContainerFactory::create([], ['kanbadt' => ['icons' => 'emoji']]),
		InvalidConfigurationException::class,
	);
});
