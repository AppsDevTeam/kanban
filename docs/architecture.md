# Architektura KanbADT

Knihovna dává projektu board jako v Trellu: seznam boardů, board se sloupci a přetahovanými
tikety, detail tiketu v modalu (členové, štítky, termín, popis, kontrolní seznamy, přílohy,
komentáře s označením kolegů, historie) a časovou osu (Ganttův diagram).

Závislosti: Nette (application, di, http, utils), Latte 3, Doctrine ORM 3, v prohlížeči
Bootstrap 5 (modal, dropdown, tooltip) a SortableJS. Naja ani jQuery knihovna nepotřebuje.

## Vrstvy

| Vrstva | Kde | Co dělá |
|---|---|---|
| Entity | `src/Model/Entities` | rozhraní + traity se sloupci, projekt má tenké třídy |
| Služby | `src/Model/` | pravidla boardu a tiketu, postup, časová osa, přílohy |
| DI | `src/DI/KanbadtExtension.php` | služby, mapování rozhraní na entity projektu, továrny komponent |
| UI | `src/UI/` | komponenty Nette (`BoardControl`, `BoardListControl`) a šablony Latte |
| Prohlížeč | `assets/js`, `assets/scss` | AJAX komponent, přetahování, detail tiketu, časová osa, styly |

## Entity

Knihovna nemá vlastní entity, jen rozhraní (`Board`, `Lane`, `Label`, `Ticket`, `Checklist`,
`ChecklistItem`, `Comment`, `Attachment`, `Activity`, uživatel `Member`) a k nim traity
(`BoardTrait` …) se sloupci a metodami. Projekt si udělá entity:

```php
#[ORM\Entity]
#[ORM\Table(name: 'board')]
class Board extends BaseEntity implements KanbanBoard
{
	use BoardTrait;
}
```

- `id` dává projekt (jeho `BaseEntity`), traity ho nemají.
- Asociace v traitech míří na rozhraní (`targetEntity: Lane::class`). Na entity projektu je
  převede `ResolveTargetEntityListener`, který `KanbadtExtension` přidá do každého
  `Doctrine\Common\EventManager` podle `kanbadt: entities:`.
- Spojovací tabulky mají v traitech výchozí názvy (`kanbadt_board_member`,
  `kanbadt_ticket_member`, `kanbadt_ticket_label`, `kanbadt_comment_mention`); jiný název
  nebo sloupec dá projekt přes `#[ORM\AssociationOverrides]` / `#[ORM\AttributeOverrides]`.
- Kolekce zakládá konstruktor traitu (`__construct()` volá `initBoard()` …). Když má entita
  projektu vlastní konstruktor, musí `init<Trait>()` zavolat sama.
- `Activity::create()` je statický konstruktor (záznam historie je neměnný); entita projektu proto nesmí mít konstruktor s povinnými parametry. Index na `(ticket_id, created_at)` si dá projekt (feed tiketu).
- Autor komentáře a přílohy je asociace `author` se sloupcem `created_by_id`.
- Kolekce členů (boardu, tiketu) nemají `OrderBy` - knihovna nezná sloupce entity uživatele; řazení podle jména dělá UI.
- Smazání boardu, sloupce, tiketu a seznamu dělá DB (`ON DELETE CASCADE`); načtené entity pod nimi služby pak odpojí z UnitOfWork (`Orphans`), aby další flush v témž požadavku nespadl.
- Nové entity zakládají služby přes `EntityClasses` (`$classes->create(Ticket::class)`),
  DQL píšou s `$classes->get(Ticket::class)`.

`Member` = uživatel aplikace: `getId()`, `getMemberName()`,
`getMemberAvatarUrl()` (null = iniciály).

## Konfigurace

