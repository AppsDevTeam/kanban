# UI kontrakt (šablony ↔ JS ↔ SCSS)

Co přesně kreslí šablony v `src/UI/templates`. JS (`assets/js`) a styly (`assets/scss`) se řídí
tímto seznamem; změna atributu nebo třídy = změna na všech třech místech.

Adresy signálů obsahují parametry s prefixem komponenty (`board-ticketId=0`); JS nahradí
`<data-kb-param-prefix>ticketId` (a `memberId` …) skutečnou hodnotou. Pole formulářů a těla
POST jsou bez prefixu.

## Kořeny

| Prvek | Atributy |
|---|---|
| `div.kb.kb-board-root` | `data-kb-board`, `data-kb-board-id`, `data-kb-me` (ID přihlášeného), `data-kb-param-prefix` (např. `board-`), `data-kb-ticket-param` (např. `board-ticket` - otevřený tiket v adrese), `data-kb-signal-open-ticket` (ticketId 0), `data-kb-signal-refresh` (JS přidá `<prefix>ticketId`, když chce obnovit i detail), `data-kb-signal-move-ticket`, `data-kb-signal-move-lane`, `data-kb-signal-toggle-member` (ticketId 0, memberId = já), `data-kb-tasks="1"` jen se zapnutými úkoly |
| `div.kb.kb-board-list-root` | `data-kb-board-list`, `data-kb-signal-refresh` |
| `div.kb-timeline` | `data-kb-timeline`, `data-kb-days`, `data-kb-today` (index dne), `data-kb-range-start` (Y-m-d), `data-kb-signal-dates`, `data-kb-signal-refresh` jen na přehledu |
| `div.modal.fade.kb-ticket-modal` (uvnitř `.kb-board-root`, JS ho přesune do `body`) | `data-kb-ticket-modal`, `data-kb-open="1"` když detail vykreslil server z parametru v adrese; `id="<komponenta>-ticket-modal"` |
| `template` | `data-kb-icon="xmark"` - ikona pro prvky kreslené JS |

## AJAX

| Atribut | Kde | Význam |
|---|---|---|
| `data-kb-ajax` | měnící `a` a `form` | JS pošle POST (odkaz bez těla, formulář s polem `FormData`) a aplikuje odpověď |
| `data-kb-ajax="get"` | `a.kb-card`, odkaz tiketu na ose boardu | GET (otevření detailu) |
| `data-kb-confirm="…"` | měnící odkazy (smazání) | nativní `confirm()` před odesláním |
| `data-kb-submit-on-enter` | `textarea`/`input` názvu, položky, sloupce | Enter odešle, Shift+Enter ne |

Payload odpovědi: `snippets` (id `snippet-<komponenta>-<název>`), `kbTicketModal` (ID / `'close'`), `kbMessages`.
Snippety boardu: `board`, `progress`, `ticketModal` (obsahuje `ticketHeader`, `ticketMain`, `ticketActivity`); seznamu `boards`.
Přetažení (`moveTicket`, `moveLane`) vrací prázdný payload.

## Lišta

- `div.kb-toolbar` > `div.btn-group.kb-view-switch` (odkazy `btn btn-sm btn-outline-secondary`, aktivní `.active`), `div.kb-toolbar-end`
- `span.kb-progress-slot` (snippet `progress`) > `span.kb-progress` (`progress`, `.is-complete`, `span.kb-progress-percent`; tooltip `data-bs-html`)
- `span.kb-members` > `.kb-avatar` …, `span.kb-avatar.kb-avatar-more` (+N)
- `div.form-check.form-switch.kb-mine-filter` > `input[data-kb-mine]` (jen v pohledu nástěnka)

## Board

- `div.kb-board` (snippet `board`) > `div.kb-lanes[data-kb-lanes]`
- `section.kb-lane[data-kb-lane-id]`
  - `header.kb-lane-header` (úchyt přetažení sloupce): `h2.kb-lane-title[data-kb-inline-edit-view="lane-<id>"]`, `form.kb-lane-rename-form[data-kb-inline-edit="lane-<id>"][data-kb-ajax][hidden]` (input `name`), `span.kb-lane-count[data-kb-lane-count][data-kb-inline-edit-view]`, `div.dropdown[data-kb-lane-menu]` > `ul.dropdown-menu.kb-menu` s `button[data-kb-inline-edit-toggle="lane-<id>"]` (Přejmenovat) a `a[data-kb-ajax][data-kb-confirm]` (Smazat sloupec)
  - `div.kb-lane-tickets[data-kb-lane-tickets]` > kartičky
  - `details.kb-lane-add[data-kb-lane-add="<laneId>"]` > `summary`, `form.kb-lane-add-form[data-kb-ajax]` (input `title`), `span.kb-lane-add-actions`, zrušit `button[data-kb-lane-add-cancel]`
