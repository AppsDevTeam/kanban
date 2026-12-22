<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model;

use ADT\Kanbadt\Model\Entities\Board;
use ADT\Kanbadt\Model\Entities\Ticket;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Postup boardu v procentech: průměr přes tikety, hotový tiket se počítá celý, rozpracovaný
 * podle odškrtnutých položek kontrolních seznamů. Tiket bez seznamu přispěje až dokončením -
 * postup tak nestojí jen na tom, kdo si tiket rozepsal do seznamu.
 */
final class Progress
{
	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly EntityClasses $classes,
	) {
	}

	public static function completion(bool $completed, int $itemsDone, int $itemsTotal): float
	{
		return $completed ? 1.0 : ($itemsTotal > 0 ? $itemsDone / $itemsTotal : 0.0);
	}

	/**
	 * @param iterable<float> $completions
	 * @return int|null procenta dolů, 100 jen když je hotové vše; null bez tiketů
	 */
	public static function percent(iterable $completions): ?int
	{
		$sum = 0.0;
		$count = 0;
		foreach ($completions as $completion) {
			$sum += $completion;
			$count++;
		}

		return $count > 0 ? (int) floor($sum / $count * 100 + 1e-9) : null;
	}

	/** @param iterable<Ticket> $tickets s načtenými kontrolními seznamy */
	public static function ofTickets(iterable $tickets): ?int
	{
		$completions = [];
		foreach ($tickets as $ticket) {
			$completions[] = $ticket->getCompletion();
		}

		return self::percent($completions);
	}

	/**
	 * Postup, počet tiketů a tiketů po termínu boardů seznamu - jedním dotazem bez načítání entit
	 *
	 * @param list<Board> $boards
	 * @return array<int, array{percent: ?int, tickets: int, overdue: int}> ID boardu => souhrn
	 */
	public function forBoards(array $boards, \DateTimeImmutable $today): array
	{
		$summary = [];
		foreach ($boards as $board) {
			$summary[(int) $board->getId()] = ['percent' => null, 'tickets' => 0, 'overdue' => 0];
		}
		if ($boards === []) {
			return $summary;
		}

		/** @var list<array{boardId: int|string, completedAt: ?\DateTimeImmutable, dueDate: ?\DateTimeImmutable, items: int|string, itemsDone: int|string|null}> $rows */
		$rows = $this->em->createQueryBuilder()
			->select('IDENTITY(l.board) AS boardId, t.completedAt AS completedAt, t.dueDate AS dueDate')
			->addSelect('COUNT(i.id) AS items, SUM(CASE WHEN i.done = true THEN 1 ELSE 0 END) AS itemsDone')
			->from($this->classes->get(Ticket::class), 't')
			->innerJoin('t.lane', 'l')
			->leftJoin('t.checklists', 'c')
			->leftJoin('c.items', 'i')
			->where('l.board IN (:boards)')
			->setParameter('boards', $boards)
			->groupBy('t.id')
			->addGroupBy('l.board')
			->addGroupBy('t.completedAt')
			->addGroupBy('t.dueDate')
			->getQuery()
			->getArrayResult();

		$today = $today->setTime(0, 0);
		$completions = [];
		foreach ($rows as $row) {
			$boardId = (int) $row['boardId'];
			if (!isset($summary[$boardId])) {
				continue;
			}
			$completed = $row['completedAt'] !== null;
			$completions[$boardId][] = self::completion($completed, (int) $row['itemsDone'], (int) $row['items']);
			$summary[$boardId]['tickets']++;
			if (!$completed && $row['dueDate'] !== null && $row['dueDate'] < $today) {
				$summary[$boardId]['overdue']++;
			}
		}
		foreach (array_keys($summary) as $boardId) {
			$summary[$boardId]['percent'] = self::percent($completions[$boardId] ?? []);
		}

		return $summary;
	}
}
