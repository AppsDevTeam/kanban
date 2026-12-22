<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures;

use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\Model\Entities\Ticket;
use ADT\Kanbadt\UI\BoardControl;
use ADT\Kanbadt\UI\BoardControlFactory;
use ADT\Kanbadt\UI\BoardListControl;
use ADT\Kanbadt\UI\BoardListControlFactory;
use Nette\Application\UI\Presenter;
use Nette\DI\Attributes\Inject;

/** Presenter projektu v testech komponent: board a přehled boardů přihlášeného člena */
final class TestPresenter extends Presenter
{
	public static Board $board;

	/** @var list<Board> */
	public static array $boards = [];

	public static Member $member;

	public static bool $separateToolbar = false;

	#[Inject]
	public BoardControlFactory $boardControlFactory;

	#[Inject]
	public BoardListControlFactory $boardListControlFactory;

	public function formatLayoutTemplateFiles(): array
	{
		return [];
	}

	public function formatTemplateFiles(): array
	{
		return [__DIR__ . '/templates/' . $this->getAction() . '.latte'];
	}

	protected function createComponentBoard(): BoardControl
	{
		return $this->boardControlFactory->create(self::$board, self::$member)->setSeparateToolbar(self::$separateToolbar);
	}

	protected function createComponentBoards(): BoardListControl
	{
		return $this->boardListControlFactory->create(
			self::$boards,
			self::$member,
			fn (Board $board, ?Ticket $ticket): string => '/board/' . $board->getId() . ($ticket !== null ? '?ticket=' . $ticket->getId() : ''),
		);
	}
}