- `details.kb-lane-new` (nový sloupec, input `name`)
- Kartička `a.kb-card` (`.is-completed`), `data-kb-ticket-id`, `data-kb-member-ids` (JSON pole ID), `data-kb-ajax="get"`, `draggable="false"`
  - `span.kb-card-labels` > `span.kb-ticket-label.kb-ticket-label-sm(.kb-ticket-label-empty)[data-kb-label-color="#hex"]`
  - `span.kb-card-title` > `span.kb-card-done` (ikona hotovo)
  - `span.kb-card-meta` > `span.kb-card-due` (`.is-complete`, `.is-overdue`, `.is-soon`), `span.kb-card-badge` (`.is-complete`), `span.kb-card-members` > `.kb-avatar.kb-card-avatar`

## Avatar

`img.kb-avatar` (`src`, `alt`) nebo `span.kb-avatar.kb-avatar-initials` (text iniciály, `role="img"` + `aria-label`, u dekorativního `aria-hidden`). Volitelně `tabindex="0"` a tooltip `data-bs-toggle="tooltip"` + `data-bs-title` (čistý text). Další třída podle místa: `kb-card-avatar`, `kb-ticket-meta-avatar`, `kb-ticket-feed-avatar`, `kb-timeline-avatar`; systém v historii `span.kb-avatar.kb-avatar-more` s ikonou.

## Detail tiketu

- `div.kb-ticket-modal-content` (snippet `ticketModal`) > `div.kb-ticket-detail[data-kb-ticket-detail="<id>"]` s `data-kb-upload-url` a `data-kb-mention-candidates` (JSON `[{id, name, avatar|null, initials}]`)
- `div.kb-ticket-detail-topbar` > `div.kb-ticket-detail-topbar-inner` (snippet `ticketHeader`): `button.kb-ticket-lane-button` + `ul.dropdown-menu.kb-menu` (přesun do sloupce, `a.dropdown-item(.active)[data-kb-ajax]` > `span.kb-menu-label`), `div.kb-ticket-detail-topbar-actions` (menu: `button[data-kb-ticket-copy-link]`, smazat tiket; zavřít `data-bs-dismiss="modal"`)
- `div.kb-ticket-detail-body` > `div.kb-ticket-detail-main` (snippet `ticketMain`) a `aside.kb-ticket-detail-side` (snippet `ticketActivity`)
- Název: `div.kb-ticket-title-row(.is-completed)` > `a.kb-ticket-complete[data-kb-ajax][role=checkbox]` > `span.kb-ticket-complete-mark`; `h2.kb-ticket-title[data-kb-inline-edit-toggle="title"][tabindex=0]` (id `<komponenta>-ticket-title`); `form.kb-ticket-title-form[data-kb-inline-edit="title"][hidden]` > `textarea.kb-ticket-title-input[data-kb-submit-on-enter]` (uloží se i odchodem z pole)
- Tlačítka `div.kb-ticket-actions`: rozcestník Přidat (`button.dropdown-item[data-kb-ticket-open-popover="labels|dates|checklist|members"]`, `button[data-kb-ticket-upload]`), popovery `button[data-kb-ticket-popover-toggle="<klíč>"]` + `div.dropdown-menu.kb-ticket-popover[data-kb-ticket-popover="<klíč>"]`; klíče `labels`, `dates`, `checklist`, `members`; `input[type=file][data-kb-ticket-upload-input]` (name `files[]`)
  - uvnitř: `.kb-ticket-popover-title`, `ul.kb-ticket-popover-list`, `li.kb-ticket-popover-label`, `a.kb-ticket-popover-check[data-kb-ajax][role=checkbox]`, `span.kb-ticket-checkbox(.is-checked)`, `span.kb-ticket-label.kb-ticket-label-wide[data-kb-label-color]`, `button[data-kb-label-edit="<labelId|0>"]`, `form.kb-ticket-label-form[data-kb-label-form="<labelId|0>"][data-kb-ajax][hidden]` (`div.kb-ticket-label-colors` > `label.kb-ticket-label-color[data-kb-label-color]` > radio `color`), `form.kb-ticket-popover-form[data-kb-ajax]`, `.kb-ticket-popover-field`, `.kb-ticket-popover-buttons`, termín `input.kb-date-input[type=date]` (`startDate`, `dueDate`, tlačítko `name=remove`), členové `input.kb-ticket-popover-search[data-kb-ticket-member-search]`, `li[data-kb-member-name]`, `span.kb-ticket-popover-name`, `span.kb-ticket-popover-mark`, `p.kb-ticket-popover-empty[data-kb-ticket-member-empty][hidden]`
