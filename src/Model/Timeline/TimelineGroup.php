<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Timeline;

use ADT\Kanbadt\Model\Entities\Board;

/** Skupina řádků časové osy - sloupec boardu, na přehledu celý board */
final readonly class TimelineGroup
{
	/** @param list<TimelineBar> $bars */
	public function __construct(
		public string $key,
		public string $title,
		/** Board skupiny na přehledu (odkaz na něj), u sloupce null */
		public ?Board $board,
		public array $bars,
		/** Tikety bez začátku i termínu - na ose nejsou */
		public int $unscheduled,
		/** Postup všech tiketů skupiny v procentech, null bez tiketů */
		public ?int $progress,
	) {
	}

	/** Souhrnný pruh skupiny od nejdřívějšího začátku po nejpozdější konec, null bez pruhů */
	public function getSummaryStart(): ?int
	{
		return $this->bars !== [] ? min(array_map(static fn (TimelineBar $bar): int => $bar->start, $this->bars)) : null;
	}

	public function getSummarySpan(): int
	{
		if ($this->bars === []) {
			return 0;
		}
		$end = max(array_map(static fn (TimelineBar $bar): int => $bar->start + $bar->span, $this->bars));

		return $end - (int) $this->getSummaryStart();
	}
}
