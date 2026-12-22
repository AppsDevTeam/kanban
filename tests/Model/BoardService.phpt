<?php

declare(strict_types=1);

use ADT\Kanbadt\Model\Entities\Enums\ActivityType;
use ADT\Kanbadt\Model\Entities\Enums\LabelColor;
use ADT\Kanbadt\Model\Entities\Lane;
use ADT\Kanbadt\Model\Entities\Ticket;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestActivity;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestTicket;
use ADT\Kanbadt\Tests\Fixtures\Scenario;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

/** @param iterable<Lane|Ticket> $items */
function names(iterable $items): array
{
	$sorted = [...$items];
	usort($sorted, fn ($a, $b) => $a->getPosition() <=> $b->getPosition());

	return array_map(fn ($item) => [$item instanceof Lane ? $item->getName() : $item->getTitle(), $item->getPosition()], $sorted);
}

test('nový board dostane výchozí sloupce a štítky', function () {
	$s = new Scenario();
	Assert::same([['K řešení', 0], ['Rozpracováno', 1], ['Hotovo', 2]], names($s->board->getLanes()));
	Assert::same(LabelColor::DEFAULTS, array_values(array_map(fn ($label) => $label->getColor(), $s->board->getLabels()->toArray())));
	Assert::notNull($s->board->getId());
});

test('vlastní výchozí sloupce z konfigurace', function () {
	$s = new Scenario(['kanbadt' => ['defaultLanes' => ['A', 'B']]]);
	Assert::same([['A', 0], ['B', 1]], names($s->board->getLanes()));
});

test('přesun sloupce přečísluje pořadí', function () {
	$s = new Scenario();
	$lanes = $s->board->getLanes()->toArray();
	$s->boards->moveLane($lanes[2], 0);
	Assert::same([['Hotovo', 0], ['K řešení', 1], ['Rozpracováno', 2]], names($s->board->getLanes()));
	$s->boards->moveLane($lanes[2], 99);
	Assert::same([['K řešení', 0], ['Rozpracováno', 1], ['Hotovo', 2]], names($s->board->getLanes()));
});

test('přidání a přesun tiketu v sloupci i mezi sloupci, historie', function () {
	$s = new Scenario();
	[$todo, $doing] = array_values($s->board->getLanes()->toArray());
	$a = $s->boards->addTicket($todo, 'A', $s->jana);
	$b = $s->boards->addTicket($todo, 'B', $s->jana);
	$c = $s->boards->addTicket($todo, 'C', $s->jana);
	Assert::same([['A', 0], ['B', 1], ['C', 2]], names($todo->getTickets()));

	$s->boards->moveTicket($c, $todo, 0, $s->jana);
	Assert::same([['C', 0], ['A', 1], ['B', 2]], names($todo->getTickets()));

	$x = $s->boards->addTicket($doing, 'X', $s->jana);
	$s->boards->moveTicket($a, $doing, 0, $s->petr);
	Assert::same([['C', 0], ['B', 1]], names($todo->getTickets()));
	Assert::same([['A', 0], ['X', 1]], names($doing->getTickets()));
	Assert::same($doing, $a->getLane());

	$moved = $s->em->getRepository(TestActivity::class)->findBy(['ticket' => $a, 'type' => ActivityType::MOVED]);
	Assert::count(1, $moved);
	Assert::same('K řešení', $moved[0]->get('from'));
	Assert::same('Rozpracováno', $moved[0]->get('to'));
	Assert::same($s->petr, $moved[0]->getActor());

	$s->em->clear();
	$reloaded = $s->em->find(TestTicket::class, $x->getId());
	Assert::same(1, $reloaded->getPosition());
});

test('tiket nejde přesunout do jiného boardu', function () {
	$s = new Scenario();
	$other = $s->createBoard('Jiný', [$s->jana]);
	$ticket = $s->boards->addTicket($s->board->getLanes()->first(), 'A', $s->jana);
	Assert::exception(fn () => $s->boards->moveTicket($ticket, $other->getLanes()->first(), 0, $s->jana), InvalidArgumentException::class);
});

test('smazání sloupce a boardu smaže soubory příloh', function () {
	$s = new Scenario();
	[$todo, $doing] = array_values($s->board->getLanes()->toArray());
	$t1 = $s->boards->addTicket($todo, 'A', $s->jana);
	$t2 = $s->boards->addTicket($doing, 'B', $s->jana);
	$a1 = $s->tickets->addAttachment($t1, $s->upload('a.txt', 'a'), $s->jana);
	$a2 = $s->tickets->addAttachment($t2, $s->upload('b.txt', 'b'), $s->jana);
	$p1 = $s->tickets->getAttachmentPath($a1);
	$p2 = $s->tickets->getAttachmentPath($a2);
	Assert::true(is_file($p1));

	$s->boards->deleteLane($todo);
	Assert::false(is_file($p1));
	Assert::true(is_file($p2));
	Assert::same([['Rozpracováno', 0], ['Hotovo', 1]], names($s->board->getLanes()));
	Assert::same(0, (int) $s->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ticket WHERE id = ?', [$t1->getId()]));

	$boardId = $s->board->getId();
	$s->boards->deleteBoard($s->board);
	Assert::false(is_file($p2));
	Assert::same(0, (int) $s->em->getConnection()->fetchOne('SELECT COUNT(*) FROM lane WHERE board_id = ?', [$boardId]));
});

test('hledání jen v rámci boardu, onChange', function () {
	$s = new Scenario();
	$other = $s->createBoard('Jiný', [$s->jana]);
	$lane = $s->board->getLanes()->first();
	$ticket = $s->boards->addTicket($lane, 'A', $s->jana);
	Assert::same($lane, $s->boards->findLane($s->board, $lane->getId()));
	Assert::null($s->boards->findLane($other, $lane->getId()));
	Assert::same($ticket, $s->boards->findTicket($s->board, $ticket->getId()));
	Assert::null($s->boards->findTicket($other, $ticket->getId()));
	Assert::null($s->boards->findTicket($s->board, 999));
	Assert::same($ticket, $s->boards->findTicketInBoards([$other, $s->board], $ticket->getId()));

	$changed = [];
	$s->boards->onChange[] = function ($board) use (&$changed) {
		$changed[] = $board;
	};
	$s->boards->renameLane($lane, 'Nový název');
	Assert::same([$s->board], $changed);
});