- `div.kb-ticket-meta` > `div.kb-ticket-meta-item` > `.kb-ticket-meta-label`, `.kb-ticket-meta-value`, `button.kb-ticket-meta-add[data-kb-ticket-open-popover]`, `button.kb-ticket-dates-button[data-kb-ticket-open-popover="dates"]` > `span.kb-ticket-due-status` (`.is-complete`, `.is-overdue`, `.is-soon`)
- Sekce `section.kb-ticket-section` > `header.kb-ticket-section-header` > `h3.kb-section-title`, `div.kb-ticket-section-actions`
- Popis: `div.kb-ticket-text.kb-ticket-description-text[data-kb-inline-edit-view="description"][data-kb-inline-edit-toggle="description"]`, `form.kb-ticket-inline-form[data-kb-inline-edit="description"]` (bez popisu otevřený: `data-kb-inline-edit-open`, bez `hidden`), `div.kb-ticket-inline-buttons`, zrušit `button[data-kb-inline-edit-cancel]`
- Kontrolní seznam `section.kb-ticket-checklist[data-kb-checklist="<id>"]` (JS přidává `.hide-done`): název `h3[data-kb-inline-edit-toggle="checklist-<id>"]` + `form.kb-ticket-checklist-title-form[data-kb-inline-edit="checklist-<id>"]`, `button[data-kb-checklist-hide-done][data-kb-label-hide][data-kb-label-show]`, `div.kb-ticket-checklist-progress` (`span.kb-ticket-checklist-percent`, `progress(.is-complete)`), `ul.kb-ticket-checklist-items` > `li.kb-ticket-checklist-item(.is-done)` > `a.kb-ticket-check[data-kb-ajax]`, `span.kb-ticket-checklist-text[data-kb-inline-edit-toggle="item-<id>"]`, `span.kb-ticket-checklist-assignee[data-kb-inline-edit-view="item-<id>"]`, `form[data-kb-inline-edit="item-<id>"][data-kb-checklist-item-form][data-kb-assignee="<JSON {id, name, avatar, initials} | ''>"]` > `textarea[name=text][data-kb-submit-on-enter]` + `div.kb-mentions[data-kb-assignee-list][hidden]` (JS vloží hidden `assignee`, s úkoly checkbox `assigneeTask`), `a.kb-ticket-checklist-delete[data-kb-ajax]`; přidání `details.kb-ticket-checklist-add[data-kb-checklist-add="<id>"]` > `form[data-kb-ajax][data-kb-checklist-item-form][data-kb-assignee=""]`, zrušit `[data-kb-lane-add-cancel]`
- Přílohy: `ul.kb-ticket-attachments` > `li.kb-ticket-attachment` > `a.kb-ticket-attachment-preview` (`img` / `span.kb-ticket-attachment-ext`), `div.kb-ticket-attachment-info` > `a.kb-ticket-attachment-name`, `span.kb-ticket-attachment-meta`; Stáhnout vše `a[download]` (signál, bez `data-kb-ajax`); stažení přílohy `target=_blank` bez `data-kb-ajax`
- Komentáře: `header.kb-ticket-side-header` > `button[data-kb-ticket-details-toggle][data-kb-label-hide][data-kb-label-show]` (JS přidává `.hide-details` na `.kb-ticket-detail`), `form.kb-ticket-comment-form[data-kb-ticket-comment-form][data-kb-ajax]` > `textarea[name=text]`, `div.kb-mentions.kb-mentions-comment[data-kb-mention-list][hidden]` (JS vloží `mentions[]`, s úkoly `tasks[]`)
- Historie: `ol.kb-ticket-feed` > `li.kb-ticket-feed-item.kb-ticket-feed-comment` / `li.kb-ticket-feed-item.kb-ticket-feed-activity[data-kb-feed-activity]` > `div.kb-ticket-feed-body` (`div.kb-ticket-feed-head`, `time`, `span.kb-ticket-feed-edited`), `div.kb-ticket-comment-text.kb-ticket-text[data-kb-inline-edit-view="comment-<id>"]`, úprava `form[data-kb-inline-edit="comment-<id>"]`, `div.kb-ticket-comment-actions[data-kb-inline-edit-view]` > `button[data-kb-inline-edit-toggle="comment-<id>"]`
- Označení v textu: `span.kb-mention` (TextFormatter)

