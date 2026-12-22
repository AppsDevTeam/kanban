# KanbADT

Kanban board jako v Trellu pro Nette a Doctrine: boardy se sloupci a přetahovanými tikety,
detail tiketu v modalu (členové, štítky, termín, popis, kontrolní seznamy, přílohy, komentáře
s označením kolegů `@Jméno`, historie změn) a časová osa (Ganttův diagram) jednoho boardu
i přehledu všech boardů.

- PHP: `adt/kanbadt` (PHP 8.4+, Nette 3.2, Latte 3, Doctrine ORM 3)
- Prohlížeč: `adt-kanbadt` (Bootstrap 5 a SortableJS jako peer závislosti, bez Naja a jQuery)
- Vzhled jde přes CSS proměnné `--kb-*` s výchozími hodnotami z Bootstrapu.

Jak je knihovna poskládaná (rozhraní entit, služby, signály, data atributy), popisuje
[docs/architecture.md](docs/architecture.md), seznam tříd a atributů v šablonách
[docs/ui-contract.md](docs/ui-contract.md).

## Instalace

```bash
composer require adt/kanbadt
yarn add adt-kanbadt bootstrap sortablejs
```

## Entity

Knihovna dává rozhraní a traity, entity si udělá projekt (vlastní tabulky, `id`, předek):

```php
use ADT\Kanbadt\Model\Entities\Board as KanbanBoard;
use ADT\Kanbadt\Model\Entities\BoardTrait;

#[ORM\Entity]
#[ORM\Table(name: 'board')]
class Board extends BaseEntity implements KanbanBoard
{
	use BoardTrait;
}
```

Stejně `Lane`, `Label`, `Ticket`, `Checklist`, `ChecklistItem`, `Comment`, `Attachment`
a `Activity`. Uživatel aplikace implementuje `Member` (`getMemberName()`, `getMemberAvatarUrl()`;
bez avataru se ukážou iniciály). Názvy spojovacích tabulek a sloupců jde změnit přes
`#[ORM\AssociationOverrides]` / `#[ORM\AttributeOverrides]`. Má-li entita vlastní konstruktor,
musí zavolat `init<Trait>()` (např. `initBoard()`), jinak nemá kolekce.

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
		directory: %appDir%/../data/kanbadt   # nebo vlastní služba typu AttachmentStorage
		maxSize: 26214400                     # 25 MB
	defaultLanes: [K řešení, Rozpracováno, Hotovo]
	tasks: false     # zaškrtávátko „Založit úkol“ u označení kolegy
	icons: svg       # svg | fontawesome | vlastní služba typu IconRenderer
	classes:         # třídy projektu místo drobných prvků knihovny (viz Vzhled)
		kb-btn-ghost: btn-ghost
```

Rozšíření samo převede rozhraní na entity projektu (`ResolveTargetEntityListener` na každém
`EventManager` Doctrine). Migrace tabulek si projekt generuje sám (`migrations:diff`).

Přílohy: výchozí `LocalAttachmentStorage` ukládá do adresáře. Antivirus, šifrování nebo jiné
úložiště = vlastní implementace `AttachmentStorage`; odmítnutí souboru je
`AttachmentRejectedException` s hláškou pro uživatele.

## Použití v presenteru

Kdo board smí vidět, rozhoduje projekt. Komponenta dostane board a přihlášeného člena a všechno
ostatní (sloupec, tiket, štítek …) hledá jen v tomto boardu, cizí ID je 404.

```php
public function actionDetail(int $id): void
{
	$this->board = $this->boardQuery->byId($id)->byMember($this->getUser()->getId())->fetchOneOrNull()
		?? $this->error();
}

protected function createComponentBoard(BoardControlFactory $factory): BoardControl
{
	return $factory->create($this->board, $this->getUser()->getIdentity());
}

