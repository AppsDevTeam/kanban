<?php

declare(strict_types=1);

use ADT\Kanbadt\Tests\Fixtures\AppRunner;
use ADT\Kanbadt\Tests\Fixtures\Scenario;
use ADT\Kanbadt\Tests\Fixtures\TestPresenter;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\RedirectResponse;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

function createFixture(): array
{
	$s = new Scenario(AppRunner::CONFIG);
	TestPresenter::$board = $s->board;
	TestPresenter::$boards = [$s->board];
	TestPresenter::$member = $s->jana;
	$lane = $s->board->getLanes()->first();
	$ticket = $s->boards->addTicket($lane, 'Opravit <tlačítko>', $s->jana);
	$s->em->flush();

	return [$s, new AppRunner($s), $ticket];
}

/** @return array<string, mixed> */
function payload(Nette\Application\Response $response): array
{
	Assert::type(JsonResponse::class, $response);

	return json_decode(json_encode($response->getPayload()), true);
}

test('Board se vykreslí se sloupci, kartičkou a kořenem pro JS', function (): void {
	[$s, $app, $ticket] = createFixture();
	$html = AppRunner::html($app->run('default'));

	Assert::contains('data-kb-board', $html);
	Assert::contains('data-kb-param-prefix="board-"', $html);
	Assert::contains('data-kb-ticket-param="board-ticket"', $html);
	Assert::contains('data-kb-tasks="1"', $html);
	Assert::same(3, substr_count($html, 'class="kb-lane"'));
	Assert::contains('Opravit &lt;tlačítko&gt;', $html);
	Assert::contains('data-kb-ticket-id="' . $ticket->getId() . '"', $html);
	Assert::notContains('style="', $html);
	Assert::notContains('data-kb-open', $html);
});

test('Tiket v adrese vykreslí detail, který JS hned otevře', function (): void {
	[$s, $app, $ticket] = createFixture();
	$html = AppRunner::html($app->run('default', ['board-ticket' => $ticket->getId()]));

	Assert::contains('data-kb-ticket-detail="' . $ticket->getId() . '"', $html);
	Assert::contains('data-kb-open', $html);
	Assert::contains('Komentáře a aktivita', $html);
	// Kurzor do komentáře, ne do popisu (host by fokusem prvního pole posunul obsah detailu)
	Assert::match('%A%<textarea name="text"%a%autofocus%a%aria-label="Komentář">%A%', $html);
});

test('Pole popisu je otevřené jen u tiketu bez popisu', function (): void {
	[$s, $app, $ticket] = createFixture();
	$html = AppRunner::html($app->run('default', ['board-ticket' => $ticket->getId()]));
	Assert::match('%A%data-kb-inline-edit="description"%a%data-kb-inline-edit-open%A%', $html);

	// Latte by u data atributu vypsalo false jako "false" a JS by pole bralo jako pořád otevřené
	$s->tickets->setDescription($ticket, 'Popis', $s->jana);
	$html = AppRunner::html($app->run('default', ['board-ticket' => $ticket->getId()]));
	Assert::notContains('data-kb-inline-edit-open', $html);
});

test('Časová osa boardu', function (): void {
	[$s, $app, $ticket] = createFixture();
	$s->tickets->setDates($ticket, new DateTimeImmutable('today'), new DateTimeImmutable('+3 days'), $s->jana);
	$html = AppRunner::html($app->run('default', ['board-view' => 'timeline']));

	Assert::contains('data-kb-timeline', $html);
	Assert::contains('data-kb-timeline-bar="' . $ticket->getId() . '"', $html);
	Assert::contains('data-kb-span="4"', $html);
});

test('AJAX signál otevře detail a vrátí snippety', function (): void {
	[$s, $app, $ticket] = createFixture();
	$payload = payload($app->run('default', ['do' => 'board-openTicket', 'board-ticketId' => $ticket->getId()], ajax: true));

	Assert::same($ticket->getId(), $payload['kbTicketModal']);
	Assert::true(isset($payload['snippets']['snippet-board-ticketModal']));
	Assert::contains('data-kb-ticket-detail', $payload['snippets']['snippet-board-ticketModal']);
});

test('Přidání tiketu AJAXem překreslí board', function (): void {
	[$s, $app] = createFixture();
	$lane = $s->board->getLanes()->get(1);
	$payload = payload($app->run('default', ['do' => 'board-addTicket', 'board-laneId' => $lane->getId()], ['title' => 'Nový tiket'], ajax: true));

	Assert::contains('Nový tiket', $payload['snippets']['snippet-board-board']);
	Assert::same(1, $lane->getTickets()->count());
});

test('Bez JS změna přesměruje na board s otevřeným tiketem', function (): void {
	[$s, $app, $ticket] = createFixture();
	$response = $app->run('default', ['do' => 'board-renameTicket', 'board-ticketId' => $ticket->getId()], ['title' => 'Přejmenovaný']);

	Assert::type(RedirectResponse::class, $response);
	Assert::contains('board-ticket=' . $ticket->getId(), $response->getUrl());
	Assert::same('Přejmenovaný', $ticket->getTitle());
});

test('Komentář s označením a zaškrtnutým úkolem pustí událost', function (): void {
	[$s, $app, $ticket] = createFixture();
	$events = [];
	$s->tickets->onMention[] = function ($comment, $mentioned, $author, bool $task) use (&$events): void {
		$events[] = [$mentioned->getMemberName(), $task];
	};
	$app->run('default', ['do' => 'board-addTicketComment', 'board-ticketId' => $ticket->getId()], [
		'text' => 'Mrkni @Petr Svoboda',
		'mentions' => [(string) $s->petr->getId()],
		'tasks' => [(string) $s->petr->getId()],
	], ajax: true);

	Assert::same([['Petr Svoboda', true]], $events);
});