Úpravy na místě (`data-kb-inline-edit*`) jsou v detailu i v hlavičce sloupce na boardu - JS je obsluhuje v celém `[data-kb-board]`, ne jen v `[data-kb-ticket-detail]`.

## Časová osa

- `div.kb-timeline-toolbar` > `div.btn-group.kb-view-switch` > `button[data-kb-timeline-zoom="days|weeks|months"]`, `button[data-kb-timeline-today]`, `span.kb-timeline-hint`
- `div.kb-timeline-scroll[data-kb-timeline-scroll]` > `div.kb-timeline-grid` > `div.kb-timeline-head` (`div.kb-timeline-side.kb-timeline-corner`, `div.kb-timeline-scale` > `.kb-timeline-months` > `span.kb-timeline-month[data-kb-span]` > `span`, `.kb-timeline-weeks` > `span.kb-timeline-week`, `.kb-timeline-days` > `span.kb-timeline-day(.is-weekend)(.is-today)[data-kb-date]`)
- `div.kb-timeline-body` > `section.kb-timeline-group[data-kb-timeline-group="<klíč>"]` (JS `.is-collapsed`); značky `section.kb-timeline-group.kb-timeline-markers[data-kb-timeline-group="markers"]` s `a|span.kb-timeline-marker[data-kb-timeline-marker][data-kb-start][data-kb-span="1"]` (tooltip čistý text)
  - `div.kb-timeline-row.kb-timeline-group-row` > `div.kb-timeline-side` (`button.kb-timeline-toggle[data-kb-timeline-group-toggle][aria-expanded]`, `.kb-timeline-group-title`, `span.kb-timeline-group-metas` > `span.kb-timeline-group-meta`), `div.kb-timeline-track` > `span.kb-timeline-summary[data-kb-start][data-kb-span][data-kb-progress]`
  - `div.kb-timeline-row(.is-completed)[data-kb-ticket-id][data-kb-member-ids]` > `div.kb-timeline-side` (`a.kb-timeline-ticket` > `span.kb-card-done`, `span.kb-timeline-ticket-title`, `span.kb-timeline-ticket-lane` (přehled); `span.kb-timeline-avatars`), `div.kb-timeline-track` > `a.kb-timeline-bar` (`.is-completed`, `.is-overdue`, `.is-clipped-start`, `.is-clipped-end`, `.has-label`; JS `.is-dragging`, `.is-label-outside`) s `data-kb-timeline-bar="<ticketId>"`, `data-kb-start`, `data-kb-span`, `data-kb-start-date`, `data-kb-due-date`, `data-kb-label-color`, na boardu `data-kb-ajax="get"`, tooltip `data-bs-html="true"` > `span.kb-timeline-handle.is-start|is-end[data-kb-timeline-handle="start|end"]`, `span.kb-timeline-bar-title`, `span.kb-timeline-bar-dates[data-kb-timeline-bar-dates]`
  - `span.kb-timeline-today`
- CSS proměnné, které nastaví JS: `--timeline-days`, `--timeline-today` (kořen osy), `--start`, `--span`, `--progress`, `--label-color`

## Přehled boardů

`div.kb-board-list-content` (snippet `boards`) > `div.kb-board-list` > `a.kb-tile` > `span.kb-tile-name`, `span.kb-tile-meta` (`span.kb-tile-overdue`), `.kb-progress`, `.kb-members`; prázdný `div.kb-empty` > `span.kb-empty-icon`.

## Obecné

- `kb-btn-icon`, `kb-btn-ghost`, `kb-btn-xs` vedle Bootstrap `btn`; menu `ul.dropdown-menu.kb-menu` > `.dropdown-item` > `span.kb-menu-label`; nadpis sekce `.kb-section-title`; tooltip s nadpisem `span.kb-tooltip-title` (všechny tyto třídy může projekt nahradit svými, `kanbadt: classes:`; board nese mapu pro JS v `data-kb-classes`)
- Ikony: `svg.kb-icon.kb-icon-<jméno>` (SvgIcons) nebo `i.kb-icon.fa-regular|fa-solid.fa-<jméno>` (FontAwesomeIcons)
- Popovery mají `data-bs-popper-config` (JSON, `strategy: fixed`)
- Tooltipy: `data-bs-toggle="tooltip"` + `data-bs-title`; HTML jen s `data-bs-html="true"` (postup, pruh osy) - JS je inicializuje v kořeni komponenty

Samostatná lišta (`{control board:toolbar}`): `div.kb-toolbar-contents[data-kb-toolbar]` (`display: contents`) se snippetem `progress`, `.kb-members` a `.kb-mine-filter` (`[data-kb-mine]`).
