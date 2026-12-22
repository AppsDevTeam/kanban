<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Timeline;

use ADT\Kanbadt\Model\Entities\Board;

/** Značka na časové ose dodaná projektem (třeba naplánovaná schůzka) - řádek nad skupinami */
final readonly class TimelineMarker
{
	public function __construct(
		public \DateTimeImmutable $date,
		public string $title,
		public ?string $url,
		/** Text tooltipu (čistý text, šablona ho escapuje) */
		public string $tooltip,
		/** Board značky - na přehledu více boardů se ukáže jeho název */
		public ?Board $board = null,
	) {
	}
}
