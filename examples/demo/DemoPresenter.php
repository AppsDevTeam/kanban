<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Demo;

use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Ticket;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestBoard;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestMember;
use ADT\Kanbadt\UI\BoardControl;
use ADT\Kanbadt\UI\BoardControlFactory;
use ADT\Kanbadt\UI\BoardListControl;
use ADT\Kanbadt\UI\BoardListControlFactory;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Application\UI\Presenter;
use Nette\DI\Attributes\Inject;

/** Demo: board (akce default, ?id= boardu) a přehled boardů přihlášené Jany (akce list) */
final class DemoPresenter extends Presenter
{
	#[Inject]
	public EntityManagerInterface $em;

	#[Inject]
	public BoardControlFactory $boardControlFactory;

	#[Inject]
	public BoardListControlFactory $boardListControlFactory;

	#[Inject]
	public DemoSeeder $seeder;

	private ?TestBoard $board = null;

	public function startup(): void
	{
		parent::startup();
		$this->seeder->seedIfEmpty();
	}

	public function actionDefault(?int $id = null): void
	{
		$board = $id !== null
			? $this->em->find(TestBoard::class, $id)
			: $this->em->getRepository(TestBoard::class)->findOneBy([], ['id' => 'ASC']);
		if (!$board instanceof TestBoard) {
			$this->error();
		}
		$this->board = $board;
		$this->template->board = $board;
	}

	public function formatTemplateFiles(): array
	{
		return [__DIR__ . '/templates/' . $this->getAction() . '.latte'];
	}

	public function formatLayoutTemplateFiles(): array
	{
		return [__DIR__ . '/templates/@layout.latte'];
	}

	protected function createComponentBoard(): BoardControl
	{
		return $this->boardControlFactory->create($this->board ?? $this->error(), $this->getMe());
	}

	protected function createComponentBoards(): BoardListControl
	{
		/** @var list<Board> $boards */
		$boards = $this->em->getRepository(TestBoard::class)->findBy([], ['id' => 'ASC']);
		$me = $this->getMe();

		return $this->boardListControlFactory->create(
			array_values(array_filter($boards, fn (Board $board): bool => $board->isMember($me))),
			$me,
			fn (Board $board, ?Ticket $ticket): string => $this->link('default', ['id' => $board->getId(), 'board-ticket' => $ticket?->getId()]),
		);
	}

	/** Přihlášená je vždy Jana (první člen) */
	private function getMe(): TestMember
	{
		return $this->em->getRepository(TestMember::class)->findOneBy([], ['id' => 'ASC']) ?? $this->error();
	}
}