protected function createComponentBoards(BoardListControlFactory $factory): BoardListControl
{
	return $factory->create(
		$this->boards,
		$this->getUser()->getIdentity(),
		fn (Board $board, ?Ticket $ticket) => $this->link('detail', ['id' => $board->getId(), 'board-ticket' => $ticket?->getId()]),
	);
}
```

```latte
{control board}
```

Komponenta kreslí lištu (Nástěnka / Časová osa, postup, členové, Jen moje tikety), board nebo
osu a modal detailu. Vlastní přepínač pohledu: `setViewSwitch(false)`. Postup, členy a Jen moje
tikety jde dát do lišty stránky: `setSeparateToolbar()` a v šabloně `{control board:toolbar}`
(prvky jdou přímo do lišty projektu). Odkaz na otevřený tiket je parametr `<komponenta>-ticket`
(např. `?board-ticket=12`), dá se poslat kolegovi. Výzvu prázdného přehledu nastaví
`BoardListControl::setEmptyText($text, $title)`.

Nový board: nastavte název a členy a zavolejte `BoardService::setUpNewBoard()` (výchozí
sloupce a štítky). Úprava boardu a členů je formulář projektu.

### Události

Notifikace, úkoly a živé obnovení dělá projekt v událostech služeb:

```php
$ticketService->onMemberAdded[] = fn (Ticket $ticket, Member $member, Member $actor) => ...;
$ticketService->onMention[] = fn (Comment $comment, Member $mentioned, Member $author, bool $createTask) => ...;
$ticketService->onChecklistItemAssigned[] = fn (ChecklistItem $item, Member $assignee, Member $actor, bool $createTask) => ...;
$ticketService->onChange[] = fn (Board $board) => $push->publish(...);
$boardService->onChange[] = fn (Board $board) => $push->publish(...);
```

Založený úkol může projekt zapsat do historie tiketu: `ActivityLog::log($ticket, $author, ActivityType::TASK_CREATED, ['member' => …, 'task' => …])`.

Hlášky komponenty (`$control->onMessage[] = fn (string $text, string $type) => …`) jdou
bez handleru do payloadu AJAXu a JS je ukáže jako toast, bez AJAXu do `flashMessage()`.

Na časovou osu může projekt přidat značky (třeba schůzky) službou `TimelineMarkerProvider`,
řádek značek pojmenuje `setMarkerRow('Schůzky', 'video')`.

## Prohlížeč

Styly jsou hotové v `dist/kanbadt.css` (`adt-kanbadt/kanbadt.css`, minifikované `dist/kanbadt.min.css`),
stačí je připojit vedle CSS Bootstrapu. Projekt se Sassem může místo nich vzít zdroj
`adt-kanbadt/kanbadt.scss`.

```js
import { configure, refresh, actions } from 'adt-kanbadt';
import 'adt-kanbadt/kanbadt.css';

configure({ clientIdHeader: 'X-Kanbadt-Client', pollInterval: 0 });
```

JS se inicializuje sám, i když stránku host přepne AJAXem. Odkazy a formuláře komponenty
posílá vlastním `fetch` a snippety Nette aplikuje sám, Naja hostitele je nezachytí.

- `refresh(boardId)`: živá změna z pushe projektu (rozepsaný detail se nepřekreslí).
- `actions.toggleMe()`, `actions.toggleMineFilter()`, `actions.openPopover('labels' | 'dates' | 'members')`: pro klávesové zkratky projektu, tiket v detailu nebo pod myší.
- Událost `kanbadt:updated` po každém překreslení (projekt inicializuje své prvky, např. flatpickr na `.kb-date-input`).
- Událost `kanbadt:message`: `preventDefault()` = hlášku ukáže projekt sám.
- `CLIENT_ID` jde v hlavičce `clientIdHeader`; push, který vyvolala tatáž záložka, může projekt podle ní vynechat.

### Vzhled

Styly používají jen CSS proměnné `--kb-*` s výchozí hodnotou z Bootstrapu, takže sedí světlý
i tmavý režim (`data-bs-theme`). Projekt je přemapuje na své tokeny:

```css
:root {
	--kb-primary: var(--app-primary);
	--kb-surface: var(--app-surface);
	--kb-line: var(--app-line);
}
```

Seznam tokenů je v `assets/scss/_tokens.scss`. Šablony nemají inline `style` (CSP), barvy
štítků a pozice na ose nastavuje JS jako CSS proměnné. Token, jehož hodnota se v projektu mění
podle kontextu (výška pole `control-height`), přemapujte u každého prvku komponenty, ne na `:root`
(proměnná s `var()` se vyhodnotí tam, kde je deklarovaná).

Projekt s vlastními komponentami (třeba fancyadmin) může drobné prvky knihovny nahradit svými
třídami (`kanbadt: classes:` - `kb-btn-ghost`, `kb-btn-icon`, `kb-btn-xs`, `kb-section-title`,
`kb-menu`, `kb-menu-label`, `kb-view-switch`, `kb-form-check`, `kb-tooltip-title`): šablony
i JS pak kreslí jeho třídy a vlastní styly knihovny se na ně nepoužijí. Ikony Font Awesome
(`icons: fontawesome`) si drží šířku písma ikon jako zbytek projektu. Kdo potřebuje, aby
pravidla knihovny přebila obecná pravidla projektu se stejnou specificitou, vloží její SCSS
až za ně (`@include meta.load-css(...)`), ne `@use` na začátku.

## Vývoj

```bash
composer install
npm install

vendor/bin/tester -C tests          # PHP testy (Doctrine nad SQLite v paměti)
vendor/bin/phpstan analyse          # level 7
npm test                            # vitest
npm run build                       # dist/kanbadt.css z SCSS (test hlídá, že je aktuální)
```

Demo bez bundleru je v [examples/demo](examples/demo).

## Co zatím chybí

- Texty jsou česky přímo v šablonách, překlady zatím nejsou.
