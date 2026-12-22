<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model;

use ADT\Kanbadt\KanbadtConfig;
use ADT\Kanbadt\Model\Attachments\AttachmentRejectedException;
use ADT\Kanbadt\Model\Attachments\AttachmentStorage;
use ADT\Kanbadt\Model\Entities\Activity;
use ADT\Kanbadt\Model\Entities\Attachment;
use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Checklist;
use ADT\Kanbadt\Model\Entities\ChecklistItem;
use ADT\Kanbadt\Model\Entities\Comment;
use ADT\Kanbadt\Model\Entities\Enums\ActivityType;
use ADT\Kanbadt\Model\Entities\Enums\LabelColor;
use ADT\Kanbadt\Model\Entities\Label;
use ADT\Kanbadt\Model\Entities\Lane;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\Model\Entities\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Http\FileUpload;

/**
 * Detail tiketu jako v Trellu: členové, štítky, termíny, popis, kontrolní seznamy, přílohy
 * a komentáře. Změny, které Trello ukazuje v aktivitě, jdou do historie tiketu (ActivityLog).
 * Kdo co smí, hlídá projekt (člen boardu); služba hlídá jen to, co patří k tiketu (člen tiketu
 * je člen boardu, štítek je štítek boardu). Notifikace a úkoly dělá projekt v událostech.
 */
final class TicketService
{
	/** @var array<callable(Ticket, Member, Member): void> člen přidaný k tiketu (ne když se přidá sám) */
	public array $onMemberAdded = [];

	/** @var array<callable(Comment, Member, Member, bool): void> označení v komentáři (sám sebe jen s úkolem) */
	public array $onMention = [];

	/** @var array<callable(ChecklistItem, Member, Member, bool): void> položka přiřazená kolegovi (sám sobě jen s úkolem) */
	public array $onChecklistItemAssigned = [];

