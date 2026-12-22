<?php

declare(strict_types=1);

use ADT\Kanbadt\Model\Attachments\AttachmentRejectedException;
use ADT\Kanbadt\Model\Entities\Activity;
use ADT\Kanbadt\Model\Entities\Comment;
use ADT\Kanbadt\Model\Entities\Enums\ActivityType;
use ADT\Kanbadt\Model\Entities\Enums\LabelColor;
use ADT\Kanbadt\Tests\Fixtures\Entities\TestActivity;
use ADT\Kanbadt\Tests\Fixtures\Scenario;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

function prepare(array $config = []): array
{
	$s = new Scenario($config);
	$ticket = $s->boards->addTicket($s->board->getLanes()->first(), 'Tiket', $s->jana);

	return [$s, $ticket];
}

/** @return list<ActivityType> */
function activityTypes(Scenario $s, $ticket): array
{
	return array_map(fn (TestActivity $a) => $a->getType(), $s->em->getRepository(TestActivity::class)->findBy(['ticket' => $ticket], ['id' => 'ASC']));
}

test('člen tiketu musí být členem boardu, událost jen pro jiného', function () {
	[$s, $ticket] = prepare();
	$events = [];
	$s->tickets->onMemberAdded[] = function ($t, $member, $actor) use (&$events) {
		$events[] = [$member->getMemberName(), $actor->getMemberName()];
	};

	Assert::exception(fn () => $s->tickets->toggleMember($ticket, $s->karel, $s->jana), InvalidArgumentException::class);
	$s->tickets->toggleMember($ticket, $s->jana, $s->jana);
	$s->tickets->toggleMember($ticket, $s->petr, $s->jana);
	Assert::true($ticket->hasMember($s->petr));
	Assert::same([['Petr Svoboda', 'Jana Nováková']], $events);

	$s->tickets->toggleMember($ticket, $s->petr, $s->jana);
	Assert::false($ticket->hasMember($s->petr));
	Assert::same([ActivityType::CREATED, ActivityType::MEMBER_ADDED, ActivityType::MEMBER_ADDED, ActivityType::MEMBER_REMOVED], activityTypes($s, $ticket));
	Assert::same($s->petr, $s->tickets->findMember($s->board, $s->petr->getId()));
	Assert::null($s->tickets->findMember($s->board, $s->karel->getId()));
});

test('označení jen členů boardu, jejichž jméno v textu zůstalo', function () {
	[$s, $ticket] = prepare();
	$events = [];
	$s->tickets->onMention[] = function (Comment $comment, $member, $author, bool $task) use (&$events) {
		$events[] = [$member->getMemberName(), $task];
	};
	$ids = [$s->jana->getId(), $s->petr->getId(), $s->karel->getId()];

	$comment = $s->tickets->addComment($ticket, $s->jana, 'Ahoj @Petr Svoboda a @Karel Dvořák', $ids);
	Assert::same(['Petr Svoboda'], array_map(fn ($m) => $m->getMemberName(), $comment->getMentions()->toArray()));
	Assert::same([['Petr Svoboda', false]], $events);

	// Sám sebe jen s úkolem
	$events = [];
	$s->tickets->addComment($ticket, $s->jana, '@Jana Nováková pro mě', $ids);
	Assert::same([], $events);
	$s->tickets->addComment($ticket, $s->jana, '@Jana Nováková pro mě', $ids, [$s->jana->getId()]);
	Assert::same([['Jana Nováková', true]], $events);
});

test('úkol z označení jen se zapnutými úkoly', function () {
	[$s, $ticket] = prepare(['kanbadt' => ['tasks' => false]]);
	$events = [];
	$s->tickets->onMention[] = function ($comment, $member, $author, bool $task) use (&$events) {
		$events[] = $task;
	};
	$s->tickets->addComment($ticket, $s->jana, '@Petr Svoboda', [$s->petr->getId()], [$s->petr->getId()]);
	Assert::same([false], $events);
});

test('úprava a smazání komentáře, hledání v tiketu', function () {
	[$s, $ticket] = prepare();
	$other = $s->boards->addTicket($s->board->getLanes()->first(), 'Jiný', $s->jana);
	$comment = $s->tickets->addComment($ticket, $s->jana, 'Původní');
	$s->tickets->editComment($comment, 'Nový');
	Assert::same('Nový', $comment->getText());
	Assert::notNull($comment->getEditedAt());
	Assert::same($comment, $s->tickets->findComment($ticket, $comment->getId()));
	Assert::null($s->tickets->findComment($other, $comment->getId()));
	$s->tickets->deleteComment($comment);
	Assert::null($s->tickets->findComment($ticket, (int) $comment->getId()));
});

