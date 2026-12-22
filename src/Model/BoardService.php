<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model;

use ADT\Kanbadt\KanbadtConfig;
use ADT\Kanbadt\Model\Attachments\AttachmentStorage;
use ADT\Kanbadt\Model\Entities\Attachment;
use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Enums\ActivityType;
use ADT\Kanbadt\Model\Entities\Enums\LabelColor;
use ADT\Kanbadt\Model\Entities\Label;
use ADT\Kanbadt\Model\Entities\Lane;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\Model\Entities\Ticket;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Board: sloupce a tikety v nich a jejich pořadí. Přetažení na boardu posílá cílové místo
 * jako index v seznamu (`position` = kolikátý má být), služba pak sloupec přečísluje od nuly -
 * mezery a shody v `position` po smazání se tím samy srovnají.
 */
final class BoardService
{
	/** @var array<callable(Board): void> po každé změně boardu */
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

	/** Nový board dostane výchozí sloupce a štítky (barvy bez názvu); uloží board i je */
	public function setUpNewBoard(Board $board): void
	{
		$this->em->persist($board);
		foreach ($this->config->defaultLanes as $name) {
			$this->createLane($board, $name);
		}
		foreach (LabelColor::DEFAULTS as $color) {
			$label = $this->classes->create(Label::class)->setColor($color);
			$board->addLabel($label);
			$this->em->persist($label);
		}
		$this->flush($board);
	}

	/** Nový sloupec na konec boardu */
	public function addLane(Board $board, string $name): Lane
	{
		$lane = $this->createLane($board, $name);
		$this->flush($board);

		return $lane;
	}

	public function renameLane(Lane $lane, string $name): void
	{
		$lane->setName($name);
		$this->flush($lane->getBoard());
	}

	public function moveLane(Lane $lane, int $position): void
	{
		$lanes = $this->without($this->sorted($lane->getBoard()->getLanes()->toArray()), $lane);
		array_splice($lanes, $this->clamp($position, count($lanes)), 0, [$lane]);
		$this->renumber($lanes);
		$this->flush($lane->getBoard());
	}

	/** Nový tiket na konec sloupce (jako v Trellu) */
	public function addTicket(Lane $lane, string $title, Member $actor): Ticket
	{
		$ticket = $this->classes->create(Ticket::class)
			->setLane($lane)
			->setTitle($title)
			->setPosition(count($lane->getTickets()));
		$lane->getTickets()->add($ticket);
		$this->em->persist($ticket);
		$this->activityLog->log($ticket, $actor, ActivityType::CREATED, ['lane' => $lane->getName()]);
		$this->flush($lane->getBoard());

		return $ticket;
	}

	public function moveTicket(Ticket $ticket, Lane $lane, int $position, Member $actor): void
	{
		if ($lane->getBoard() !== $ticket->getBoard()) {
			throw new \InvalidArgumentException('Tiket nejde přesunout do jiného boardu.');
		}
		$source = $ticket->getLane();
		if ($source !== $lane) {
			$source->getTickets()->removeElement($ticket);
			$this->renumber($this->without($this->sorted($source->getTickets()->toArray()), $ticket));
			$ticket->setLane($lane);
			$lane->getTickets()->add($ticket);
			$this->activityLog->log($ticket, $actor, ActivityType::MOVED, ['from' => $source->getName(), 'to' => $lane->getName()]);
		}

		$tickets = $this->without($this->sorted($lane->getTickets()->toArray()), $ticket);
		array_splice($tickets, $this->clamp($position, count($tickets)), 0, [$ticket]);
		$this->renumber($tickets);
		$this->flush($lane->getBoard());
	}

	/**
	 * Smazání sloupce s tikety. Tikety a vše kolem nich smaže DB (ON DELETE CASCADE), soubory
	 * příloh v úložišti ale ne - ty se smažou po flushi.
	 */
	public function deleteLane(Lane $lane): void
	{
		$board = $lane->getBoard();
		$keys = $this->attachmentKeys('t.lane = :scope', $lane);
		$board->getLanes()->removeElement($lane);
		$this->em->remove($lane);
		$this->em->flush();
		$this->orphans->detach();
		$this->deleteFiles($keys);
		$this->renumber($this->sorted($board->getLanes()->toArray()));
		$this->flush($board);
	}

	/** Smazání boardu se sloupci a tikety, soubory příloh viz deleteLane() */
	public function deleteBoard(Board $board): void
	{
		$keys = $this->attachmentKeys('l.board = :scope', $board);
		$this->em->remove($board);
		$this->em->flush();
		$this->orphans->detach();
		$this->deleteFiles($keys);
	}

	public function findLane(Board $board, int $id): ?Lane
	{
		$lane = $this->em->find($this->classes->get(Lane::class), $id);

		return $lane instanceof Lane && $lane->getBoard() === $board ? $lane : null;
	}

	public function findTicket(Board $board, int $id): ?Ticket
	{
		return $this->findTicketInBoards([$board], $id);
	}

	/** @param list<Board> $boards */
	public function findTicketInBoards(array $boards, int $id): ?Ticket
	{
		$ticket = $this->em->find($this->classes->get(Ticket::class), $id);

		return $ticket instanceof Ticket && in_array($ticket->getBoard(), $boards, true) ? $ticket : null;
	}

	private function createLane(Board $board, string $name): Lane
	{
		$lane = $this->classes->create(Lane::class)
			->setName($name)
			->setPosition(count($board->getLanes()));
		$board->addLane($lane);
		$this->em->persist($lane);

		return $lane;
	}

	/** @return list<string> */
	private function attachmentKeys(string $condition, Board|Lane $scope): array
	{
		/** @var list<string> */
		return array_column($this->em->createQueryBuilder()
			->select('a.storageKey')
			->from($this->classes->get(Attachment::class), 'a')
			->innerJoin('a.ticket', 't')
			->innerJoin('t.lane', 'l')
			->where($condition)
			->setParameter('scope', $scope)
			->getQuery()
			->getArrayResult(), 'storageKey');
	}

	/** @param list<string> $keys */
	private function deleteFiles(array $keys): void
	{
		foreach ($keys as $key) {
			$this->storage->delete($key);
		}
	}

	private function flush(Board $board): void
	{
		$this->em->flush();
		foreach ($this->onChange as $callback) {
			$callback($board);
		}
	}

	/**
	 * Pořadí podle position, při shodě podle ID - stejně jako OrderBy kolekcí, ale i pro kolekci,
	 * které se v tomto požadavku už změnilo pořadí
	 *
	 * @template T of Lane|Ticket
	 * @param array<T> $items
	 * @return list<T>
	 */
	private function sorted(array $items): array
	{
		usort($items, fn (Lane|Ticket $a, Lane|Ticket $b): int => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);

		return $items;
	}

	/**
	 * @template T of Lane|Ticket
	 * @param list<T> $items
	 * @param T $item
	 * @return list<T>
	 */
	private function without(array $items, Lane|Ticket $item): array
	{
		return array_values(array_filter($items, fn (Lane|Ticket $other): bool => $other !== $item));
	}

	/** @param list<Lane|Ticket> $items */
	private function renumber(array $items): void
	{
		foreach ($items as $index => $item) {
			$item->setPosition($index);
		}
	}

	private function clamp(int $position, int $count): int
	{
		return max(0, min($position, $count));
	}
}
