<?php

declare(strict_types=1);

namespace ADT\Kanbadt\UI;

use ADT\Kanbadt\KanbadtConfig;
use ADT\Kanbadt\Model\BoardService;
use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\Model\Entities\Ticket;
use ADT\Kanbadt\Model\Progress;
use ADT\Kanbadt\Model\TicketService;
use ADT\Kanbadt\Model\Timeline\TimelineBuilder;
use ADT\Kanbadt\UI\Icons\IconRenderer;
use Nette\Application\Attributes\Persistent;
use Nette\Http\IRequest;

/**
 * Přehled boardů: dlaždice (počet tiketů, po termínu, postup, členové) nebo časová osa všech
 * boardů, kde jde pruh přetáhnout. Tiket se otevírá na jeho boardu (odkaz z $boardLink).
 */
class BoardListControl extends BaseControl
{
	public const string VIEW_TIMELINE = 'timeline';

	#[Persistent]
	public string $view = '';

	/** @var callable(Board, ?Ticket): string */
	private $boardLink;

	private string $emptyTitle = 'Zatím nejste v žádném boardu';

	private string $emptyText = 'Board je nástěnka s tikety, které se přetahují mezi sloupci.';

	private string $markerTitle = 'Události';

	private string $markerIcon = 'calendar-day';

	/**
	 * @param list<Board> $boards
	 * @param callable(Board, ?Ticket): string $boardLink
	 */
	public function __construct(
		private readonly array $boards,
		Member $currentMember,
		callable $boardLink,
		private readonly BoardService $boardService,
		private readonly TicketService $ticketService,
		private readonly Progress $progress,
		private readonly TimelineBuilder $timelineBuilder,
		IconRenderer $icons,
		IRequest $httpRequest,
		KanbadtConfig $config,
	) {
		parent::__construct($currentMember, $icons, $httpRequest, $config);
		$this->boardLink = $boardLink;
	}

	/** Text prázdného seznamu (co board je a jak ho založit) */
	/** Výzva v prázdném seznamu: nadpis a text pod ním */
	public function setEmptyText(string $emptyText, ?string $emptyTitle = null): static
	{
		$this->emptyText = $emptyText;
		if ($emptyTitle !== null) {
			$this->emptyTitle = $emptyTitle;
		}
		return $this;
	}

	public function setMarkerRow(string $title, string $icon = 'calendar-day'): static
	{
		$this->markerTitle = $title;
		$this->markerIcon = $icon;
		return $this;
	}

	public function loadState(array $params): void
	{
		parent::loadState($params);
		if ($this->view !== self::VIEW_TIMELINE) {
			$this->view = '';
		}
	}

	public function render(): void
	{
		$today = new \DateTimeImmutable('today');
		$isTimeline = $this->view === self::VIEW_TIMELINE;

		$params = [];
		$params['boards'] = $this->boards;
		$params['isTimeline'] = $isTimeline;
		$params['viewSwitch'] = $this->viewSwitch;
		$params['emptyText'] = $this->emptyText;
		$params['emptyTitle'] = $this->emptyTitle;
		$params['markerTitle'] = $this->markerTitle;
		$params['markerIcon'] = $this->markerIcon;
		$params['timeline'] = $isTimeline && $this->boards !== [] ? $this->timelineBuilder->forBoards($this->boards, $today) : null;
		$summary = !$isTimeline ? $this->progress->forBoards($this->boards, $today) : [];
		$params['summary'] = $summary;
		$params['ticketCounts'] = array_map(static fn (array $item): string => self::ticketCountLabel($item['tickets']), $summary);
		$params['boardLink'] = $this->boardLink;
		$params['ticketLink'] = fn (Ticket $ticket): string => ($this->boardLink)($ticket->getBoard(), $ticket);
		$template = $this->getTemplate();
		assert($template instanceof \Nette\Bridges\ApplicationLatte\Template);
		$template->render(__DIR__ . '/templates/boardList.latte', $params);
	}

	/** Přetažení pruhu na ose - POST ticketId, startDate, dueDate; jen tiket boardu ze seznamu */
	public function handleTimelineDates(): void
	{
		$ticket = $this->found($this->boardService->findTicketInBoards($this->boards, $this->postedInt('ticketId')));
		$start = $this->postedDate('startDate');
		$due = $this->postedDate('dueDate');
		if ($start !== null && $due !== null && $start > $due) {
			$this->error('Začátek je po termínu.', 400);
		}
		$this->ticketService->setDates($ticket, $start, $due, $this->currentMember);
		$this->redrawOrRedirect('boards');
	}

	/** Změna jinde (push projektu) - seznam nebo osa se překreslí */
	public function handleRefresh(): void
	{
		$this->redrawOrRedirect('boards');
	}

	private static function ticketCountLabel(int $count): string
	{
		return $count . ' ' . match (true) {
			$count === 1 => 'tiket',
			$count >= 2 && $count <= 4 => 'tikety',
			default => 'tiketů',
		};
	}
}
