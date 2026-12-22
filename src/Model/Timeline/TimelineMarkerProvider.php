<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Timeline;

use ADT\Kanbadt\Model\Entities\Board;

/** Značky časové osy od projektu (schůzky, milníky); bez služby tohoto typu osa značky nemá */
interface TimelineMarkerProvider
{
	/**
	 * @param list<Board> $boards
	 * @return list<TimelineMarker>
	 */
	public function getMarkers(array $boards): array;
}
