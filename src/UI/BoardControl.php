<?php

declare(strict_types=1);

namespace ADT\Kanbadt\UI;

use ADT\Kanbadt\KanbadtConfig;
use ADT\Kanbadt\Model\Attachments\AttachmentRejectedException;
use ADT\Kanbadt\Model\BoardService;
use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Enums\LabelColor;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\Model\Entities\Ticket;
use ADT\Kanbadt\Model\Progress;
use ADT\Kanbadt\Model\TextFormatter;
use ADT\Kanbadt\Model\TicketService;
use ADT\Kanbadt\Model\Timeline\TimelineBuilder;
use ADT\Kanbadt\UI\Icons\IconRenderer;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Responses\CallbackResponse;
use Nette\Application\Responses\FileResponse;
use Nette\Http\FileUpload;
use Nette\Http\IRequest;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Nette\Utils\Strings;

/**
 * Board jako v Trellu: lišta (pohled, postup, členové, Jen moje tikety), sloupce s přetahovanými
 * tikety nebo časová osa a modal detailu tiketu. Každý signál hledá sloupec, tiket i vše pod ním
 * jen v boardu komponenty, cizí ID = 404. Po změně se s AJAXem překreslí board a otevřený detail,
 * bez JS přesměrování (s otevřeným tiketem v parametru `ticket`).
 */
class BoardControl extends BaseControl
{
	public const string VIEW_TIMELINE = 'timeline';

	/** '' nástěnka, VIEW_TIMELINE časová osa */
	#[Persistent]
	public string $view = '';

	/** Tiket otevřený v detailu - jeho snippety se vykreslí */
	private ?Ticket $openedTicket = null;

	/** Detail otevřený z adresy (?<komponenta>-ticket=) - JS ukáže modal hned po načtení */
	private bool $openedFromUrl = false;

	/** Lištu (postup, členové, Jen moje tikety) kreslí projekt jinde přes renderToolbar() */
	private bool $separateToolbar = false;

	private bool $preloaded = false;

	private string $markerTitle = 'Události';

	private string $markerIcon = 'calendar-day';

	public function __construct(
		private readonly Board $board,
		Member $currentMember,
		private readonly BoardService $boardService,
		private readonly TicketService $ticketService,
		private readonly TimelineBuilder $timelineBuilder,
		private readonly TextFormatter $textFormatter,
		KanbadtConfig $config,
		IconRenderer $icons,
		IRequest $httpRequest,
	) {
		parent::__construct($currentMember, $icons, $httpRequest, $config);
	}

	public function getBoard(): Board
	{
		return $this->board;
	}

