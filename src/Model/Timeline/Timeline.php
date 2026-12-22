<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Timeline;

/** Časová osa (Ganttův diagram) tiketů - období po celých týdnech od pondělí a skupiny řádků */
final readonly class Timeline
{
	private const array WEEKDAYS = [1 => 'po', 'út', 'st', 'čt', 'pá', 'so', 'ne'];

	private const array MONTHS = [1 => 'leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];

	/**
	 * @param list<TimelineGroup> $groups
	 * @param list<TimelineMarkerPosition> $markers značky projektu - řádek nad skupinami
	 */
	public function __construct(
		/** Pondělí, kterým osa začíná (půlnoc UTC) */
		public \DateTimeImmutable $start,
		public int $days,
		/** Den dneška od začátku osy */
		public int $today,
		public array $groups,
		public array $markers = [],
	) {
	}

	public function hasBars(): bool
	{
		foreach ($this->groups as $group) {
			if ($group->bars !== []) {
				return true;
			}
		}

		return false;
	}

	/** @return list<array{label: string, span: int}> měsíce osy, první a poslední jen jejich část */
	public function getMonths(): array
	{
		$months = [];
		$day = $this->start;
		$left = $this->days;
		while ($left > 0) {
			$span = min($left, (int) $day->format('t') - (int) $day->format('j') + 1);
			$months[] = ['label' => self::MONTHS[(int) $day->format('n')] . ' ' . $day->format('Y'), 'span' => $span];
			$day = $day->modify("+$span days");
			$left -= $span;
		}

		return $months;
	}

	/** @return list<\DateTimeImmutable> pondělí týdnů osy */
	public function getWeeks(): array
	{
		return array_map(fn (int $week): \DateTimeImmutable => $this->start->modify('+' . ($week * 7) . ' days'), range(0, intdiv($this->days, 7) - 1));
	}

	/** @return list<array{date: \DateTimeImmutable, weekday: string, weekend: bool}> */
	public function getDays(): array
	{
		$days = [];
		for ($i = 0; $i < $this->days; $i++) {
			$date = $this->start->modify("+$i days");
			$weekday = (int) $date->format('N');
			$days[] = ['date' => $date, 'weekday' => self::WEEKDAYS[$weekday], 'weekend' => $weekday >= 6];
		}

		return $days;
	}
}
