<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Timeline;

/** Značka umístěná na osu */
final readonly class TimelineMarkerPosition
{
	public function __construct(
		public TimelineMarker $marker,
		/** Den od začátku osy */
		public int $day,
	) {
	}
}