test('Přetažení tiketu do jiného sloupce', function (): void {
	[$s, $app, $ticket] = createFixture();
	$target = $s->board->getLanes()->get(2);
	$app->run('default', ['do' => 'board-moveTicket'], ['ticketId' => $ticket->getId(), 'laneId' => $target->getId(), 'position' => 0], ajax: true);

	Assert::same($target, $ticket->getLane());
});

test('Tiket jiného boardu je 404', function (): void {
	[$s, $app] = createFixture();
	$other = $s->createBoard('Cizí', [$s->karel]);
	$foreign = $s->boards->addTicket($other->getLanes()->first(), 'Cizí tiket', $s->karel);
	$s->em->flush();

	Assert::exception(
		fn () => $app->run('default', ['do' => 'board-renameTicket', 'board-ticketId' => $foreign->getId()], ['title' => 'Ukradeno'], ajax: true),
		BadRequestException::class,
	);
	Assert::same('Cizí tiket', $foreign->getTitle());
});

test('Příloha se nahraje a stáhne jen z vlastního boardu', function (): void {
	[$s, $app, $ticket] = createFixture();
	$app->run('default', ['do' => 'board-uploadTicketAttachment', 'board-ticketId' => $ticket->getId()], [], ajax: true, files: [
		'files' => [$s->upload('navrh.txt', 'obsah')],
	]);
	$attachment = $ticket->getAttachments()->first();
	Assert::type(ADT\Kanbadt\Model\Entities\Attachment::class, $attachment);

	$response = $app->run('default', ['do' => 'board-attachment', 'board-attachmentId' => $attachment->getId()]);
	Assert::type(Nette\Application\Responses\FileResponse::class, $response);
});

test('Přehled boardů: dlaždice a časová osa', function (): void {
	[$s, $app] = createFixture();
	$html = AppRunner::html($app->run('list'));
	Assert::contains('data-kb-board-list', $html);
	Assert::contains('/board/' . $s->board->getId(), $html);

	$html = AppRunner::html($app->run('list', ['boards-view' => 'timeline']));
	Assert::contains('data-kb-timeline', $html);
});

test('Ikony Font Awesome', function (): void {
	$s = new Scenario([...AppRunner::CONFIG, 'kanbadt' => ['icons' => 'fontawesome']]);
	TestPresenter::$board = $s->board;
	TestPresenter::$member = $s->jana;
	$html = AppRunner::html((new AppRunner($s))->run('default'));

	Assert::contains('fa-regular fa-plus', $html);
	Assert::notContains('<svg', $html);
});

test('Velikost přílohy', function (): void {
	Assert::same('1 kB', ADT\Kanbadt\UI\BaseControl::fileSize(4));
	Assert::same('200 kB', ADT\Kanbadt\UI\BaseControl::fileSize(200 * 1024));
	Assert::same('2,5 MB', ADT\Kanbadt\UI\BaseControl::fileSize((int) (2.5 * 1024 * 1024)));
});

test('Lišta jinde na stránce: vykreslí se jednou a postup se při AJAXu překreslí', function (): void {
	[$s, $app] = createFixture();
	TestPresenter::$separateToolbar = true;
	try {
		$html = AppRunner::html($app->run('toolbar'));
		Assert::same(1, substr_count($html, 'data-kb-mine'));
		Assert::same(0, substr_count($html, 'class="kb-toolbar"'));
		Assert::true((bool) preg_match('~<div class="host-header">\s*<div class="kb-toolbar-contents" data-kb-toolbar>~', $html));
		Assert::same(1, substr_count($html, 'id="snippet-board-progress"'));

		$lane = $s->board->getLanes()->first();
		$payload = payload($app->run('toolbar', ['do' => 'board-addTicket', 'board-laneId' => $lane->getId()], ['title' => 'Další'], ajax: true));
		Assert::true(isset($payload['snippets']['snippet-board-progress']));
		Assert::true(isset($payload['snippets']['snippet-board-board']));
	} finally {
		TestPresenter::$separateToolbar = false;
	}
});

test('Třídy drobných prvků nahradí třídy projektu', function (): void {
	$s = new Scenario([...AppRunner::CONFIG, 'kanbadt' => ['classes' => ['kb-btn-ghost' => 'btn-ghost', 'kb-section-title' => 'card-title', 'kb-tooltip-title' => 'tooltip-title']]]);
	TestPresenter::$board = $s->board;
	TestPresenter::$member = $s->jana;
	$ticket = $s->boards->addTicket($s->board->getLanes()->first(), 'Tiket', $s->jana);
	$s->em->flush();
	$html = AppRunner::html((new AppRunner($s))->run('default', ['board-ticket' => $ticket->getId()]));

	Assert::contains('btn-ghost', $html);
	Assert::false((bool) preg_match('~class="[^"]*\bkb-btn-ghost\b~', $html));
	Assert::contains('class="card-title', $html);
	Assert::contains('tooltip-title', $html);
	Assert::contains('&quot;kb-btn-ghost&quot;:&quot;btn-ghost&quot;', $html);
});

test('Prázdný přehled boardů má nadpis a text', function (): void {
	[$s, $app] = createFixture();
	TestPresenter::$boards = [];
	$html = AppRunner::html($app->run('list'));
	Assert::contains('<strong>Zatím nejste v žádném boardu</strong>', $html);
});