```neon
extensions:
	kanbadt: ADT\Kanbadt\DI\KanbadtExtension

kanbadt:
	entities:
		board: App\Model\Entities\Board
		lane: App\Model\Entities\Lane
		label: App\Model\Entities\Label
		ticket: App\Model\Entities\Ticket
		checklist: App\Model\Entities\Checklist
		checklistItem: App\Model\Entities\ChecklistItem
		comment: App\Model\Entities\Comment
		attachment: App\Model\Entities\Attachment
		activity: App\Model\Entities\Activity
		member: App\Model\Entities\User
	attachments:
		directory: %appDir%/../data/kanbadt   # LocalAttachmentStorage; vlastní úložiště = služba typu AttachmentStorage
		maxSize: 26214400                     # 25 MB
	defaultLanes: [K řešení, Rozpracováno, Hotovo]
	tasks: false        # u označení kolegy zaškrtávátko „Založit úkol“ (úkoly dělá projekt v událostech)
	icons: svg          # svg (vestavěné) | fontawesome | služba typu IconRenderer
	classes: []         # náhrada tříd drobných prvků třídami projektu (kb-btn-ghost: btn-ghost …)
```

## Služby (`ADT\Kanbadt\Model`)

Všechny měnící metody flushují samy. Kdo smí board vidět, hlídá projekt (komponenta dostane
board a přihlášeného člena); služby hlídají jen vazby (člen tiketu je člen boardu, štítek
patří boardu tiketu …) a vyhazují `\InvalidArgumentException`.

`EntityClasses` - mapování rozhraní na třídy projektu: `get(string $interface): string`,
`create(string $interface): object`.

`BoardService`
- `setUpNewBoard(Board $board): void` - výchozí sloupce (`defaultLanes`) a štítky (`LabelColor::DEFAULTS`); board persistuje a uloží (nastavte mu předtím název a členy)
- `addLane(Board $board, string $name): Lane`
- `renameLane(Lane $lane, string $name): void`
- `moveLane(Lane $lane, int $position): void` - position = index v cílovém pořadí, sloupce se přečíslují od nuly
- `deleteLane(Lane $lane): void` - i s tikety a soubory příloh
- `addTicket(Lane $lane, string $title, Member $actor): Ticket` - na konec sloupce, historie CREATED
- `moveTicket(Ticket $ticket, Lane $lane, int $position, Member $actor): void` - historie MOVED při změně sloupce
- `deleteBoard(Board $board): void` - i se soubory příloh
- `findTicket(Board $board, int $id): ?Ticket`, `findLane(Board $board, int $id): ?Lane`, `findTicketInBoards(list<Board>, int): ?Ticket` - jen z daných boardů, jinak null
- `$onChange` - `callable(Board): void` po každé změně (živé obnovení u projektu)

`TicketService`
- `rename`, `setDescription(Ticket, ?string, Member $actor)`, `toggleCompleted(Ticket, Member)`,
  `setDates(Ticket, ?DateTimeImmutable $start, ?DateTimeImmutable $due, Member)` (start > due = `\InvalidArgumentException`)
- `toggleMember(Ticket, Member $member, Member $actor)`, `toggleLabel(Ticket, Label)`,
  `saveLabel(Ticket, ?Label, ?string $name, LabelColor): Label` (nový se rovnou přidá tiketu), `deleteLabel(Label)`
- `addChecklist(Ticket, string $title, Member): Checklist`, `renameChecklist`, `deleteChecklist`
- `addChecklistItem(Checklist, string $text, Member $actor, ?Member $assignee = null, bool $task = false)`,
  `toggleChecklistItem(ChecklistItem, Member)`, `editChecklistItem(ChecklistItem, string, Member, ?Member, bool $task = false)`, `deleteChecklistItem`
- `addComment(Ticket, Member $author, string $text, list<int> $mentionIds = [], list<int> $taskIds = []): Comment`,
  `editComment(Comment, string)`, `deleteComment(Comment)`