test('kontrolní seznam, přiřazení položky a historie', function () {
	[$s, $ticket] = prepare();
	$events = [];
	$s->tickets->onChecklistItemAssigned[] = function ($item, $assignee, $actor, bool $task) use (&$events) {
		$events[] = [$item->getText(), $assignee->getMemberName(), $task];
	};
	$checklist = $s->tickets->addChecklist($ticket, 'Seznam', $s->jana);

	Assert::exception(fn () => $s->tickets->addChecklistItem($checklist, 'Cizí', $s->jana, $s->karel), InvalidArgumentException::class);
	Assert::count(0, $checklist->getItems());

	$item = $s->tickets->addChecklistItem($checklist, 'Napsat', $s->jana, $s->petr);
	Assert::same($s->petr, $item->getAssignee());
	$s->tickets->addChecklistItem($checklist, 'Pro mě', $s->jana, $s->jana);
	// Stejný přiřazený bez úkolu - nic, s úkolem znovu
	$s->tickets->editChecklistItem($item, 'Napsat text', $s->jana, $s->petr);
	$s->tickets->editChecklistItem($item, 'Napsat text', $s->jana, $s->petr, true);
	Assert::same([['Napsat', 'Petr Svoboda', false], ['Napsat text', 'Petr Svoboda', true]], $events);

	$s->tickets->editChecklistItem($item, 'Napsat text', $s->jana, null);
	Assert::null($item->getAssignee());
	$s->tickets->toggleChecklistItem($item, $s->jana);
	Assert::true($item->isDone());
	Assert::same(['done' => 1, 'total' => 2], $ticket->getChecklistProgress());
	Assert::same(50, $checklist->getProgress());

	$unassigned = $s->em->getRepository(TestActivity::class)->findOneBy(['ticket' => $ticket, 'type' => ActivityType::CHECKLIST_ITEM_UNASSIGNED]);
	Assert::same('Petr Svoboda', $unassigned->get('member'));
	Assert::same($item, $s->tickets->findChecklistItem($ticket, $item->getId()));

	$s->tickets->deleteChecklist($checklist);
	Assert::count(0, $ticket->getChecklists());
	Assert::false($s->em->contains($item));
	// Další flush v témž požadavku nespadne na odpojených položkách
	$s->tickets->rename($ticket, 'Přejmenovaný');
	Assert::same(0, (int) $s->em->getConnection()->fetchOne('SELECT COUNT(*) FROM checklist_item'));
});

test('štítky jen z boardu tiketu, nový se přidá tiketu, smazání zmizí z tiketů', function () {
	[$s, $ticket] = prepare();
	$other = $s->createBoard('Jiný', [$s->jana]);
	$foreign = $other->getLabels()->first();
	Assert::exception(fn () => $s->tickets->toggleLabel($ticket, $foreign), InvalidArgumentException::class);
	Assert::null($s->tickets->findLabel($ticket, $foreign->getId()));

	$label = $s->tickets->saveLabel($ticket, null, 'Urgentní', LabelColor::RED);
	Assert::true($ticket->hasLabel($label));
	Assert::same('Urgentní', $label->getTitle());
	Assert::same('Zelená', $s->board->getLabels()->first()->getTitle());

	$s->tickets->toggleLabel($ticket, $label);
	Assert::false($ticket->hasLabel($label));
	$s->tickets->toggleLabel($ticket, $label);
	$s->tickets->deleteLabel($label);
	Assert::false($ticket->hasLabel($label));
	$s->tickets->rename($ticket, 'Dál');
	Assert::same(0, (int) $s->em->getConnection()->fetchOne('SELECT COUNT(*) FROM kanbadt_ticket_label'));
});

test('termín: začátek po termínu nejde, beze změny bez historie', function () {
	[$s, $ticket] = prepare();
	$start = new DateTimeImmutable('2026-12-10');
	$due = new DateTimeImmutable('2026-12-20');
	Assert::exception(fn () => $s->tickets->setDates($ticket, $due, $start, $s->jana), InvalidArgumentException::class);
	$s->tickets->setDates($ticket, $start, $due, $s->jana);
	$s->tickets->setDates($ticket, new DateTimeImmutable('2026-12-10'), new DateTimeImmutable('2026-12-20'), $s->jana);
	Assert::same([ActivityType::CREATED, ActivityType::DATES_CHANGED], activityTypes($s, $ticket));
	Assert::true($ticket->isOverdue(new DateTimeImmutable('2026-12-21')));
	Assert::false($ticket->isOverdue(new DateTimeImmutable('2026-12-20 15:00')));
	Assert::true($ticket->isDueSoon(new DateTimeImmutable('2026-12-19')));
	Assert::false($ticket->isDueSoon(new DateTimeImmutable('2026-12-17')));
	$s->tickets->toggleCompleted($ticket, $s->jana);
	Assert::false($ticket->isOverdue(new DateTimeImmutable('2026-12-21')));
});

