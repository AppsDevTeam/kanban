<?php

declare(strict_types=1);

use ADT\Kanbadt\Model\Timeline\TimelineBuilder;
use ADT\Kanbadt\Model\Timeline\TimelineMarker;
use ADT\Kanbadt\Model\Timeline\TimelineMarkerProvider;
use ADT\Kanbadt\Tests\Fixtures\Scenario;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

final class FixedMarkers implements TimelineMarkerProvider
{
	public static array $markers = [];

	public function getMarkers(array $boards): array
	{
		return self::$markers;
	}
}

$today = new DateTimeImmutable('2026-12-22'); // úterý

test('pruhy, oříznutí, tikety bez termínu a souhrn skupiny', function () use ($today) {
	$s = new Scenario();
	[$todo, $doing] = array_values($s->board->getLanes()->toArray());
	$a = $s->boards->addTicket($todo, 'A', $s->jana);
	$s->tickets->setDates($a, new DateTimeImmutable('2026-12-21'), new DateTimeImmutable('2026-12-23'), $s->jana);
	$b = $s->boards->addTicket($todo, 'B jen termín', $s->jana);
	$s->tickets->setDates($b, null, new DateTimeImmutable('2026-12-20'), $s->jana);
	$s->boards->addTicket($todo, 'Bez termínu', $s->jana);
	$far = $s->boards->addTicket($doing, 'Překlep', $s->jana);
	$s->tickets->setDates($far, new DateTimeImmutable('2026-12-24'), new DateTimeImmutable('2062-01-01'), $s->jana);

	$timeline = $s->container->getByType(TimelineBuilder::class)->forBoard($s->board, $today);
	// Nejdřívější 20. 12. - 7 dní = 13. 12. (neděle) -> pondělí 7. 12.
	Assert::same('2026-12-07', $timeline->start->format('Y-m-d'));
	Assert::same(15, $timeline->today);
	Assert::true($timeline->hasBars());

	[$todoGroup, $doingGroup] = $timeline->groups;
	Assert::same('K řešení', $todoGroup->title);
	Assert::same(1, $todoGroup->unscheduled);
	Assert::same(['B jen termín', 'A'], array_map(fn ($bar) => $bar->ticket->getTitle(), $todoGroup->bars));
	[$barB, $barA] = $todoGroup->bars;
	Assert::same([13, 1, true], [$barB->start, $barB->span, $barB->overdue]);
	Assert::same([14, 3, false], [$barA->start, $barA->span, $barA->overdue]);
	Assert::same(13, $todoGroup->getSummaryStart());
	Assert::same(4, $todoGroup->getSummarySpan());

	$farBar = $doingGroup->bars[0];
	Assert::true($farBar->clippedEnd);
	Assert::false($farBar->clippedStart);
	Assert::same($timeline->days, $farBar->start + $farBar->span);
	Assert::same(0, $timeline->days % 7);

	$days = $timeline->getDays();
	Assert::same(['po', false], [$days[0]['weekday'], $days[0]['weekend']]);
	Assert::true($days[5]['weekend']);
	Assert::same('prosinec 2026', $timeline->getMonths()[0]['label']);
	Assert::same(25, $timeline->getMonths()[0]['span']);
	Assert::same('2026-12-14', $timeline->getWeeks()[1]->format('Y-m-d'));
});

test('minimální délka osy a přehled po boardech se značkami', function () use ($today) {
	$s = new Scenario(['services' => ['markers' => FixedMarkers::class]]);
	FixedMarkers::$markers = [
		new TimelineMarker(new DateTimeImmutable('2026-12-30 10:00'), 'Schůzka', '/schuzka', 'Schůzka 30. 12.', $s->board),
	];
	$other = $s->createBoard('Druhý', [$s->jana]);
	$ticket = $s->boards->addTicket($other->getLanes()->first(), 'T', $s->jana);
	$s->tickets->setDates($ticket, new DateTimeImmutable('2026-12-22'), null, $s->jana);

	$timeline = $s->container->getByType(TimelineBuilder::class)->forBoards([$s->board, $other], $today);
	Assert::same(84, $timeline->days);
	Assert::same(['Web', 'Druhý'], array_map(fn ($group) => $group->title, $timeline->groups));
	Assert::same($other, $timeline->groups[1]->board);
	Assert::same('board-' . $other->getId(), $timeline->groups[1]->key);
	Assert::same(0, $timeline->groups[1]->progress);
	Assert::null($timeline->groups[0]->progress);
	$markers = array_map(fn ($position) => [$position->marker->title, $position->day], $timeline->markers);
	Assert::same([['Schůzka', $timeline->today + 8]], $markers);

	// Překlep v roce osu natáhne nejvýš o rok zpět, značka mimo osu se nekreslí
	FixedMarkers::$markers[] = new TimelineMarker(new DateTimeImmutable('2020-01-01'), 'Dávno', null, '');
	$timeline = $s->container->getByType(TimelineBuilder::class)->forBoards([$s->board], $today);
	Assert::true($timeline->today >= 366 && $timeline->today < 366 + 14);
	Assert::same(['Schůzka'], array_map(fn ($position) => $position->marker->title, $timeline->markers));
});