- `addAttachment(Ticket, FileUpload, Member): Attachment` (větší než `maxSize` nebo odmítnuté úložištěm = `AttachmentRejectedException` s hláškou pro uživatele),
  `deleteAttachment(Attachment)`, `createAttachmentsZip(Ticket): string` (cesta k dočasnému ZIPu, smaže volající), `getAttachmentPath(Attachment): ?string`
- `delete(Ticket)`
- `findLabel(Ticket, int)`, `findChecklist(Ticket, int)`, `findChecklistItem(Ticket, int)`, `findComment(Ticket, int)` (autora hlídá volající),
  `findAttachment(Ticket, int)`, `findAttachmentInBoard(Board, int)`, `findMember(Board, int): ?Member` - jen v rozsahu, jinak null
- `getFeed(Ticket): list<Comment|Activity>` od nejnovějších, `preloadBoard(Board)`, `countComments(Board): array<int, int>`
- Události (projekt na ně věší notifikace a úkoly):
  - `$onMemberAdded` - `callable(Ticket $ticket, Member $member, Member $actor): void` (ne když se přidá sám)
  - `$onMention` - `callable(Comment $comment, Member $mentioned, Member $author, bool $createTask): void` (sám sebe jen s úkolem)
  - `$onChecklistItemAssigned` - `callable(ChecklistItem $item, Member $assignee, Member $actor, bool $createTask): void` (nové přiřazení, nebo úkol i stávajícímu; sám sobě jen s úkolem)
  - `$createTask` je true jen se zapnutým `tasks` - jinak se zaškrtnutí ignoruje
  - `$onChange` - `callable(Board): void`

`ActivityLog::log(Ticket, ?Member, ActivityType, array $data = []): void` - persistuje, flush volajícího.

`Progress` - `static percent(iterable<float>): ?int`, `static ofTickets(iterable<Ticket>): ?int`,
`forBoards(list<Board>, DateTimeImmutable $today): array<int, array{percent: ?int, tickets: int, overdue: int}>`.

`Timeline\TimelineBuilder` - `forBoard(Board, DateTimeImmutable $today): Timeline`, `forBoards(list<Board>, DateTimeImmutable $today): Timeline`;
značky (třeba schůzky) dodá projekt službou `Timeline\TimelineMarkerProvider`
(`getMarkers(list<Board> $boards): list<TimelineMarker>`; `TimelineMarker(DateTimeImmutable $date, string $title, ?string $url, string $tooltip, ?Board $board)`).
Objekty `Timeline` (`start`, `days`, `today`, `groups`, `markers`: `list<TimelineMarkerPosition>`, `hasBars()`, `getMonths()`, `getWeeks()`, `getDays()`),
`TimelineGroup` (`key` = `lane-<id>` / `board-<id>`, `title`, `board` (jen na přehledu), `bars`, `unscheduled`, `progress`, `getSummaryStart()`, `getSummarySpan()`),
`TimelineBar` (`ticket`, `start`, `span`, `clippedStart`, `clippedEnd`, `overdue`), `TimelineMarkerPosition` (`marker`, `day`).
`TimelineMarker::$tooltip` je čistý text (šablona escapuje).

`Attachments\AttachmentStorage` - `store(FileUpload $upload): string` (klíč; odmítnutí = `AttachmentRejectedException`),
`getPath(string $key): ?string`, `delete(string $key): void`. Výchozí `LocalAttachmentStorage(string $directory)`.

`TextFormatter::format(string $text, iterable<Member> $mentions = []): Html` - escapuje, odkazy, `<br>`, `@Jméno` → `<span class="kb-mention">`.

## UI (`ADT\Kanbadt\UI`)

### BoardControl

```php
public function createComponentBoard(BoardControlFactory $factory): BoardControl
{
	return $factory->create($this->board, $this->getUser()->getIdentity());
}
```