test('popis a hotovo do historie', function () {
	[$s, $ticket] = prepare();
	$s->tickets->setDescription($ticket, 'Text', $s->jana);
	$s->tickets->setDescription($ticket, 'Text', $s->jana);
	$s->tickets->setDescription($ticket, 'Jiný', $s->jana);
	$s->tickets->setDescription($ticket, null, $s->jana);
	$changes = array_map(fn (TestActivity $a) => $a->get('change'), $s->em->getRepository(TestActivity::class)->findBy(['ticket' => $ticket, 'type' => ActivityType::DESCRIPTION_CHANGED], ['id' => 'ASC']));
	Assert::same(['added', 'edited', 'removed'], $changes);
	$s->tickets->toggleCompleted($ticket, $s->jana);
	Assert::true($ticket->isCompleted());
	Assert::same(1.0, $ticket->getCompletion());
});

test('přílohy: velikost, ZIP bez duplicit a s pořadím, smazání tiketu smaže soubory', function () {
	[$s, $ticket] = prepare(['kanbadt' => ['attachments' => ['maxSize' => 10]]]);
	$e = Assert::exception(fn () => $s->tickets->addAttachment($ticket, $s->upload('velky.txt', str_repeat('x', 11)), $s->jana), AttachmentRejectedException::class);
	Assert::contains('velky.txt', $e->getMessage());

	$a = $s->tickets->addAttachment($ticket, $s->upload('navrh.txt', 'one'), $s->jana);
	$s->tickets->addAttachment($ticket, $s->upload('navrh.txt', 'one'), $s->jana);
	$s->tickets->addAttachment($ticket, $s->upload('navrh.txt', 'two'), $s->jana);
	$s->tickets->addAttachment($ticket, $s->upload('obr.png', 'png', 'image/png'), $s->jana);
	Assert::same($s->jana, $a->getAuthor());
	Assert::false($a->isImage());
	Assert::same($a, $s->tickets->findAttachment($ticket, $a->getId()));
	Assert::same($a, $s->tickets->findAttachmentInBoard($s->board, $a->getId()));

	$zipPath = $s->tickets->createAttachmentsZip($ticket);
	$zip = new ZipArchive();
	$zip->open($zipPath);
	$names = [];
	for ($i = 0; $i < $zip->numFiles; $i++) {
		$names[] = $zip->getNameIndex($i);
	}
	sort($names);
	Assert::same(['navrh (2).txt', 'navrh.txt', 'obr.png'], $names);
	unlink($zipPath);

	$path = $s->tickets->getAttachmentPath($a);
	$s->tickets->deleteAttachment($a);
	Assert::false(is_file($path));

	$paths = array_map(fn ($att) => $s->tickets->getAttachmentPath($att), $ticket->getAttachments()->toArray());
	Assert::count(3, array_filter($paths));
	$s->tickets->delete($ticket);
	Assert::same([], array_filter(array_map('is_file', $paths)));
	Assert::same(0, (int) $s->em->getConnection()->fetchOne('SELECT COUNT(*) FROM activity'));
	$s->boards->addLane($s->board, 'Další');
});

test('feed od nejnovějších, počty komentářů a přednačtení', function () {
	[$s, $ticket] = prepare();
	$s->tickets->addComment($ticket, $s->jana, 'První');
	$s->tickets->toggleCompleted($ticket, $s->jana);
	$s->tickets->addComment($ticket, $s->petr, 'Druhý');
	$feed = $s->tickets->getFeed($ticket);
	Assert::count(4, $feed);
	Assert::type(Comment::class, $feed[0]);
	Assert::same('Druhý', $feed[0]->getText());
	Assert::type(Activity::class, $feed[3]);
	Assert::same(ActivityType::CREATED, $feed[3]->getType());
	Assert::same([$ticket->getId() => 2], $s->tickets->countComments($s->board));

	$s->em->clear();
	$board = $s->em->find($s->board::class, $s->board->getId());
	$s->tickets->preloadBoard($board);
	Assert::same('Tiket', $board->getLanes()->first()->getTickets()->first()->getTitle());
});