	/** Řádek značek časové osy (TimelineMarkerProvider) - název a ikona */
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
		$ticketId = $params['ticket'] ?? null;
		if (is_scalar($ticketId) && ctype_digit((string) $ticketId)) {
			$this->openedTicket = $this->boardService->findTicket($this->board, (int) $ticketId);
			$this->openedFromUrl = $this->openedTicket !== null;
		}
	}

	/** Lišta komponenty jinde na stránce ({control board:toolbar}), třeba v hlavičce projektu */
	public function setSeparateToolbar(bool $separate = true): static
	{
		$this->separateToolbar = $separate;
		return $this;
	}

	/** Postup, členové a Jen moje tikety - pro projekt, který lištu kreslí jinde (setSeparateToolbar()) */
	public function renderToolbar(): void
	{
		$template = $this->getTemplate();
		assert($template instanceof \Nette\Bridges\ApplicationLatte\Template);
		$template->render(__DIR__ . '/templates/board.latte', [
			'part' => 'toolbar',
			'board' => $this->board,
			'isTimeline' => $this->view === self::VIEW_TIMELINE,
			'progress' => $this->boardProgress(),
		]);
	}

	private function boardProgress(): ?int
	{
		$this->preload();
		$tickets = [];
		foreach ($this->board->getLanes() as $lane) {
			array_push($tickets, ...$lane->getTickets()->toArray());
		}

		return Progress::ofTickets($tickets);
	}

	private function preload(): void
	{
		if (!$this->preloaded) {
			$this->ticketService->preloadBoard($this->board);
			$this->preloaded = true;
		}
	}

	public function render(): void
	{
		$board = $this->board;
		$this->preload();
		$today = new \DateTimeImmutable('today');
		$isTimeline = $this->view === self::VIEW_TIMELINE;

		$tickets = [];
		foreach ($board->getLanes() as $lane) {
			array_push($tickets, ...$lane->getTickets()->toArray());
		}

		$params = [];
		$params['part'] = 'board';
		$params['toolbarInBoard'] = !$this->separateToolbar || $this->snippetMode;
		$params['board'] = $board;
		$params['today'] = $today;
		$params['isTimeline'] = $isTimeline;
		$params['timeline'] = $isTimeline ? $this->timelineBuilder->forBoard($board, $today) : null;
		$params['markerTitle'] = $this->markerTitle;
		$params['markerIcon'] = $this->markerIcon;
		$params['viewSwitch'] = $this->viewSwitch;
		$params['progress'] = Progress::ofTickets($tickets);
		$params['commentCounts'] = $this->ticketService->countComments($board);
		$params['openedTicket'] = $this->openedTicket;
		$params['openedFromUrl'] = $this->openedFromUrl;
		$params['feed'] = $this->openedTicket !== null ? $this->ticketService->getFeed($this->openedTicket) : [];
		$params['currentMemberId'] = $this->getCurrentMemberId();
		$params['labelColors'] = LabelColor::cases();
		$params['textFormatter'] = $this->textFormatter;
		$params['tasks'] = $this->config->tasks;
		// Popover v posuvném sloupci detailu by se ořízl - fixed pozice, od kraje okna 16 px
		$params['popperConfig'] = Json::encode([
			'strategy' => 'fixed',
			'modifiers' => [
				['name' => 'preventOverflow', 'options' => ['padding' => 16]],
				['name' => 'offset', 'options' => ['offset' => [0, 2]]],
			],
		]);
		$params['mentionCandidates'] = array_map(fn (Member $member): array => [
			'id' => $member->getId(),
			'name' => $member->getMemberName(),
			'avatar' => $member->getMemberAvatarUrl(),
			'initials' => self::initials($member->getMemberName()),
		], self::sortMembers($board->getMembers()));
		$params['ticketLink'] = fn (Ticket $ticket): string => $this->link('openTicket!', ['ticketId' => $ticket->getId()]);
		$template = $this->getTemplate();
		assert($template instanceof \Nette\Bridges\ApplicationLatte\Template);
		$template->render(__DIR__ . '/templates/board.latte', $params);
	}

	// --- Board ---------------------------------------------------------------------------------

	public function handleAddLane(): void
	{
		$name = $this->postedText('name', 100);
		if ($name !== '') {
			$this->boardService->addLane($this->board, $name);
		}
		$this->redrawBoard();
	}

	public function handleRenameLane(int $laneId): void
	{
		$lane = $this->found($this->boardService->findLane($this->board, $laneId));
		$name = $this->postedText('name', 100);
		if ($name !== '') {
			$this->boardService->renameLane($lane, $name);
		}
		$this->redrawBoard();
	}

	public function handleDeleteLane(int $laneId): void
	{
		$lane = $this->found($this->boardService->findLane($this->board, $laneId));
		if ($this->openedTicket !== null && $this->openedTicket->getLane() === $lane) {
			$this->openedTicket = null;
		}
		$this->boardService->deleteLane($lane);
		$this->message('Sloupec byl smazán.', 'success');
		$this->redrawBoard();
	}

	/** Přetažení sloupce - POST laneId, position (index v cílovém pořadí) */
	public function handleMoveLane(): void
	{
		$lane = $this->found($this->boardService->findLane($this->board, $this->postedInt('laneId')));
		$this->boardService->moveLane($lane, $this->postedInt('position'));
		$this->movedResponse();
	}

	public function handleAddTicket(int $laneId): void
	{
		$lane = $this->found($this->boardService->findLane($this->board, $laneId));
		$title = $this->postedText('title', 255);
		if ($title !== '') {
			$this->boardService->addTicket($lane, $title, $this->currentMember);
		}
		$this->redrawBoard();
	}

	/** Přetažení tiketu - POST ticketId, laneId, position */
	public function handleMoveTicket(): void
	{
		$this->boardService->moveTicket(
			$this->findTicket($this->postedInt('ticketId')),
			$this->found($this->boardService->findLane($this->board, $this->postedInt('laneId'))),
			$this->postedInt('position'),
			$this->currentMember,
		);
		$this->movedResponse();
	}

	/** Přetažení pruhu na časové ose - POST ticketId, startDate, dueDate (Y-m-d, prázdné = bez data) */
	public function handleTimelineDates(): void
	{
		$ticket = $this->findTicket($this->postedInt('ticketId'));
		$start = $this->postedDate('startDate');
		$due = $this->postedDate('dueDate');
		if ($start !== null && $due !== null && $start > $due) {
			$this->error('Začátek je po termínu.', 400);
		}
		$this->ticketService->setDates($ticket, $start, $due, $this->currentMember);
		$this->redrawBoard();
	}

	/**
	 * Obnova po změně jinde (push projektu): board, a s ticketId i otevřený detail (JS ho pošle,
	 * jen když uživatel v detailu nic nerozepsal). Smazaný tiket detail zavře.
	 */
	public function handleRefresh(int $ticketId = 0): void
	{
		$this->redrawBoard();
		if ($ticketId > 0) {
			$ticket = $this->boardService->findTicket($this->board, $ticketId);
			if ($ticket !== null) {
				$this->redrawDetail($ticket);
			} else {
				$this->getPresenter()->getPayload()->kbTicketModal = 'close';
			}
		}
	}

	// --- Detail tiketu -------------------------------------------------------------------------

	public function handleOpenTicket(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		if (!$this->isAjax()) {
			$this->redirect('this', ['ticket' => $ticketId]);
		}
		$this->openedTicket = $ticket;
		$this->getPresenter()->getPayload()->kbTicketModal = $ticketId;
		$this->redrawControl('ticketArea');
		$this->redrawControl('ticketModal');
	}

	public function handleRenameTicket(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		$title = $this->postedText('title', 255);
		if ($title !== '') {
			$this->ticketService->rename($ticket, $title);
		}
		$this->redrawTicket($ticket);
	}

	public function handleSaveTicketDescription(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		$description = trim((string) $this->httpRequest->getPost('description'));
		$this->ticketService->setDescription($ticket, $description !== '' ? $description : null, $this->currentMember);
		$this->redrawTicket($ticket);
	}

	public function handleToggleTicketCompleted(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		$this->ticketService->toggleCompleted($ticket, $this->currentMember);
		$this->redrawTicket($ticket);
	}

	public function handleMoveTicketToLane(int $ticketId, int $laneId): void
	{
		$ticket = $this->findTicket($ticketId);
		$lane = $this->found($this->boardService->findLane($this->board, $laneId));
		if ($ticket->getLane() !== $lane) {
			$this->boardService->moveTicket($ticket, $lane, count($lane->getTickets()), $this->currentMember);
		}
		$this->redrawTicket($ticket);
	}

	/** Začátek a termín - POST startDate, dueDate (Y-m-d), remove = obojí smazat */
	public function handleSaveTicketDates(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		$remove = (bool) $this->httpRequest->getPost('remove');
		$start = $remove ? null : $this->postedDate('startDate');
		$due = $remove ? null : $this->postedDate('dueDate');
		if ($start !== null && $due !== null && $start > $due) {
			$this->message('Začátek je až po termínu. Zvolte začátek nejpozději v den termínu.', 'warning');
		} else {
			$this->ticketService->setDates($ticket, $start, $due, $this->currentMember);
		}
		$this->redrawTicket($ticket);
	}

	/** Přidat nebo odebrat člena; odebrat jde i toho, kdo mezitím z boardu odešel */
	public function handleToggleTicketMember(int $ticketId, int $memberId): void
	{
		$ticket = $this->findTicket($ticketId);
		$member = $this->ticketService->findMember($this->board, $memberId);
		if ($member === null) {
			foreach ($ticket->getMembers() as $ticketMember) {
				if ($ticketMember->getId() === $memberId) {
					$member = $ticketMember;
				}
			}
		}
		$this->ticketService->toggleMember($ticket, $this->found($member), $this->currentMember);
		$this->redrawTicket($ticket);
	}

	public function handleToggleTicketLabel(int $ticketId, int $labelId): void
	{
		$ticket = $this->findTicket($ticketId);
		$this->ticketService->toggleLabel($ticket, $this->found($this->ticketService->findLabel($ticket, $labelId)));
		$this->redrawTicket($ticket);
	}

	/** Nový štítek (labelId 0) nebo úprava - POST name, color */
	public function handleSaveTicketLabel(int $ticketId, int $labelId = 0): void
	{
		$ticket = $this->findTicket($ticketId);
		$label = $labelId > 0 ? $this->found($this->ticketService->findLabel($ticket, $labelId)) : null;
		$color = LabelColor::tryFrom((string) $this->httpRequest->getPost('color')) ?? LabelColor::GREEN;
		$name = $this->postedText('name', 100);
		$this->ticketService->saveLabel($ticket, $label, $name !== '' ? $name : null, $color);
		$this->redrawTicket($ticket);
	}

	public function handleDeleteTicketLabel(int $ticketId, int $labelId): void
	{
		$ticket = $this->findTicket($ticketId);
		$this->ticketService->deleteLabel($this->found($this->ticketService->findLabel($ticket, $labelId)));
		$this->redrawTicket($ticket);
	}

	public function handleAddTicketChecklist(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		$title = $this->postedText('title', 255);
		$this->ticketService->addChecklist($ticket, $title !== '' ? $title : 'Seznam', $this->currentMember);
		$this->redrawTicket($ticket);
	}

	public function handleRenameTicketChecklist(int $ticketId, int $checklistId): void
	{
		$ticket = $this->findTicket($ticketId);
		$checklist = $this->found($this->ticketService->findChecklist($ticket, $checklistId));
		$title = $this->postedText('title', 255);
		if ($title !== '') {
			$this->ticketService->renameChecklist($checklist, $title);
		}
		$this->redrawTicket($ticket);
	}

	public function handleDeleteTicketChecklist(int $ticketId, int $checklistId): void
	{
		$ticket = $this->findTicket($ticketId);
		$this->ticketService->deleteChecklist($this->found($this->ticketService->findChecklist($ticket, $checklistId)));
		$this->redrawTicket($ticket);
	}

	/** Položka - POST text, assignee (komu patří, @ v položce), assigneeTask (založit mu úkol) */
	public function handleAddChecklistItem(int $ticketId, int $checklistId): void
	{
		$ticket = $this->findTicket($ticketId);
		$checklist = $this->found($this->ticketService->findChecklist($ticket, $checklistId));
		$text = $this->postedText('text', 500);
		if ($text !== '') {
			$this->ticketService->addChecklistItem(
				$checklist,
				$text,
				$this->currentMember,
				$this->postedAssignee(null),
				$this->config->tasks && (bool) $this->httpRequest->getPost('assigneeTask'),
			);
		}
		$this->redrawTicket($ticket);
	}

	public function handleToggleChecklistItem(int $ticketId, int $itemId): void
	{
		$ticket = $this->findTicket($ticketId);
		$this->ticketService->toggleChecklistItem($this->found($this->ticketService->findChecklistItem($ticket, $itemId)), $this->currentMember);
		$this->redrawTicket($ticket);
	}

	public function handleEditChecklistItem(int $ticketId, int $itemId): void
	{
		$ticket = $this->findTicket($ticketId);
		$item = $this->found($this->ticketService->findChecklistItem($ticket, $itemId));
		$text = $this->postedText('text', 500);
		if ($text !== '') {
			$this->ticketService->editChecklistItem(
				$item,
				$text,
				$this->currentMember,
				$this->postedAssignee($item->getAssignee()),
				$this->config->tasks && (bool) $this->httpRequest->getPost('assigneeTask'),
			);
		}
		$this->redrawTicket($ticket);
	}

	public function handleDeleteChecklistItem(int $ticketId, int $itemId): void
	{
		$ticket = $this->findTicket($ticketId);
		$this->ticketService->deleteChecklistItem($this->found($this->ticketService->findChecklistItem($ticket, $itemId)));
		$this->redrawTicket($ticket);
	}

	/** Komentář - POST text, mentions[] (označení z našeptávače), tasks[] (komu založit úkol) */
	public function handleAddTicketComment(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		$text = trim((string) $this->httpRequest->getPost('text'));
		if ($text !== '') {
			$tasks = $this->config->tasks ? $this->postedIds('tasks') : [];
			$this->ticketService->addComment($ticket, $this->currentMember, $text, $this->postedIds('mentions'), $tasks);
		}
		$this->redrawTicket($ticket);
	}

	/** Upravit a smazat smí komentář jen jeho autor */
	public function handleEditTicketComment(int $ticketId, int $commentId): void
	{
		$ticket = $this->findTicket($ticketId);
		$comment = $this->findOwnComment($ticket, $commentId);
		$text = trim((string) $this->httpRequest->getPost('text'));
		if ($text !== '') {
			$this->ticketService->editComment($comment, $text);
		}
		$this->redrawTicket($ticket);
	}

	public function handleDeleteTicketComment(int $ticketId, int $commentId): void
	{
		$ticket = $this->findTicket($ticketId);
		$this->ticketService->deleteComment($this->findOwnComment($ticket, $commentId));
		$this->redrawTicket($ticket);
	}

	/** Přílohy - POST files[] (JS je posílá hned po výběru nebo přetažení souboru) */
	public function handleUploadTicketAttachment(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		$uploads = $this->httpRequest->getFiles()['files'] ?? [];
		foreach (is_array($uploads) ? $uploads : [$uploads] as $upload) {
			if (!$upload instanceof FileUpload || !$upload->isOk()) {
				$this->message('Soubor se nepodařilo nahrát. Zkuste to znovu.', 'danger');
				break;
			}
			try {
				$this->ticketService->addAttachment($ticket, $upload, $this->currentMember);
			} catch (AttachmentRejectedException $e) {
				$this->message($e->getMessage(), 'danger');
			}
		}
		$this->redrawTicket($ticket);
	}

	public function handleDeleteTicketAttachment(int $ticketId, int $attachmentId): void
	{
		$ticket = $this->findTicket($ticketId);
		$this->ticketService->deleteAttachment($this->found($this->ticketService->findAttachment($ticket, $attachmentId)));
		$this->redrawTicket($ticket);
	}

	/** Stažení přílohy; obrázky inline (náhled), ostatní jako soubor */
	public function handleAttachment(int $attachmentId): void
	{
		$attachment = $this->found($this->ticketService->findAttachmentInBoard($this->board, $attachmentId));
		$path = $this->ticketService->getAttachmentPath($attachment);
		if ($path === null) {
			$this->error();
		}
		$image = $attachment->isImage();

		$this->getPresenter()->getHttpResponse()->setHeader('X-Content-Type-Options', 'nosniff');
		$this->getPresenter()->sendResponse(new FileResponse($path, $attachment->getName(), $image ? $attachment->getContentType() : 'application/octet-stream', !$image));
	}

	/** Všechny přílohy tiketu v jednom ZIPu */
	public function handleAttachments(int $ticketId): void
	{
		$ticket = $this->findTicket($ticketId);
		if ($ticket->getAttachments()->isEmpty()) {
			$this->error();
		}
		$zip = $this->ticketService->createAttachmentsZip($ticket);
		$fileName = (Strings::webalize($ticket->getTitle()) ?: 'tiket') . '-prilohy.zip';
		$this->getPresenter()->sendResponse(new CallbackResponse(static function ($httpRequest, $httpResponse) use ($zip, $fileName): void {
			$httpResponse->setContentType('application/zip');
			$httpResponse->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"');
			$httpResponse->setHeader('Content-Length', (string) filesize($zip));
			readfile($zip);
			FileSystem::delete($zip);
		}));
	}

	public function handleDeleteTicket(int $ticketId): void
	{
		$this->ticketService->delete($this->findTicket($ticketId));
		$this->openedTicket = null;
		$this->message('Tiket byl smazán.', 'success');
		if ($this->isAjax()) {
			$this->getPresenter()->getPayload()->kbTicketModal = 'close';
		}
		$this->redrawBoard();
	}

	// --- Pomocné -------------------------------------------------------------------------------

	private function findTicket(int $ticketId): Ticket
	{
		return $this->found($this->boardService->findTicket($this->board, $ticketId));
	}

	private function findOwnComment(Ticket $ticket, int $commentId): \ADT\Kanbadt\Model\Entities\Comment
	{
		$comment = $this->found($this->ticketService->findComment($ticket, $commentId));
		if ($comment->getAuthor()->getId() !== $this->currentMember->getId()) {
			$this->error('Komentář může upravit jen jeho autor.', 403);
		}

		return $comment;
	}

	/**
	 * Přiřazený položky z POST assignee: ID člena boardu, prázdné = nikdo. Bez pole zůstane
	 * $current, stejně tak přiřazený, kterého mezitím z boardu odebrali.
	 */
	private function postedAssignee(?Member $current): ?Member
	{
		$value = $this->httpRequest->getPost('assignee');
		if ($value === null) {
			return $current;
		}
		$id = (int) $value;
		if ($id <= 0) {
			return null;
		}
		if ($current !== null && $current->getId() === $id) {
			return $current;
		}

		return $this->found($this->ticketService->findMember($this->board, $id));
	}

	/** Přesun z přetažení: stránka ho už ukazuje (postup se nemění), stačí potvrdit; bez JS přesměrovat */
	private function movedResponse(): void
	{
		if (!$this->isAjax()) {
			$this->redirect('this');
		}
		$this->sendPayload();
	}

	private function redrawBoard(): void
	{
		$this->redrawOrRedirect('board', 'progress');
	}

	/** Překreslí otevřený detail a board, bez JS přesměruje na board s otevřeným tiketem */
	private function redrawTicket(Ticket $ticket): void
	{
		if (!$this->isAjax()) {
			$this->redirect('this', ['ticket' => $ticket->getId()]);
		}
		$this->redrawControl('board');
		$this->redrawControl('progress');
		$this->redrawDetail($ticket);
	}

	private function redrawDetail(Ticket $ticket): void
	{
		$this->openedTicket = $ticket;
		$this->redrawControl('ticketArea');
		foreach (['ticketHeader', 'ticketMain', 'ticketActivity'] as $snippet) {
			$this->redrawControl($snippet);
		}
	}
}
