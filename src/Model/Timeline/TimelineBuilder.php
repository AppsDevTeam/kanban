<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Timeline;

use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Ticket;
use ADT\Kanbadt\Model\EntityClasses;
use ADT\Kanbadt\Model\Progress;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Časová osa (Ganttův diagram) tiketů: v boardu po sloupcích, na přehledu po boardech.
 * Pruh vede od začátku do termínu tiketu, tiket jen s jedním z nich je jednodenní, tiket
 * bez obou na ose není (skupina ho jen spočítá). Značky projektu (TimelineMarkerProvider)
 * jsou v řádku nad skupinami.
 */
final class TimelineBuilder
{
	/** Rezerva před nejdřívějším a za nejpozdějším datem - pruh jde přetáhnout i kousek dál */
	private const int LEAD_DAYS = 7;
	private const int TAIL_DAYS = 21;
	private const int MIN_WEEKS = 12;

	/** Překlep v roce (2062) by vyrobil osu na desítky let - dál od dneška se pruh ořízne */
	private const int MAX_PAST_DAYS = 366;
	private const int MAX_FUTURE_DAYS = 731;

	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly EntityClasses $classes,
		private readonly Progress $progress,
		private readonly ?TimelineMarkerProvider $markerProvider = null,
	) {
	}

	/** Tikety boardu po sloupcích - sloupce a tikety má přednačtené board (TicketService::preloadBoard) */
	public function forBoard(Board $board, \DateTimeImmutable $today): Timeline
	{
		$groups = [];
		foreach ($board->getLanes() as $lane) {
			$groups[] = [
				'key' => 'lane-' . $lane->getId(),
				'title' => $lane->getName(),
				'board' => null,
				'tickets' => array_values($lane->getTickets()->toArray()),
				'progress' => Progress::ofTickets($lane->getTickets()),
			];
		}

		return $this->build($groups, $today, $this->markers([$board]));
	}

	/** @param list<Board> $boards */
	public function forBoards(array $boards, \DateTimeImmutable $today): Timeline
	{
		$byBoard = [];
		if ($boards !== []) {
			$ticketClass = $this->classes->get(Ticket::class);
			/** @var list<Ticket> $tickets */
			$tickets = $this->em->createQuery("SELECT t, l FROM $ticketClass t JOIN t.lane l WHERE l.board IN (:boards)")
				->setParameter('boards', $boards)
				->getResult();
			if ($tickets !== []) {
				// Štítky a členové zvlášť - ve společném dotazu by se řádky násobily
				$this->em->createQuery("SELECT t, lb FROM $ticketClass t LEFT JOIN t.labels lb WHERE t IN (:tickets) ORDER BY lb.id")
					->setParameter('tickets', $tickets)
					->getResult();
				$this->em->createQuery("SELECT t, m FROM $ticketClass t LEFT JOIN t.members m WHERE t IN (:tickets)")
					->setParameter('tickets', $tickets)
					->getResult();
			}
			foreach ($tickets as $ticket) {
				$byBoard[(int) $ticket->getBoard()->getId()][] = $ticket;
			}
		}

		// Postup z agregace - kontrolní seznamy všech tiketů by se jinak načítaly po jednom
		$summary = $this->progress->forBoards($boards, $today);
		$groups = [];
		foreach ($boards as $board) {
			$groups[] = [
				'key' => 'board-' . $board->getId(),
				'title' => $board->getName(),
				'board' => $board,
				'tickets' => $byBoard[(int) $board->getId()] ?? [],
				'progress' => $summary[(int) $board->getId()]['percent'],
			];
		}

		return $this->build($groups, $today, $this->markers($boards));
	}

	/**
	 * @param list<Board> $boards
	 * @return list<TimelineMarker>
	 */
	private function markers(array $boards): array
	{
		// Neuložený board (zatím bez ID) značky mít nemůže
		$boards = array_values(array_filter($boards, fn (Board $board): bool => $board->getId() !== null));
		if ($boards === [] || $this->markerProvider === null) {
			return [];
		}

		return $this->markerProvider->getMarkers($boards);
	}

	/**
	 * @param list<array{key: string, title: string, board: ?Board, tickets: list<Ticket>, progress: ?int}> $groups
	 * @param list<TimelineMarker> $markers
	 */
	private function build(array $groups, \DateTimeImmutable $today, array $markers): Timeline
	{
		$today = self::day($today);
		$min = $today->modify('-' . self::MAX_PAST_DAYS . ' days');
		$max = $today->modify('+' . self::MAX_FUTURE_DAYS . ' days');
		$first = $today;
		$last = $today;
		foreach ($groups as $group) {
			foreach ($group['tickets'] as $ticket) {
				$dates = self::dates($ticket);
				if ($dates !== null) {
					$first = min($first, max($dates[0], $min));
					$last = max($last, min($dates[1], $max));
				}
			}
		}
		foreach ($markers as $marker) {
			$day = self::day($marker->date);
			$first = min($first, max($day, $min));
			$last = max($last, min($day, $max));
		}
		$start = self::monday($first->modify('-' . self::LEAD_DAYS . ' days'));
		$end = self::monday($last->modify('+' . self::TAIL_DAYS . ' days'))->modify('+6 days');
		$days = max(self::MIN_WEEKS * 7, self::daysBetween($start, $end) + 1);

		$timelineGroups = [];
		foreach ($groups as $group) {
			$bars = [];
			$unscheduled = 0;
			foreach ($group['tickets'] as $ticket) {
				$dates = self::dates($ticket);
				if ($dates === null) {
					$unscheduled++;
					continue;
				}
				$from = self::daysBetween($start, $dates[0]);
				$to = self::daysBetween($start, $dates[1]);
				$clippedFrom = max(0, min($from, $days - 1));
				$clippedTo = max($clippedFrom, min($to, $days - 1));
				$bars[] = new TimelineBar($ticket, $clippedFrom, $clippedTo - $clippedFrom + 1, $from < 0, $to > $days - 1, $ticket->isOverdue($today));
			}
			usort($bars, static fn (TimelineBar $a, TimelineBar $b): int => [$a->start, $a->span, $a->ticket->getId()] <=> [$b->start, $b->span, $b->ticket->getId()]);
			$timelineGroups[] = new TimelineGroup($group['key'], $group['title'], $group['board'], $bars, $unscheduled, $group['progress']);
		}

		$positions = [];
		foreach ($markers as $marker) {
			$day = self::daysBetween($start, self::day($marker->date));
			if ($day >= 0 && $day < $days) {
				$positions[] = new TimelineMarkerPosition($marker, $day);
			}
		}

		return new Timeline($start, $days, self::daysBetween($start, $today), $timelineGroups, $positions);
	}

	/** @return array{\DateTimeImmutable, \DateTimeImmutable}|null první a poslední den pruhu */
	private static function dates(Ticket $ticket): ?array
	{
		$from = $ticket->getStartDate() ?? $ticket->getDueDate();
		$to = $ticket->getDueDate() ?? $ticket->getStartDate();
		if ($from === null || $to === null) {
			return null;
		}
		$from = self::day($from);
		$to = self::day($to);

		// Začátek po termínu (starší data) - pruh mezi nimi
		return [min($from, $to), max($from, $to)];
	}

	/** Půlnoc v UTC - rozdíl ve dnech nezkreslí přechod na letní čas */
	private static function day(\DateTimeImmutable $date): \DateTimeImmutable
	{
		return new \DateTimeImmutable($date->format('Y-m-d'), new \DateTimeZone('UTC'));
	}

	private static function monday(\DateTimeImmutable $date): \DateTimeImmutable
	{
		return $date->modify('-' . ((int) $date->format('N') - 1) . ' days');
	}

	private static function daysBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
	{
		return (int) $from->diff($to)->format('%r%a');
	}
}
