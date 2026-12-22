<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures;

use ADT\Kanbadt\Model\BoardService;
use ADT\Kanbadt\Model\TicketService;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestBoard;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestMember;
use Doctrine\ORM\EntityManagerInterface;
use Nette\DI\Container;
use Nette\Http\FileUpload;

/** Kontejner, board se dvěma členy (Jana, Petr) a výchozími sloupci; Karel není člen */
final class Scenario
{
	public readonly Container $container;
	public readonly EntityManagerInterface $em;
	public readonly BoardService $boards;
	public readonly TicketService $tickets;
	public readonly TestBoard $board;
	public readonly TestMember $jana;
	public readonly TestMember $petr;
	public readonly TestMember $karel;

	/** @param array<string, mixed> $config */
	public function __construct(array $config = [])
	{
		$this->container = ContainerFactory::create([], $config);
		$this->em = $this->container->getByType(EntityManagerInterface::class);
		$this->boards = $this->container->getByType(BoardService::class);
		$this->tickets = $this->container->getByType(TicketService::class);

		$this->jana = new TestMember('Jana Nováková', 'https://example.com/jana.png');
		$this->petr = new TestMember('Petr Svoboda');
		$this->karel = new TestMember('Karel Dvořák');
		foreach ([$this->jana, $this->petr, $this->karel] as $member) {
			$this->em->persist($member);
		}
		$this->board = $this->createBoard('Web', [$this->jana, $this->petr]);
	}

	/** @param list<TestMember> $members */
	public function createBoard(string $name, array $members): TestBoard
	{
		$board = (new TestBoard())->setName($name);
		foreach ($members as $member) {
			$board->addMember($member);
		}
		$this->boards->setUpNewBoard($board);

		return $board;
	}

	public function upload(string $name, string $content, string $type = 'text/plain'): FileUpload
	{
		$path = TEMP_DIR . '/upload-' . bin2hex(random_bytes(4));
		file_put_contents($path, $content);

		return new FileUpload(['name' => $name, 'full_path' => $name, 'size' => strlen($content), 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'type' => $type]);
	}
}