	/** @var array<callable(Board): void> po každé změně tiketu */
	public array $onChange = [];

	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly EntityClasses $classes,
		private readonly ActivityLog $activityLog,
		private readonly KanbadtConfig $config,
		private readonly AttachmentStorage $storage,
		private readonly Orphans $orphans,
	) {
	}

	public function rename(Ticket $ticket, string $title): void
	{
		$ticket->setTitle($title);
		$this->flush($ticket);
	}

	public function setDescription(Ticket $ticket, ?string $description, Member $actor): void
	{
		$previous = $ticket->getDescription();
		if ($description === $previous) {
			return;
		}
		$ticket->setDescription($description);
		$this->activityLog->log($ticket, $actor, ActivityType::DESCRIPTION_CHANGED, [
			'change' => match (true) {
				$previous === null => 'added',
				$description === null => 'removed',
				default => 'edited',
			},
		]);
		$this->flush($ticket);
	}

	public function toggleCompleted(Ticket $ticket, Member $actor): void
	{
		$ticket->setCompleted(!$ticket->isCompleted());
		$this->activityLog->log($ticket, $actor, $ticket->isCompleted() ? ActivityType::COMPLETED : ActivityType::REOPENED);
		$this->flush($ticket);
	}

	public function setDates(Ticket $ticket, ?\DateTimeImmutable $start, ?\DateTimeImmutable $due, Member $actor): void
	{
		if ($start !== null && $due !== null && $start > $due) {
			throw new \InvalidArgumentException('Začátek je až po termínu.');
		}
		if ($start == $ticket->getStartDate() && $due == $ticket->getDueDate()) {
			return;
		}
		$ticket->setStartDate($start)->setDueDate($due);
		$this->activityLog->log($ticket, $actor, ActivityType::DATES_CHANGED, [
			'start' => $start?->format('Y-m-d'),
			'due' => $due?->format('Y-m-d'),
		]);
		$this->flush($ticket);
	}

	/** Přidá nebo odebere člena tiketu; přidat jde jen člena boardu */
	public function toggleMember(Ticket $ticket, Member $member, Member $actor): void
	{
		if ($ticket->hasMember($member)) {
			$ticket->removeMember($member);
			$this->activityLog->log($ticket, $actor, ActivityType::MEMBER_REMOVED, ['member' => $member->getMemberName()]);
			$this->flush($ticket);
			return;
		}
		if (!$ticket->getBoard()->isMember($member)) {
			throw new \InvalidArgumentException('Člen tiketu musí být členem boardu.');
		}
		$ticket->addMember($member);
		$this->activityLog->log($ticket, $actor, ActivityType::MEMBER_ADDED, ['member' => $member->getMemberName()]);
		$this->flush($ticket);
		if (!self::same($member, $actor)) {
			foreach ($this->onMemberAdded as $callback) {
				$callback($ticket, $member, $actor);
			}
		}
	}

	public function toggleLabel(Ticket $ticket, Label $label): void
	{
		$this->assertLabel($ticket, $label);
		$ticket->hasLabel($label) ? $ticket->removeLabel($label) : $ticket->addLabel($label);
		$this->flush($ticket);
	}

	/** Nový štítek boardu (bez $label) nebo úprava; nový se rovnou přidá tiketu, jako v Trellu */
	public function saveLabel(Ticket $ticket, ?Label $label, ?string $name, LabelColor $color): Label
	{
		if ($label === null) {
			$label = $this->classes->create(Label::class);
			$ticket->getBoard()->addLabel($label);
			$this->em->persist($label);
			$ticket->addLabel($label);
		}
		$this->assertLabel($ticket, $label);
		$label->setName($name)->setColor($color);
		$this->flush($ticket);

		return $label;
	}

	/** Smazání štítku boardu - zmizí ze všech tiketů */
	public function deleteLabel(Label $label): void
	{
		$board = $label->getBoard();
		$board->getLabels()->removeElement($label);
		// Štítek v načtených tiketech by další flush zkusil uložit znovu (řádky smaže DB)
		$ticketClass = $this->classes->get(Ticket::class);
		$identityMap = $this->em->getUnitOfWork()->getIdentityMap();
		foreach ($identityMap[$this->em->getClassMetadata($ticketClass)->rootEntityName] ?? [] as $ticket) {
			if ($ticket instanceof Ticket && $ticket->hasLabel($label)) {
				$ticket->removeLabel($label);
			}
		}
		$this->em->remove($label);
		$this->em->flush();
		$this->changed($board);
	}

	public function addChecklist(Ticket $ticket, string $title, Member $actor): Checklist
	{
		$checklist = $this->classes->create(Checklist::class)
			->setTicket($ticket)
			->setTitle($title)
			->setPosition(count($ticket->getChecklists()));
		$ticket->getChecklists()->add($checklist);
		$this->em->persist($checklist);
		$this->activityLog->log($ticket, $actor, ActivityType::CHECKLIST_ADDED, ['checklist' => $title]);
		$this->flush($ticket);

		return $checklist;
	}

	public function renameChecklist(Checklist $checklist, string $title): void
	{
		$checklist->setTitle($title);
		$this->flush($checklist->getTicket());
	}

	public function deleteChecklist(Checklist $checklist): void
	{
		$ticket = $checklist->getTicket();
		$ticket->getChecklists()->removeElement($checklist);
		$this->em->remove($checklist);
		$this->em->flush();
		$this->orphans->detach();
		$this->changed($ticket->getBoard());
	}

	/** Nová položka, případně rovnou přiřazená kolegovi (@ v položce) */
	public function addChecklistItem(Checklist $checklist, string $text, Member $actor, ?Member $assignee = null, bool $task = false): ChecklistItem
	{
		$this->assertAssignee($checklist->getTicket(), $assignee);
		$item = $this->classes->create(ChecklistItem::class)
			->setChecklist($checklist)
			->setText($text)
			->setPosition(count($checklist->getItems()));
		$checklist->getItems()->add($item);
		$this->em->persist($item);
		$assigned = $this->setChecklistItemAssignee($item, $assignee, $actor);
		$this->flush($checklist->getTicket());
		$this->notifyChecklistItemAssignee($item, $actor, $assigned, $task);

		return $item;
	}

	public function toggleChecklistItem(ChecklistItem $item, Member $actor): void
	{
		$item->setDone(!$item->isDone());
		$ticket = $item->getChecklist()->getTicket();
		$this->activityLog->log(
			$ticket,
			$actor,
			$item->isDone() ? ActivityType::CHECKLIST_ITEM_COMPLETED : ActivityType::CHECKLIST_ITEM_REOPENED,
			['item' => $item->getText()],
		);
		$this->flush($ticket);
	}

	public function editChecklistItem(ChecklistItem $item, string $text, Member $actor, ?Member $assignee, bool $task = false): void
	{
		$this->assertAssignee($item->getChecklist()->getTicket(), $assignee, $item->getAssignee());
		$item->setText($text);
		$assigned = $this->setChecklistItemAssignee($item, $assignee, $actor);
		$this->flush($item->getChecklist()->getTicket());
		$this->notifyChecklistItemAssignee($item, $actor, $assigned, $task);
	}

	public function deleteChecklistItem(ChecklistItem $item): void
	{
		$checklist = $item->getChecklist();
		$checklist->getItems()->removeElement($item);
		$this->em->remove($item);
		$this->flush($checklist->getTicket());
	}

	/**
	 * Komentář s označením kolegů (@Jméno). Označený - člen boardu, jehož jméno v textu opravdu
	 * zůstalo - dostane událost onMention; $taskIds = komu z označených má projekt založit úkol.
	 *
	 * @param list<int> $mentionIds označení z našeptávače
	 * @param list<int> $taskIds
	 */
	public function addComment(Ticket $ticket, Member $author, string $text, array $mentionIds = [], array $taskIds = []): Comment
	{
		$comment = $this->classes->create(Comment::class)
			->setTicket($ticket)
			->setAuthor($author)
			->setText($text);
		$this->em->persist($comment);
		$mentioned = $this->resolveMentions($ticket, $text, $mentionIds);
		foreach ($mentioned as $member) {
			$comment->addMention($member);
		}
		$this->flush($ticket);

		foreach ($mentioned as $member) {
			$task = $this->config->tasks && in_array((int) $member->getId(), $taskIds, true);
			if ($task || !self::same($member, $author)) {
				foreach ($this->onMention as $callback) {
					$callback($comment, $member, $author, $task);
				}
			}
		}

		return $comment;
	}

	public function editComment(Comment $comment, string $text): void
	{
		$comment->setText($text)->setEditedAt(new \DateTimeImmutable());
		$this->flush($comment->getTicket());
	}

	public function deleteComment(Comment $comment): void
	{
		$ticket = $comment->getTicket();
		$this->em->remove($comment);
		$this->flush($ticket);
	}

	/** @throws AttachmentRejectedException soubor je moc velký nebo ho úložiště odmítlo */
	public function addAttachment(Ticket $ticket, FileUpload $upload, Member $actor): Attachment
	{
		$name = $upload->getUntrustedName() !== '' ? mb_substr($upload->getUntrustedName(), 0, 255) : $upload->getSanitizedName();
		if (!$upload->isOk()) {
			throw new AttachmentRejectedException('Soubor se nepodařilo nahrát. Zkuste to znovu.');
		}
		if ($upload->getSize() > $this->config->maxAttachmentSize) {
			throw new AttachmentRejectedException(sprintf(
				'Soubor %s je větší než %s MB. Zmenšete ho, nebo pošlete odkaz do komentáře.',
				$name,
				round($this->config->maxAttachmentSize / 1024 / 1024, 1),
			));
		}
		$contentType = $upload->getContentType() ?? 'application/octet-stream';
		$size = $upload->getSize();
		$key = $this->storage->store($upload);

		$attachment = $this->classes->create(Attachment::class)
			->setTicket($ticket)
			->setStorageKey($key)
			->setName($name)
			->setSize($size)
			->setContentType($contentType)
			->setAuthor($actor);
		$ticket->getAttachments()->add($attachment);
		$this->em->persist($attachment);
		$this->activityLog->log($ticket, $actor, ActivityType::ATTACHMENT_ADDED, ['attachment' => $name]);
		$this->flush($ticket);

		return $attachment;
	}

	public function getAttachmentPath(Attachment $attachment): ?string
	{
		return $this->storage->getPath($attachment->getStorageKey());
	}

	public function deleteAttachment(Attachment $attachment): void
	{
		$ticket = $attachment->getTicket();
		$key = $attachment->getStorageKey();
		$ticket->getAttachments()->removeElement($attachment);
		$this->em->remove($attachment);
		$this->flush($ticket);
		$this->storage->delete($key);
	}

	/**
	 * ZIP se všemi přílohami tiketu v dočasném souboru (smaže ho volající). Stejný soubor
	 * nahraný víckrát pod stejným názvem je v ZIPu jednou, různé soubory se stejným názvem
	 * dostanou pořadí („navrh (2).docx“). Chybějící soubor se přeskočí.
	 */
	public function createAttachmentsZip(Ticket $ticket): string
	{
		$path = (string) tempnam(sys_get_temp_dir(), 'kanbadt-zip');
		$zip = new \ZipArchive();
		if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
			throw new \RuntimeException('ZIP příloh nejde vytvořit.');
		}
		$added = [];
		$usedNames = [];
		foreach ($ticket->getAttachments() as $attachment) {
			$file = $this->getAttachmentPath($attachment);
			if ($file === null) {
				continue;
			}
			$key = $attachment->getName() . "\0" . md5_file($file);
			if (isset($added[$key])) {
				continue;
			}
			$added[$key] = true;
			$zip->addFile($file, self::uniqueZipName(str_replace(['/', '\\'], '_', $attachment->getName()), $usedNames));
		}
		$zip->close();

		return $path;
	}

	/** Smazání tiketu i se soubory příloh */
	public function delete(Ticket $ticket): void
	{
		$board = $ticket->getBoard();
		$keys = array_values(array_map(fn (Attachment $attachment): string => $attachment->getStorageKey(), $ticket->getAttachments()->toArray()));
		$ticket->getLane()->getTickets()->removeElement($ticket);
		$this->em->remove($ticket);
		$this->em->flush();
		$this->orphans->detach();
		foreach ($keys as $key) {
			$this->storage->delete($key);
		}
		$this->changed($board);
	}

	/**
	 * Komentáře a historie tiketu od nejnovějších (pravý sloupec detailu)
	 *
	 * @return list<Comment|Activity>
	 */
	public function getFeed(Ticket $ticket): array
	{
		/** @var list<Comment> $comments */
		$comments = $this->em->getRepository($this->classes->get(Comment::class))->findBy(['ticket' => $ticket]);
		/** @var list<Activity> $activities */
		$activities = $this->em->getRepository($this->classes->get(Activity::class))->findBy(['ticket' => $ticket]);
		$feed = [...$comments, ...$activities];
		usort($feed, fn (Comment|Activity $a, Comment|Activity $b): int
			=> [$b->getCreatedAt(), $b->getId()] <=> [$a->getCreatedAt(), $a->getId()]);

		return $feed;
	}

	/**
	 * Board s kartičkami pár dotazy místo několika na každý tiket: sloupce s tikety a k tiketům
	 * štítky, členové, kontrolní seznamy s položkami a přílohy (fetch join kolekce naplní).
	 * Pořadí musí odpovídat OrderBy kolekcí v traitech.
	 */
	public function preloadBoard(Board $board): void
	{
		$lane = $this->classes->get(Lane::class);
		$ticket = $this->classes->get(Ticket::class);
		$queries = [
			"SELECT l, t FROM $lane l LEFT JOIN l.tickets t WHERE l.board = :board ORDER BY l.position, l.id, t.position, t.id",
			"SELECT t, lb FROM $ticket t JOIN t.lane l LEFT JOIN t.labels lb WHERE l.board = :board ORDER BY lb.id",
			"SELECT t, m FROM $ticket t JOIN t.lane l LEFT JOIN t.members m WHERE l.board = :board",
			"SELECT t, c, i FROM $ticket t JOIN t.lane l LEFT JOIN t.checklists c LEFT JOIN c.items i WHERE l.board = :board ORDER BY c.position, c.id, i.position, i.id",
			"SELECT t, a FROM $ticket t JOIN t.lane l LEFT JOIN t.attachments a WHERE l.board = :board ORDER BY a.createdAt DESC, a.id DESC",
		];
		foreach ($queries as $dql) {
			$this->em->createQuery($dql)->setParameter('board', $board)->getResult();
		}
	}

	/** @return array<int, int> ID tiketu => počet komentářů (odznak na kartičce boardu) */
	public function countComments(Board $board): array
	{
		/** @var list<array{ticketId: int|string, comments: int|string}> $rows */
		$rows = $this->em->createQueryBuilder()
			->select('IDENTITY(c.ticket) AS ticketId, COUNT(c.id) AS comments')
			->from($this->classes->get(Comment::class), 'c')
			->innerJoin('c.ticket', 't')
			->innerJoin('t.lane', 'l')
			->where('l.board = :board')
			->setParameter('board', $board)
			->groupBy('c.ticket')
			->getQuery()
			->getArrayResult();

		$counts = [];
		foreach ($rows as $row) {
			$counts[(int) $row['ticketId']] = (int) $row['comments'];
		}

		return $counts;
	}

	public function findLabel(Ticket $ticket, int $id): ?Label
	{
		$label = $this->em->find($this->classes->get(Label::class), $id);

		return $label instanceof Label && $label->getBoard() === $ticket->getBoard() ? $label : null;
	}

	public function findChecklist(Ticket $ticket, int $id): ?Checklist
	{
		$checklist = $this->em->find($this->classes->get(Checklist::class), $id);

		return $checklist instanceof Checklist && $checklist->getTicket() === $ticket ? $checklist : null;
	}

	public function findChecklistItem(Ticket $ticket, int $id): ?ChecklistItem
	{
		$item = $this->em->find($this->classes->get(ChecklistItem::class), $id);

		return $item instanceof ChecklistItem && $item->getChecklist()->getTicket() === $ticket ? $item : null;
	}

	/** Komentář tiketu; kdo ho smí upravit (autor), hlídá volající */
	public function findComment(Ticket $ticket, int $id): ?Comment
	{
		$comment = $this->em->find($this->classes->get(Comment::class), $id);

		return $comment instanceof Comment && $comment->getTicket() === $ticket ? $comment : null;
	}

	public function findAttachment(Ticket $ticket, int $id): ?Attachment
	{
		$attachment = $this->em->find($this->classes->get(Attachment::class), $id);

		return $attachment instanceof Attachment && $attachment->getTicket() === $ticket ? $attachment : null;
	}

	public function findAttachmentInBoard(Board $board, int $id): ?Attachment
	{
		$attachment = $this->em->find($this->classes->get(Attachment::class), $id);

		return $attachment instanceof Attachment && $attachment->getTicket()->getBoard() === $board ? $attachment : null;
	}

	/** Člen boardu podle ID */
	public function findMember(Board $board, int $id): ?Member
	{
		foreach ($board->getMembers() as $member) {
			if ($member->getId() === $id) {
				return $member;
			}
		}

		return null;
	}

	/** @param array<string, true> $usedNames */
	private static function uniqueZipName(string $name, array &$usedNames): string
	{
		$base = pathinfo($name, \PATHINFO_FILENAME);
		$extension = pathinfo($name, \PATHINFO_EXTENSION);
		$candidate = $name;
		for ($i = 2; isset($usedNames[mb_strtolower($candidate)]); $i++) {
			$candidate = $base . ' (' . $i . ')' . ($extension !== '' ? '.' . $extension : '');
		}
		$usedNames[mb_strtolower($candidate)] = true;

		return $candidate;
	}

	/**
	 * Označení, která v textu opravdu zůstala (autor mohl jméno po výběru smazat), a jen členové
	 * boardu - označit jde jen toho, kdo tiket uvidí
	 *
	 * @param list<int> $mentionIds
	 * @return list<Member>
	 */
	private function resolveMentions(Ticket $ticket, string $text, array $mentionIds): array
	{
		$mentioned = [];
		foreach ($ticket->getBoard()->getMembers() as $member) {
			if (in_array((int) $member->getId(), $mentionIds, true) && str_contains($text, '@' . $member->getMemberName())) {
				$mentioned[] = $member;
			}
		}

		return $mentioned;
	}

	/**
	 * Přiřazení položky - jen člen boardu (přiřazený, kterého mezitím z boardu odebrali, u položky
	 * zůstane). Změnu zapíše do historie.
	 *
	 * @return bool položka dostala nového přiřazeného
	 */
	private function setChecklistItemAssignee(ChecklistItem $item, ?Member $assignee, Member $actor): bool
	{
		$previous = $item->getAssignee();
		if ($previous?->getId() === $assignee?->getId()) {
			return false;
		}
		$ticket = $item->getChecklist()->getTicket();
		$item->setAssignee($assignee);
		$this->activityLog->log(
			$ticket,
			$actor,
			$assignee !== null ? ActivityType::CHECKLIST_ITEM_ASSIGNED : ActivityType::CHECKLIST_ITEM_UNASSIGNED,
			['item' => $item->getText(), 'member' => ($assignee ?? $previous)?->getMemberName()],
		);

		return $assignee !== null;
	}

	/** Úkol jde založit i tomu, komu už položka patří; nové přiřazení sobě samému událost nemá */
	private function notifyChecklistItemAssignee(ChecklistItem $item, Member $actor, bool $assigned, bool $task): void
	{
		$assignee = $item->getAssignee();
		$task = $task && $this->config->tasks;
		if ($assignee === null || !($task || ($assigned && !self::same($assignee, $actor)))) {
			return;
		}
		foreach ($this->onChecklistItemAssigned as $callback) {
			$callback($item, $assignee, $actor, $task);
		}
	}

	/** Přiřadit jde jen člena boardu; dosavadní přiřazený, kterého mezitím z boardu odebrali, zůstat smí */
	private function assertAssignee(Ticket $ticket, ?Member $assignee, ?Member $current = null): void
	{
		if ($assignee !== null && !($current !== null && self::same($assignee, $current)) && !$ticket->getBoard()->isMember($assignee)) {
			throw new \InvalidArgumentException('Položku jde přiřadit jen členovi boardu.');
		}
	}

	private function assertLabel(Ticket $ticket, Label $label): void
	{
		if ($label->getBoard() !== $ticket->getBoard()) {
			throw new \InvalidArgumentException('Štítek patří jinému boardu.');
		}
	}

	private static function same(Member $a, Member $b): bool
	{
		return $a === $b || ($a->getId() !== null && $a->getId() === $b->getId());
	}

	private function flush(Ticket $ticket): void
	{
		$this->em->flush();
		$this->changed($ticket->getBoard());
	}

	private function changed(Board $board): void
	{
		foreach ($this->onChange as $callback) {
			$callback($board);
		}
	}
}