`{control board}` vykreslí lištu (přepínač Nástěnka / Časová osa, postup, členové, Jen moje
tikety), board nebo osu a modal detailu tiketu. `setViewSwitch(false)` lištu přepínače
vynechá (projekt má vlastní, třeba s dalším pohledem). `setSeparateToolbar()` vynechá
postup, členy a Jen moje tikety, projekt je vykreslí jinde `{control board:toolbar}`
(`renderToolbar()`, obal `.kb-toolbar-contents` s `display: contents`); při AJAXu je
render() kreslí dál, aby šel překreslit snippet `progress`. Persistentní parametr `view`
(`''` | `timeline`), otevřený tiket je parametr `ticket` (v adrese `<komponenta>-ticket`),
s ním komponenta vykreslí detail rovnou a JS modal otevře.

Signály (měnící chodí z JS jako POST, bez JS fungují jako odkaz/formulář s přesměrováním):
`openTicket(ticketId)`, `refresh(ticketId = 0)`, `addLane` (POST name), `renameLane(laneId)` (POST name),
`deleteLane(laneId)`, `moveLane` (POST laneId, position), `addTicket(laneId)` (POST title),
`moveTicket` (POST ticketId, laneId, position), `timelineDates` (POST ticketId, startDate, dueDate),
`renameTicket(ticketId)` (POST title), `saveTicketDescription(ticketId)` (POST description),
`toggleTicketCompleted(ticketId)`, `moveTicketToLane(ticketId, laneId)`, `saveTicketDates(ticketId)`
(POST startDate, dueDate, remove), `toggleTicketMember(ticketId, memberId)`, `toggleTicketLabel(ticketId, labelId)`,
`saveTicketLabel(ticketId, labelId = 0)` (POST name, color), `deleteTicketLabel(ticketId, labelId)`,
`addTicketChecklist(ticketId)` (POST title), `renameTicketChecklist(ticketId, checklistId)`, `deleteTicketChecklist(ticketId, checklistId)`,
`addChecklistItem(ticketId, checklistId)` (POST text, assignee, assigneeTask), `toggleChecklistItem(ticketId, itemId)`,
`editChecklistItem(ticketId, itemId)`, `deleteChecklistItem(ticketId, itemId)`,
`addTicketComment(ticketId)` (POST text, mentions[], tasks[]), `editTicketComment(ticketId, commentId)`, `deleteTicketComment(ticketId, commentId)`,
`uploadTicketAttachment(ticketId)` (POST files[]), `deleteTicketAttachment(ticketId, attachmentId)`,
`attachment(attachmentId)` (stažení), `attachments(ticketId)` (ZIP), `deleteTicket(ticketId)`.

Snippety (uvnitř komponenty): `board`, `progress`, `ticketArea` (snippetArea) se `ticketModal`,
`ticketHeader`, `ticketMain`, `ticketActivity`. Payload: `kbTicketModal` (ID tiketu / `'close'`),
`kbMessages` (`list<{type: success|info|warning|danger, text}>`).

Hlášky (`$onMessage` - `callable(string $text, string $type): void`): výchozí u AJAXu do payloadu
`kbMessages`, jinak `flashMessage()` presenteru.

### BoardListControl

`create(list<Board> $boards, Member $me, callable(Board, ?Ticket): string $boardLink)` - dlaždice
boardů (počet tiketů, po termínu, postup, členové) nebo přehledová časová osa všech boardů
(`view = timeline`). Signály `timelineDates`, `refresh`. Prázdný seznam = výzva (nadpis a text nastaví `setEmptyText($text, $title)`).

### Ikony

`IconRenderer::render(string $name, ?bool $solid = null): Html`; v šablonách `{kbIcon('plus')}`, plná varianta `{kbIcon('chevron-down', true)}`. Třída navíc přímo na ikoně: `{kbIcon('check')->appendAttribute('class', 'x')}`.
Jména jsou jména Font Awesome: plus, xmark, ellipsis, clock, comment, square-check, paperclip, tag,
user, align-left, trash, link, download, chevron-down, check, circle-check, gear, video, table-columns,
chart-gantt, calendar-day, pen, ticket, table-cells-large. `SvgIcons` (výchozí, vlastní SVG) /
`FontAwesomeIcons` (`<i class="fa-regular fa-…">`).

