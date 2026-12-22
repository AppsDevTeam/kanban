<?php

declare(strict_types=1);

use ADT\Kanbadt\Model\Progress;
use ADT\Kanbadt\Tests\Fixtures\Scenario;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('procenta dolů, 100 jen když je hotové vše, null bez tiketů', function () {
	Assert::null(Progress::percent([]));
	Assert::same(0, Progress::percent([0.0]));
	Assert::same(33, Progress::percent([1.0, 0.0, 0.0]));
	Assert::same(99, Progress::percent([1.0, 1.0, 0.999]));
	Assert::same(100, Progress::percent([1.0, 1.0]));
	Assert::same(1.0, Progress::completion(true, 0, 3));
	Assert::same(0.5, Progress::completion(false, 1, 2));
	Assert::same(0.0, Progress::completion(false, 0, 0));
});

test('souhrn boardů jedním dotazem', function () {
	$s = new Scenario();
	$empty = $s->createBoard('Prázdný', [$s->jana]);
	$lane = $s->board->getLanes()->first();
	$done = $s->boards->addTicket($lane, 'Hotový', $s->jana);
	$s->tickets->toggleCompleted($done, $s->jana);
	$half = $s->boards->addTicket($lane, 'Napůl', $s->jana);
	$checklist = $s->tickets->addChecklist($half, 'S', $s->jana);
	$item = $s->tickets->addChecklistItem($checklist, 'a', $s->jana);
	$s->tickets->addChecklistItem($checklist, 'b', $s->jana);
	$s->tickets->toggleChecklistItem($item, $s->jana);
	$late = $s->boards->addTicket($lane, 'Pozdě', $s->jana);
	$s->tickets->setDates($late, null, new DateTimeImmutable('2026-12-01'), $s->jana);

	$summary = $s->container->getByType(Progress::class)->forBoards([$s->board, $empty], new DateTimeImmutable('2026-12-22'));
	Assert::same(['percent' => 50, 'tickets' => 3, 'overdue' => 1], $summary[$s->board->getId()]);
	Assert::same(['percent' => null, 'tickets' => 0, 'overdue' => 0], $summary[$empty->getId()]);
	Assert::same(50, Progress::ofTickets($lane->getTickets()));
});
