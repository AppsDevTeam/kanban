<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Timeline;

use ADT\Kanbadt\Model\Entities\Ticket;

/** Pruh tiketu na časové ose - pozice ve dnech od začátku osy */
final readonly class TimelineBar
{
	public function __construct(
		public Ticket $ticket,
		public int $start,
		public int $span,
		/** Tiket začíná před začátkem osy - pruh nemá levý okraj */
		public bool $clippedStart,
		public bool $clippedEnd,
		public bool $overdue,
	) {
	}
}