## Šablony, třídy a data atributy

Vše, co knihovna kreslí, má prefix `kb-` (třídy) a `data-kb-` (atributy), aby se netlouklo
s projektem: kartička tiketu `kb-card-*`, sloupec `kb-lane-*`, detail tiketu `kb-ticket-*`,
časová osa `kb-timeline-*`, zmínka `kb-mention`. Úplný seznam je v [ui-contract.md](ui-contract.md).
Drobné prvky, které Bootstrap nemá (`kb-btn-ghost`, `kb-btn-icon`, `kb-btn-xs`, `kb-view-switch`,
`kb-menu`, `kb-section-title`, `kb-form-check`, `kb-tooltip-title`), styluje knihovna sama; v šablonách
jdou přes `{kbClass('kb-btn-ghost')}` a v JS přes `hostClass()` (mapa `data-kb-classes` na boardu), takže
je projekt může nahradit svými třídami (`kanbadt: classes:`, `KanbadtConfig::getClass()`). Ikony kreslí `{kbIcon(…)}`.
Potvrzení akce je `data-kb-confirm` (nativní confirm v JS).

Kořeny: board `[data-kb-board]` (atributy `data-kb-board-id`, `data-kb-me`, `data-kb-signal-*`
s adresami signálů, `data-kb-ticket-param` = název parametru otevřeného tiketu v adrese),
seznam `[data-kb-board-list]`, osa `[data-kb-timeline]`, modal `[data-kb-ticket-modal]`.
Měnící odkazy a formuláře v komponentě nesou `data-kb-ajax` (JS je pošle sám jako POST,
v capture fázi - host s Naja je nezachytí).

Barvy a pozice (štítek, pruh osy) jsou data atributy, CSS proměnné z nich nastaví JS; inline
`style` v šablonách není (CSP).

## Prohlížeč

`assets/js/kanbadt.js` - inicializuje se sám (DOM ready + `MutationObserver` na nové kořeny,
host může stránky přepínat AJAXem). Veřejné API:

```js
import { configure, refresh, actions, CLIENT_ID } from 'adt-kanbadt';
configure({ clientIdHeader: 'X-Kanbadt-Client', pollInterval: 0 });
refresh(boardId);            // živá změna z pushe projektu (rozepsaný detail se nepřekreslí)
actions.toggleMe();          // klávesové zkratky projektu: tiket v detailu nebo pod myší
actions.toggleMineFilter();
actions.openPopover('labels' | 'dates' | 'members');
```

Události na `document`: `kanbadt:updated` (`detail.root` - po překreslení, projekt
inicializuje své prvky, třeba flatpickr), `kanbadt:message` (`detail.type`, `detail.text`;
`preventDefault()` = projekt hlášku ukáže sám, jinak toast knihovny).

AJAX: `fetch` s `X-Requested-With: XMLHttpRequest` a hlavičkou `clientIdHeader`, odpověď
Nette (`snippets`, `redirect`, payload) aplikuje knihovna sama.

`assets/scss/kanbadt.scss` - styly jen přes CSS proměnné `--kb-*` s výchozími hodnotami
z Bootstrapu (`--bs-*`); projekt je přemapuje na své.
Projekt bez Sassu vezme hotové `dist/kanbadt.css` (`dist/kanbadt.min.css`, v npm `adt-kanbadt/kanbadt.css`).
Soubory v `dist/` jsou v gitu a vyrábí je `npm run build`; test `tests/js/dist.test.js` hlídá, že odpovídají SCSS.

Demo nad testovacími entitami je v `examples/demo/` (návod v jeho README).
