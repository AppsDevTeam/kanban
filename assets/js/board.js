import { Dropdown, Modal, Tooltip } from 'bootstrap';
import { on, request, showMessage } from './ajax.js';
import { config } from './config.js';
import { filterCandidates, initials, mentionQuery, normalize, parseJson, signalUrl, storageGet, storageSet } from './utils.js';

// Board (BoardControl): přetahování tiketů mezi sloupci a sloupců mezi sebou (SortableJS), přidání
// tiketu nebo sloupce inline formulářem a detail tiketu v modalu jako v Trellu. Cíl přetažení jde
// v těle POST na signál moveTicket / moveLane jako index v cílovém seznamu, server přečísluje.

let sortables = [];
let dragging = false;
// Po přetažení prohlížeč pošle klik na tiket pod kurzorem - ten nesmí otevřít detail
let justDragged = false;
// Formulář přidání, ze kterého se právě odesílalo - po překreslení zůstane otevřený na další položku
let reopenAdd = null;
// Text rozepsaný ve formuláři přidání během ukládání předchozí položky (přenese se do překresleného)
let reopenAddText = '';
// Odeslání formulářů přidání, na která se ještě čeká - formulář zůstane otevřený až po poslední odpovědi
let pendingAdds = 0;
// Popover detailu (štítky, členové), ze kterého šla akce - po překreslení se otevře znovu
let reopenPopover = null;
let reopenMemberQuery = '';
// Popover, který se má otevřít, až se načte detail tiketu (zkratka nad tiketem pod myší)
let pendingPopover = null;
let hoveredTicketId = null;
let refreshTimer = null;
let refreshAfterDrag = false;
let mentionMenu = null;

const ADD_SELECTOR = '.kb-lane-add, .kb-lane-new, .kb-ticket-checklist-add';
const OPEN_ADD_SELECTOR = '.kb-lane-add[open], .kb-lane-new[open], .kb-ticket-checklist-add[open]';
// Popovery, které po akci zůstanou otevřené (seznam k odškrtávání)
const STICKY_POPOVERS = ['labels', 'members'];
// Pole, která se uloží i odchodem z pole (název tiketu, přejmenování sloupce)
const INLINE_SAVE_FIELD = '.kb-ticket-title-input, .kb-lane-rename-form input';
const MENTION_FIELD = '[data-kb-ticket-comment-form] textarea, [data-kb-checklist-item-form] textarea';
const TOOLTIP_ROOTS = '[data-kb-board], [data-kb-board-list], [data-kb-timeline], [data-kb-ticket-modal]';

const DRAG_OPTIONS = {
	animation: 150,
	// Vlastní přetahování místo nativního HTML5 - stejné chování v prohlížečích i na dotyku
	forceFallback: true,
	fallbackTolerance: 4,
	// Na dotyku přetažení až po podržení, jinak by board nešel posouvat prstem
	delay: 200,
	delayOnTouchOnly: true,
	ghostClass: 'is-ghost',
	chosenClass: 'is-chosen',
	fallbackClass: 'is-dragged',
	onStart() {
		dragging = true;
	},
};

export function getBoard() {
	return document.querySelector('[data-kb-board]');
}

function getModal() {
	return document.querySelector('[data-kb-ticket-modal]');
}

function getDetail() {
	return getModal()?.querySelector('[data-kb-ticket-detail]') ?? null;
}

/** ID tiketu otevřeného v detailu, null = detail je zavřený */
export function getOpenTicketId() {
	return getModal()?.classList.contains('show') ? getDetail()?.dataset.kbTicketDetail ?? null : null;
}

/** Adresa signálu boardu (data-kb-signal-*) s parametry s prefixem komponenty */
function boardSignal(board, name, params = {}) {
	return signalUrl(board.dataset[name], board.dataset.kbParamPrefix ?? '', params);
}

/** Ikona z <template data-kb-icon> komponenty (vykresluje ji IconRenderer projektu) */
function icon(name) {
	const template = document.querySelector(`template[data-kb-icon="${CSS.escape(name)}"]`);
	return template ? template.content.cloneNode(true) : document.createTextNode('×');
}

function avatar(candidate) {
	if (candidate.avatar) {
		const image = document.createElement('img');
		image.src = candidate.avatar;
		image.alt = '';
		image.className = 'kb-avatar';
		return image;
	}
	const span = document.createElement('span');
	span.className = 'kb-avatar kb-avatar-initials';
	span.setAttribute('aria-hidden', 'true');
	span.textContent = candidate.initials || initials(candidate.name);
	return span;
}

// --- Board -------------------------------------------------------------------------------------

function markDragged() {
	dragging = false;
	justDragged = true;
	setTimeout(() => { justDragged = false; }, 50);
	if (refreshAfterDrag) {
		refreshAfterDrag = false;
		scheduleRefresh();
	}
}

function updateCounts(board) {
	board.querySelectorAll('[data-kb-lane-id]').forEach((lane) => {
		const count = lane.querySelector('[data-kb-lane-count]');
		if (count) {
			count.textContent = String(lane.querySelectorAll('[data-kb-lane-tickets] [data-kb-ticket-id]').length);
		}
	});
}

/** Nepovedený přesun (tiket mezitím smazal kolega, výpadek) - board se načte znovu podle serveru */
function move(board, signal, data) {
	request(boardSignal(board, signal), { method: 'POST', body: new URLSearchParams(data) })
		.catch(() => refreshNow());
}

async function initSortables(board) {
	const { default: Sortable } = await import('sortablejs');
	// Staré instance se ruší až po načtení knihovny: dvě inicializace hned po sobě (načtení stránky
	// a MutationObserver) by jinak obě založily instanci na stejném prvku a sloupec by nešel přetáhnout
	sortables.forEach((sortable) => sortable.destroy());
	sortables = [];
	// Mezitím mohl přijít další požadavek a board překreslit nebo odstranit
	if (!board.isConnected) {
		return;
	}

	board.querySelectorAll('[data-kb-lane-tickets]').forEach((list) => {
		sortables.push(Sortable.create(list, {
			...DRAG_OPTIONS,
			group: 'kb-tickets-' + board.dataset.kbBoardId,
			draggable: '[data-kb-ticket-id]',
			onEnd(event) {
				markDragged();
				if (event.from === event.to && event.oldDraggableIndex === event.newDraggableIndex) {
					return;
				}
				updateCounts(board);
				move(board, 'kbSignalMoveTicket', {
					ticketId: event.item.dataset.kbTicketId,
					laneId: event.to.closest('[data-kb-lane-id]').dataset.kbLaneId,
					position: event.newDraggableIndex,
				});
			},
		}));
	});

	const lanes = board.querySelector('[data-kb-lanes]');
	if (lanes) {
		sortables.push(Sortable.create(lanes, {
			...DRAG_OPTIONS,
			direction: 'horizontal',
			draggable: '[data-kb-lane-id]',
			handle: '.kb-lane-header',
			// Menu a přejmenování v hlavičce sloupce zůstávají klikací
			filter: 'a, button, input, textarea, form, .dropdown-menu',
			preventOnFilter: false,
			onEnd(event) {
				markDragged();
				if (event.oldDraggableIndex === event.newDraggableIndex) {
					return;
				}
				move(board, 'kbSignalMoveLane', {
					laneId: event.item.dataset.kbLaneId,
					position: event.newDraggableIndex,
				});
			},
		}));
	}
}

/** Jen moje tikety - zapamatuje se pro board v prohlížeči */
function applyMineFilter(board) {
	const toggle = document.querySelector('[data-kb-mine]');
	const on = storageGet('kanbadt-mine-' + board.dataset.kbBoardId) === '1';
	if (toggle) {
		toggle.checked = on;
	}
	const me = Number(board.dataset.kbMe);
	board.querySelectorAll('[data-kb-ticket-id][data-kb-member-ids]').forEach((card) => {
		card.hidden = on && !parseJson(card.dataset.kbMemberIds, []).includes(me);
	});
}

function setMineFilter(on) {
	const board = getBoard();
	if (board) {
		storageSet('kanbadt-mine-' + board.dataset.kbBoardId, on ? '1' : null);
		applyMineFilter(board);
	}
}

/** Barva štítku je data - jako CSS proměnná, inline style v šabloně nepíšeme (CSP) */
export function applyLabelColors(root) {
	root.querySelectorAll('[data-kb-label-color]').forEach((element) => {
		element.style.setProperty('--kb-label-color', element.dataset.kbLabelColor);
	});
}

function initTooltips() {
	document.querySelectorAll(TOOLTIP_ROOTS).forEach((root) => {
		root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => Tooltip.getOrCreateInstance(element));
	});
}

/**
 * Modal do body: v obsahu stránky by ho mohl překrýt backdrop (stacking context layoutu hostitele).
 * Snippety se hledají podle ID, takže překreslení funguje i v body. Modal z dřívější stránky
 * (hostitel přepnul stránku AJAXem) se zahodí.
 */
function moveModalToBody() {
	const modals = [...document.querySelectorAll('[data-kb-ticket-modal]')];
	const fresh = modals.find((modal) => modal.parentElement !== document.body);
	if (!fresh) {
		// Stránka bez boardu (hostitel přešel AJAXem jinam) - modal z boardu by tu zůstal i otevřený
		if (!getBoard()) {
			modals.forEach(discardModal);
		}
		return;
	}
	modals.filter((modal) => modal !== fresh).forEach(discardModal);
	document.body.append(fresh);
}

/** Zahodí modal i s backdropem a zámkem posunu stránky, které by po otevřeném modalu zůstaly */
function discardModal(modal) {
	const wasShown = modal.classList.contains('show');
	Modal.getInstance(modal)?.dispose();
	modal.remove();
	if (wasShown && !document.querySelector('.modal.show')) {
		document.querySelectorAll('.modal-backdrop').forEach((backdrop) => backdrop.remove());
		document.body.classList.remove('modal-open');
		document.body.style.removeProperty('overflow');
		document.body.style.removeProperty('padding-right');
	}
}

export function initBoard() {
	const board = getBoard();
	moveModalToBody();
	applyLabelColors(document);
	initTooltips();
	if (!board) {
		sortables.forEach((sortable) => sortable.destroy());
		sortables = [];
		return;
	}
	applyMineFilter(board);
	initSortables(board);
	initTicketDetail();

	const modal = getModal();
	if (modal?.hasAttribute('data-kb-open') && !modal.classList.contains('show')) {
		modal.removeAttribute('data-kb-open');
		Modal.getOrCreateInstance(modal).show();
	}

	if (reopenAdd !== null) {
		const add = document.querySelector(reopenAdd);
		if (pendingAdds === 0) {
			reopenAdd = null;
		}
		const text = reopenAddText;
		reopenAddText = '';
		if (add) {
			add.open = true;
			const field = add.querySelector('input[type="text"], textarea');
			if (field && text !== '') {
				field.value = text;
				field.setSelectionRange(text.length, text.length);
			}
			add.closest('[data-kb-lane-id]')?.querySelector('[data-kb-lane-tickets]')?.scrollTo({ top: 1e6 });
		}
	}
}

// --- Detail tiketu (modal) ---------------------------------------------------------------------

function setTicketInUrl(ticketId) {
	const param = getBoard()?.dataset.kbTicketParam;
	if (!param) {
		return;
	}
	const url = new URL(window.location.href);
	if (ticketId) {
		url.searchParams.set(param, ticketId);
	} else {
		url.searchParams.delete(param);
	}
	window.history.replaceState(window.history.state, document.title, url.toString());
}

function openTicket(ticketId, popover = null) {
	const board = getBoard();
	if (!board) {
		return;
	}
	pendingPopover = popover;
	request(boardSignal(board, 'kbSignalOpenTicket', { ticketId })).catch(() => {});
}

function openPopover(key) {
	const toggle = getDetail()?.querySelector(`[data-kb-ticket-popover-toggle="${CSS.escape(key)}"]`);
	if (toggle) {
		setTimeout(() => Dropdown.getOrCreateInstance(toggle).show());
	}
}

function initTicketDetail() {
	const detail = getDetail();
	if (!detail) {
		return;
	}
	detail.classList.toggle('hide-details', storageGet('kanbadt-feed-details') === 'hide');
	syncToggleLabel(detail.querySelector('[data-kb-ticket-details-toggle]'), detail.classList.contains('hide-details'));
	detail.querySelectorAll('[data-kb-checklist]').forEach((checklist) => {
		checklist.classList.toggle('hide-done', storageGet('kanbadt-checklist-hide-' + checklist.dataset.kbChecklist) === '1');
		syncToggleLabel(checklist.querySelector('[data-kb-checklist-hide-done]'), checklist.classList.contains('hide-done'));
	});
	detail.querySelectorAll('[data-kb-ticket-comment-form]').forEach(renderMentions);
	detail.querySelectorAll('[data-kb-checklist-item-form]').forEach(renderAssignee);
	const memberSearch = detail.querySelector('[data-kb-ticket-member-search]');
	if (memberSearch && reopenMemberQuery) {
		memberSearch.value = reopenMemberQuery;
		filterMembers(memberSearch);
	}
	reopenMemberQuery = '';
	if (reopenPopover) {
		openPopover(reopenPopover);
		reopenPopover = null;
	}
	keepFocusInModal();
}

/**
 * Překreslení snippetu vezme fokus prvku, na kterém byl (tlačítko, položka menu), a ten skončí
 * na body - Esc by pak modal nezavřel, protože Bootstrap ho poslouchá jen na modalu
 */
export function keepFocusInModal() {
	const modal = getModal();
	const active = document.activeElement;
	if (modal?.classList.contains('show') && (active === null || active === document.body)) {
		modal.focus({ preventScroll: true });
	}
}

/** Tlačítko se dvěma popisky (data-kb-label-hide / data-kb-label-show) */
function syncToggleLabel(toggle, hidden) {
	if (toggle) {
		toggle.textContent = hidden ? toggle.dataset.kbLabelShow : toggle.dataset.kbLabelHide;
	}
}

function filterMembers(search) {
	const popover = search.closest('[data-kb-ticket-popover]');
	const query = normalize(search.value.trim());
	let visible = 0;
	popover.querySelectorAll('[data-kb-member-name]').forEach((item) => {
		item.hidden = query !== '' && !normalize(item.dataset.kbMemberName).includes(query);
		visible += item.hidden ? 0 : 1;
	});
	const empty = popover.querySelector('[data-kb-ticket-member-empty]');
	if (empty) {
		empty.hidden = visible > 0;
	}
}

// --- Úpravy na místě (název, popis, položka, seznam, komentář, sloupec) -----------------------------

/** Oblast úprav: detail tiketu, jinak board (přejmenování sloupce) */
function editScope(element) {
	return element.closest('[data-kb-ticket-detail]') ?? element.closest('[data-kb-board]');
}

function inlineParts(scope, key) {
	const escaped = CSS.escape(key);
	return {
		form: scope.querySelector(`[data-kb-inline-edit="${escaped}"]`),
		views: scope.querySelectorAll(`[data-kb-inline-edit-view="${escaped}"], [data-kb-inline-edit-toggle="${escaped}"]`),
	};
}

/** Kolikátý znak textu je pod kliknutím - kurzor v poli pak stojí tam, kam se kliklo; null u tlačítka */
function clickedTextOffset(element, event) {
	if (element.matches('button, a')) {
		return null;
	}
	const caret = document.caretPositionFromPoint?.(event.clientX, event.clientY);
	const range = document.createRange();
	if (caret) {
		range.setEnd(caret.offsetNode, caret.offset);
	} else {
		const legacy = document.caretRangeFromPoint?.(event.clientX, event.clientY);
		if (!legacy) {
			return null;
		}
		range.setEnd(legacy.startContainer, legacy.startOffset);
	}
	if (!element.contains(range.endContainer)) {
		return null;
	}
	range.setStart(element, 0);
	return range.toString().length;
}

function startInlineEdit(scope, key, caretOffset = null) {
	const { form, views } = inlineParts(scope, key);
	if (!form) {
		return;
	}
	views.forEach((view) => { view.hidden = true; });
	form.hidden = false;
	// Nové otevření úpravy (třeba po nepovedeném uložení) smí uložit znovu
	delete form.dataset.kbSubmitted;
	if (form.matches('[data-kb-checklist-item-form]')) {
		form.dataset.kbAssigneeOriginal = form.dataset.kbAssignee ?? '';
	}
	const field = form.querySelector('textarea, input:not([type="hidden"])');
	if (field) {
		field.dataset.kbOriginal = field.value;
		autoGrow(field);
		field.focus();
		const offset = Math.min(caretOffset ?? field.value.length, field.value.length);
		field.setSelectionRange?.(offset, offset);
	}
}

function cancelInlineEdit(form) {
	const scope = form ? editScope(form) : null;
	if (!scope) {
		return;
	}
	const field = form.querySelector('textarea, input:not([type="hidden"])');
	// Pole otevřené pořád (prázdný popis) se jen vyprázdní, schovat ho nejde
	if (form.matches('[data-kb-inline-edit-open]')) {
		field.value = '';
		field.style.height = '';
		field.blur();
		return;
	}
	if (field && field.dataset.kbOriginal !== undefined) {
		field.value = field.dataset.kbOriginal;
	}
	if (form.dataset.kbAssigneeOriginal !== undefined) {
		form.dataset.kbAssignee = form.dataset.kbAssigneeOriginal;
		renderAssignee(form);
	}
	form.hidden = true;
	inlineParts(scope, form.dataset.kbInlineEdit).views.forEach((view) => { view.hidden = false; });
}

// Výška textarey podle obsahu - nastavuje se z JS, inline style v šabloně to není
function autoGrow(field) {
	if (field instanceof HTMLTextAreaElement) {
		field.style.height = 'auto';
		// scrollHeight je bez rámečku, pole má border-box
		field.style.height = field.scrollHeight + field.offsetHeight - field.clientHeight + 'px';
	}
}

// --- Formuláře přidání (tiket, sloupec, položka seznamu) -----------------------------------------

function closeAdd(add) {
	add.open = false;
	add.querySelectorAll('[data-kb-checklist-item-form]').forEach((form) => setAssignee(form, null));
	add.querySelector('summary')?.focus();
}

// --- Označení kolegy v komentáři (@Jméno) a přiřazení položky seznamu (@ v položce) ---------------

/** Členové boardu - jen ti tiket uvidí */
function mentionCandidates(field) {
	return parseJson(field.closest('[data-kb-ticket-detail]')?.dataset.kbMentionCandidates, []);
}

function tasksEnabled() {
	return getBoard()?.dataset.kbTasks === '1';
}

function closeMentionMenu() {
	mentionMenu?.remove();
	mentionMenu = null;
}

function updateMentionMenu(textarea) {
	const typed = mentionQuery(textarea.value, textarea.selectionStart);
	const candidates = typed ? filterCandidates(mentionCandidates(textarea), typed.query) : [];
	if (!candidates.length) {
		closeMentionMenu();
		return;
	}
	if (!mentionMenu) {
		mentionMenu = document.createElement('div');
		mentionMenu.className = 'dropdown-menu show kb-mention-menu';
		mentionMenu.setAttribute('role', 'listbox');
		textarea.insertAdjacentElement('afterend', mentionMenu);
	}
	mentionMenu.replaceChildren(...candidates.slice(0, 8).map((candidate, index) => {
		const option = document.createElement('button');
		option.type = 'button';
		option.className = 'dropdown-item' + (index === 0 ? ' active' : '');
		option.setAttribute('role', 'option');
		option.dataset.kbMentionId = candidate.id;
		option.append(avatar(candidate), document.createTextNode(candidate.name));
		option.addEventListener('mousedown', (event) => {
			// Klik nesmí vzít textarei fokus dřív, než se jméno vloží
			event.preventDefault();
			insertMention(textarea, candidate);
		});
		return option;
	}));
	// Pole na konci dlouhého seznamu - nabídka by zůstala pod okrajem posuvného sloupce
	mentionMenu.scrollIntoView?.({ block: 'nearest' });
}

function handleMentionKey(event) {
	if (!mentionMenu || !event.target.matches(MENTION_FIELD)) {
		return false;
	}
	const options = [...mentionMenu.querySelectorAll('[data-kb-mention-id]')];
	const active = options.findIndex((option) => option.classList.contains('active'));
	if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
		event.preventDefault();
		const next = (active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
		options.forEach((option, index) => option.classList.toggle('active', index === next));
		return true;
	}
	if ((event.key === 'Enter' || event.key === 'Tab') && options[active]) {
		event.preventDefault();
		const id = Number(options[active].dataset.kbMentionId);
		insertMention(event.target, mentionCandidates(event.target).find((candidate) => Number(candidate.id) === id));
		return true;
	}
	if (event.key === 'Escape') {
		event.preventDefault();
		event.stopPropagation();
		closeMentionMenu();
		return true;
	}
	return false;
}

function insertMention(textarea, candidate) {
	const typed = mentionQuery(textarea.value, textarea.selectionStart);
	if (!typed || !candidate) {
		return;
	}
	const form = textarea.form;
	// V položce seznamu jako v Trellu: jméno z textu zmizí a položka patří vybranému
	if (form.matches('[data-kb-checklist-item-form]')) {
		textarea.setRangeText('', typed.start, textarea.selectionStart, 'end');
		closeMentionMenu();
		setAssignee(form, { id: candidate.id, name: candidate.name, avatar: candidate.avatar, initials: candidate.initials });
		textarea.focus();
		return;
	}
	textarea.setRangeText('@' + candidate.name + ' ', typed.start, textarea.selectionStart, 'end');
	closeMentionMenu();
	const mentions = parseJson(form.dataset.kbMentions, []);
	if (!mentions.some((mention) => mention.id === candidate.id)) {
		mentions.push({ id: candidate.id, name: candidate.name, task: false });
		form.dataset.kbMentions = JSON.stringify(mentions);
	}
	renderMentions(form);
	textarea.focus();
}

/** Třída drobného prvku: náhrada projektu (kanbadt: classes, data-kb-classes na boardu), jinak vlastní */
export function hostClass(name) {
	try {
		return JSON.parse(getBoard()?.dataset.kbClasses || '{}')[name] ?? name;
	} catch {
		return name;
	}
}

/**
 * Zaškrtávátko Založit úkol (jen s features tasks, data-kb-tasks na boardu). Pole je uvnitř popisku
 * (.form-check > label > input) - ten tvar kreslí i komponenty projektu, které form-check přebírají.
 */
function taskCheckbox(name, value, checked) {
	const wrapper = document.createElement('div');
	wrapper.className = `form-check ${hostClass('kb-form-check')} kb-mention-task`;
	const label = document.createElement('label');
	label.className = 'form-check-label';
	const checkbox = document.createElement('input');
	checkbox.type = 'checkbox';
	checkbox.className = 'form-check-input';
	checkbox.name = name;
	checkbox.value = value;
	checkbox.checked = checked;
	label.append(checkbox, document.createTextNode('Založit úkol'));
	wrapper.append(label);
	return { wrapper, checkbox };
}

/** Označení pod komentářem; pole mentions[] a tasks[] odejdou s formulářem */
function renderMentions(form) {
	const list = form.querySelector('[data-kb-mention-list]');
	if (!list) {
		return;
	}
	const mentions = parseJson(form.dataset.kbMentions, []);
	list.hidden = mentions.length === 0;
	list.replaceChildren(...mentions.map((mention) => {
		const row = document.createElement('div');
		row.className = 'kb-mention-row';
		const hidden = document.createElement('input');
		hidden.type = 'hidden';
		hidden.name = 'mentions[]';
		hidden.value = mention.id;
		const name = document.createElement('span');
		name.className = 'kb-mention';
		name.textContent = '@' + mention.name;
		row.append(hidden, name);
		if (tasksEnabled()) {
			const { wrapper, checkbox } = taskCheckbox('tasks[]', mention.id, mention.task);
			checkbox.addEventListener('change', () => {
				const current = parseJson(form.dataset.kbMentions, []);
				current.forEach((item) => {
					if (item.id === mention.id) {
						item.task = checkbox.checked;
					}
				});
				form.dataset.kbMentions = JSON.stringify(current);
			});
			row.append(wrapper);
		}
		return row;
	}));
}

/** Označení, jehož jméno autor z textu smazal, se neodešle */
function dropRemovedMentions(form) {
	const text = form.querySelector('textarea').value;
	form.dataset.kbMentions = JSON.stringify(parseJson(form.dataset.kbMentions, []).filter((mention) => text.includes('@' + mention.name)));
	renderMentions(form);
}

function setAssignee(form, assignee) {
	form.dataset.kbAssignee = assignee ? JSON.stringify(assignee) : '';
	renderAssignee(form);
	if (assignee) {
		form.querySelector('[data-kb-assignee-list]')?.scrollIntoView?.({ block: 'nearest' });
	}
}

/** Komu položka patří: avatar a jméno, Založit úkol a zrušení přiřazení; pole assignee a assigneeTask */
function renderAssignee(form) {
	const list = form.querySelector('[data-kb-assignee-list]');
	if (!list) {
		return;
	}
	const assignee = parseJson(form.dataset.kbAssignee, null);
	const hidden = document.createElement('input');
	hidden.type = 'hidden';
	hidden.name = 'assignee';
	hidden.value = assignee?.id ?? '';
	list.hidden = !assignee;
	if (!assignee) {
		list.replaceChildren(hidden);
		return;
	}
	const row = document.createElement('div');
	row.className = 'kb-mention-row';
	const name = document.createElement('span');
	name.className = 'kb-mention';
	name.textContent = assignee.name;
	const remove = document.createElement('button');
	remove.type = 'button';
	remove.className = ['btn', 'kb-btn-icon', 'kb-btn-xs', 'kb-btn-ghost'].map((name) => (name === 'btn' ? name : hostClass(name))).join(' ');
	remove.setAttribute('aria-label', 'Zrušit přiřazení');
	remove.append(icon('xmark'));
	remove.addEventListener('click', () => {
		setAssignee(form, null);
		form.querySelector('textarea')?.focus();
	});
	row.append(hidden, avatar(assignee), name);
	if (tasksEnabled()) {
		row.append(taskCheckbox('assigneeTask', '1', false).wrapper);
	}
	row.append(remove);
	list.replaceChildren(row);
}

// --- Přílohy -----------------------------------------------------------------------------------------

function upload(detail, files) {
	if (!files.length || !detail.dataset.kbUploadUrl) {
		return;
	}
	const data = new FormData();
	[...files].forEach((file) => data.append('files[]', file));
	request(detail.dataset.kbUploadUrl, { method: 'POST', body: data, element: detail }).catch(() => {});
}

// --- Živé změny --------------------------------------------------------------------------------------

/** Rozpracovaná práce v detailu - obnova ho nepřekreslí, jinak by napsaný text zmizel */
function isEditingTicket() {
	const detail = getDetail();
	if (!detail) {
		return false;
	}
	return detail.querySelector('[data-kb-inline-edit]:not([hidden], [data-kb-inline-edit-open]), details[open], .dropdown-menu.show') !== null
		|| [...detail.querySelectorAll('[data-kb-ticket-comment-form] textarea, [data-kb-inline-edit-open] textarea')].some((field) => field.value.trim() !== '');
}

function isBusy(board) {
	return dragging || board.querySelector('.kb-lane-add[open], .kb-lane-new[open], [data-kb-inline-edit]:not([hidden], [data-kb-inline-edit-open]), .kb-timeline.is-dragging') !== null;
}

function refreshNow() {
	const board = getBoard();
	if (board) {
		// Přetahování ani rozepsaný sloupec nebo tiket na boardu nesmí přijít o obsah pod rukou - až potom
		if (isBusy(board)) {
			refreshAfterDrag = true;
			return;
		}
		const ticketId = getOpenTicketId();
		request(boardSignal(board, 'kbSignalRefresh', ticketId && !isEditingTicket() ? { ticketId } : {})).catch(() => {});
	}
	// Přehled boardů (dlaždice nebo časová osa všech boardů)
	document.querySelectorAll('[data-kb-board-list][data-kb-signal-refresh]').forEach((list) => {
		if (list.querySelector('.kb-timeline.is-dragging')) {
			refreshAfterDrag = true;
			return;
		}
		request(list.dataset.kbSignalRefresh).catch(() => {});
	});
}

export function scheduleRefresh() {
	clearTimeout(refreshTimer);
	refreshTimer = setTimeout(refreshNow, 300);
}

/** Živá změna z pushe projektu - board s daným ID (bez ID každý) a přehled boardů */
export function refresh(boardId) {
	const board = getBoard();
	const matches = boardId === undefined || boardId === null || (board && String(boardId) === board.dataset.kbBoardId);
	if (matches || document.querySelector('[data-kb-board-list]')) {
		scheduleRefresh();
	}
}

/** Po přetažení pruhu osy (timeline.js) dožene odloženou obnovu */
export function flushDeferredRefresh() {
	if (refreshAfterDrag) {
		refreshAfterDrag = false;
		scheduleRefresh();
	}
}

let pollTimer = null;

export function setPolling(interval) {
	clearInterval(pollTimer);
	pollTimer = null;
	if (interval > 0) {
		pollTimer = setInterval(() => {
			if (document.visibilityState === 'visible' && document.querySelector('[data-kb-board], [data-kb-board-list]')) {
				refreshNow();
			}
		}, interval);
	}
}

// --- Akce pro klávesové zkratky projektu -----------------------------------------------------------

/** Tiket, kterého se zkratka týká: otevřený v detailu, jinak ten pod myší */
function shortcutTicketId() {
	return getOpenTicketId() ?? (getBoard() ? hoveredTicketId : null);
}

export const actions = {
	toggleMe() {
		const board = getBoard();
		const ticketId = shortcutTicketId();
		if (board && ticketId) {
			request(boardSignal(board, 'kbSignalToggleMember', { ticketId }), { method: 'POST' }).catch(() => {});
		}
	},
	toggleMineFilter() {
		if (getBoard()) {
			setMineFilter(!document.querySelector('[data-kb-mine]')?.checked);
		}
	},
	openPopover(name) {
		const ticketId = shortcutTicketId();
		if (!ticketId) {
			return;
		}
		if (getOpenTicketId()) {
			openPopover(name);
		} else {
			openTicket(ticketId, name);
		}
	},
	/** Je nad čím zkratku spustit (tiket v detailu nebo pod myší) */
	hasTicket() {
		return Boolean(shortcutTicketId());
	},
};

// --- Posluchače ----------------------------------------------------------------------------------

let installed = false;

export function installBoard() {
	if (installed) {
		return;
	}
	installed = true;

	on('before', (element) => {
		const popover = element?.closest?.('[data-kb-ticket-popover]');
		if (popover) {
			reopenPopover = STICKY_POPOVERS.includes(popover.dataset.kbTicketPopover) ? popover.dataset.kbTicketPopover : null;
			reopenMemberQuery = popover.querySelector('[data-kb-ticket-member-search]')?.value ?? '';
		}
	});

	on('error', () => {
		reopenPopover = null;
	});

	on('complete', (element) => {
		if (element?.closest?.(ADD_SELECTOR)) {
			pendingAdds = Math.max(0, pendingAdds - 1);
		}
	});

	// Tooltip nad překreslovaným prvkem by zůstal viset v body. Co uživatel napsal do formuláře
	// přidání, zatímco se ukládala předchozí položka, se přenese do formuláře po překreslení.
	on('beforeApply', (element) => {
		element.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((target) => Tooltip.getInstance(target)?.dispose());
		if (reopenAdd !== null && reopenAddText === '') {
			const field = element.querySelector(reopenAdd)?.querySelector('input[type="text"], textarea');
			reopenAddText = field?.value ?? '';
		}
	});

	// Signál otevřel tiket (openTicket) nebo ho smazal - modal otevřít či zavřít, tiket do adresy
	// (odkaz jde poslat kolegovi, F5 ho otevře znovu)
	on('success', (payload) => {
		const value = payload.kbTicketModal;
		const modal = getModal();
		if (value === undefined || value === null || !modal) {
			return;
		}
		if (value === 'close') {
			Modal.getOrCreateInstance(modal).hide();
			return;
		}
		modal.removeAttribute('data-kb-open');
		Modal.getOrCreateInstance(modal).show();
		setTicketInUrl(value);
		if (pendingPopover) {
			openPopover(pendingPopover);
			pendingPopover = null;
		}
	});

	// Otevřený detail: kurzor do komentáře (autofocus), ne do popisu - Bootstrap modal autofocus sám
	// neřeší a host, který fokusuje první pole, by tím rozbalil tlačítka popisu a posunul obsah
	document.addEventListener('shown.bs.modal', (event) => {
		if (event.target.matches?.('[data-kb-ticket-modal]')) {
			event.target.querySelector('[data-kb-ticket-detail] [autofocus]')?.focus({ preventScroll: true });
		}
	});

	document.addEventListener('hide.bs.modal', (event) => {
		if (event.target.matches?.('[data-kb-ticket-modal]')) {
			setTicketInUrl(null);
			closeMentionMenu();
		}
	});

	document.addEventListener('change', (event) => {
		if (event.target.matches('[data-kb-mine]')) {
			setMineFilter(event.target.checked);
		}
		if (event.target.matches('[data-kb-ticket-upload-input]')) {
			upload(event.target.closest('[data-kb-ticket-detail]'), event.target.files);
			event.target.value = '';
		}
	});

	// Kartička a pruh osy na boardu otevřou detail; po přetažení prohlížeč pošle klik, ten nesmí
	document.addEventListener('click', (event) => {
		const target = event.target instanceof Element ? event.target : null;
		if (!target?.closest('[data-kb-board]')) {
			return;
		}
		if (justDragged) {
			event.preventDefault();
			event.stopImmediatePropagation();
			return;
		}
		if (event.button > 0 || event.metaKey || event.ctrlKey || event.shiftKey) {
			return;
		}
		const opener = target.closest('a.kb-card[data-kb-ticket-id], a[data-kb-timeline-bar], a.kb-timeline-ticket');
		if (opener) {
			event.preventDefault();
			event.stopImmediatePropagation();
			openTicket(opener.dataset.kbTicketId ?? opener.dataset.kbTimelineBar ?? opener.closest('[data-kb-ticket-id]')?.dataset.kbTicketId);
		}
	}, true);

	// Nativní tažení prohlížeče (avatar, vybraný text) pošle pointercancel a SortableJS tah zahodí
	document.addEventListener('dragstart', (event) => {
		const target = event.target instanceof Element ? event.target : event.target.parentElement;
		if (target?.closest('[data-kb-board] [data-kb-lane-tickets] [data-kb-ticket-id]')) {
			event.preventDefault();
		}
	});

	document.addEventListener('mouseover', (event) => {
		const card = event.target.closest?.('[data-kb-board] [data-kb-lane-tickets] [data-kb-ticket-id]');
		hoveredTicketId = card ? card.dataset.kbTicketId : null;
	});

	// Otevřený formulář přidání: kurzor do pole, ostatní formuláře přidání se zavřou.
	// Událost toggle neprobublává, zachytí ji jen posluchač ve fázi capture.
	document.addEventListener('toggle', (event) => {
		const add = event.target;
		if (!(add instanceof HTMLDetailsElement) || !add.matches(ADD_SELECTOR)) {
			return;
		}
		if (!add.open) {
			// Formulář zavřený bez odeslání - odložená obnova proběhne teď
			if (add.matches('.kb-lane-add, .kb-lane-new')) {
				flushDeferredRefresh();
			}
			return;
		}
		document.querySelectorAll(OPEN_ADD_SELECTOR).forEach((other) => {
			if (other !== add) {
				other.open = false;
			}
		});
		add.querySelector('input, textarea')?.focus();
	}, true);

	document.addEventListener('click', (event) => {
		const cancel = event.target.closest?.('[data-kb-lane-add-cancel]');
		if (cancel) {
			closeAdd(cancel.closest('details'));
		}
	});

	// Před odesláním AJAXem (ajax.js je zaregistrovaný až po boardu)
	document.addEventListener('submit', (event) => {
		const form = event.target;
		if (!(form instanceof HTMLFormElement)) {
			return;
		}
		const add = form.closest(ADD_SELECTOR);
		if (add?.matches('.kb-lane-new')) {
			reopenAdd = '.kb-lane-new';
		} else if (add?.matches('.kb-lane-add')) {
			reopenAdd = `[data-kb-lane-add="${CSS.escape(add.dataset.kbLaneAdd)}"]`;
		} else if (add?.matches('.kb-ticket-checklist-add')) {
			reopenAdd = `[data-kb-checklist-add="${CSS.escape(add.dataset.kbChecklistAdd)}"]`;
		} else if (form.closest('[data-kb-ticket-popover="checklist"]')) {
			// Nový kontrolní seznam - rovnou psát první položku
			reopenAdd = '.kb-ticket-checklist:last-of-type .kb-ticket-checklist-add';
		}
		if (form.matches('[data-kb-ticket-comment-form]')) {
			dropRemovedMentions(form);
		}
		// Pole přidání se vyprázdní hned (data už si vzal ajax.js v téže události) - co uživatel
		// napíše před překreslením sloupce, se jinak přilepí k právě odeslanému názvu
		if (add) {
			pendingAdds++;
			const field = form.querySelector('input[type="text"], textarea');
			if (field) {
				setTimeout(() => { field.value = ''; });
			}
		}
	}, true);

	document.addEventListener('click', (event) => {
		const scope = event.target.closest?.('[data-kb-ticket-detail], [data-kb-board]');
		if (!scope) {
			return;
		}
		const detail = event.target.closest('[data-kb-ticket-detail]');

		if (detail) {
			const opener = event.target.closest('[data-kb-ticket-open-popover]');
			if (opener) {
				openPopover(opener.dataset.kbTicketOpenPopover);
				return;
			}

			if (event.target.closest('[data-kb-ticket-upload]')) {
				detail.querySelector('[data-kb-ticket-upload-input]')?.click();
				return;
			}

			if (event.target.closest('[data-kb-ticket-details-toggle]')) {
				detail.classList.toggle('hide-details');
				storageSet('kanbadt-feed-details', detail.classList.contains('hide-details') ? 'hide' : null);
				syncToggleLabel(detail.querySelector('[data-kb-ticket-details-toggle]'), detail.classList.contains('hide-details'));
				return;
			}

			const hideDone = event.target.closest('[data-kb-checklist-hide-done]');
			if (hideDone) {
				const checklist = hideDone.closest('[data-kb-checklist]');
				checklist.classList.toggle('hide-done');
				storageSet('kanbadt-checklist-hide-' + checklist.dataset.kbChecklist, checklist.classList.contains('hide-done') ? '1' : null);
				syncToggleLabel(hideDone, checklist.classList.contains('hide-done'));
				return;
			}

			const labelEdit = event.target.closest('[data-kb-label-edit]');
			if (labelEdit) {
				const popover = labelEdit.closest('[data-kb-ticket-popover]');
				popover.querySelectorAll('[data-kb-label-form]').forEach((form) => {
					form.hidden = form.dataset.kbLabelForm !== labelEdit.dataset.kbLabelEdit || !form.hidden;
				});
				popover.querySelector(`[data-kb-label-form="${CSS.escape(labelEdit.dataset.kbLabelEdit)}"]:not([hidden]) input[name="name"]`)?.focus();
				return;
			}

			if (event.target.closest('[data-kb-ticket-copy-link]')) {
				const param = getBoard()?.dataset.kbTicketParam ?? 'ticket';
				const url = new URL(window.location.href);
				url.searchParams.set(param, detail.dataset.kbTicketDetail);
				navigator.clipboard?.writeText(url.toString())
					.then(() => showMessage('Odkaz na tiket je zkopírovaný.', 'success'))
					.catch(() => {});
				return;
			}
		}

		const toggle = event.target.closest('[data-kb-inline-edit-toggle]');
		if (toggle && !event.target.closest('a')) {
			startInlineEdit(editScope(toggle), toggle.dataset.kbInlineEditToggle, clickedTextOffset(toggle, event));
			return;
		}

		const cancel = event.target.closest('[data-kb-inline-edit-cancel]');
		if (cancel) {
			cancelInlineEdit(cancel.closest('[data-kb-inline-edit]'));
		}
	});

	document.addEventListener('shown.bs.dropdown', (event) => {
		// Otevřený popover členů - rovnou psát do hledání
		if (event.target.matches?.('[data-kb-ticket-popover-toggle="members"]')) {
			event.target.parentElement.querySelector('[data-kb-ticket-member-search]')?.focus();
		}
	});

	document.addEventListener('input', (event) => {
		if (event.target.matches?.('[data-kb-ticket-detail] textarea, [data-kb-board] textarea')) {
			autoGrow(event.target);
		}
		if (event.target.matches?.(MENTION_FIELD)) {
			updateMentionMenu(event.target);
		}
		if (event.target.matches?.('[data-kb-ticket-member-search]')) {
			filterMembers(event.target);
		}
	});

	document.addEventListener('keydown', (event) => {
		const field = event.target;
		if (!(field instanceof HTMLElement) || !field.closest('[data-kb-ticket-detail], [data-kb-board]')) {
			return;
		}
		if (handleMentionKey(event)) {
			return;
		}
		// Enter v hledání členů přepne prvního nalezeného
		if (event.key === 'Enter' && field.matches('[data-kb-ticket-member-search]')) {
			event.preventDefault();
			field.closest('[data-kb-ticket-popover]').querySelector('[data-kb-member-name]:not([hidden]) a, [data-kb-member-name]:not([hidden]) button')?.click();
			return;
		}
		// Enter na názvu nebo položce uloží (nový řádek tam nepatří), Shift+Enter ne
		if (event.key === 'Enter' && !event.shiftKey && field.matches('[data-kb-submit-on-enter]')) {
			event.preventDefault();
			if (field.value.trim() !== '') {
				field.form.requestSubmit();
			}
			return;
		}
		// Klávesnicí na nadpis nebo položku - Enter otevře úpravu
		if (event.key === 'Enter' && field.matches('[data-kb-inline-edit-toggle][tabindex]')) {
			event.preventDefault();
			startInlineEdit(editScope(field), field.dataset.kbInlineEditToggle);
			return;
		}
		// Esc v rozpracované úpravě ji zruší a modal nezavře
		if (event.key === 'Escape') {
			const form = field.closest('[data-kb-inline-edit]');
			const add = field.closest(ADD_SELECTOR);
			if (form || add) {
				event.preventDefault();
				event.stopPropagation();
				if (form) {
					cancelInlineEdit(form);
				} else {
					closeAdd(add);
				}
			}
		}
	}, true);

	document.addEventListener('submit', (event) => {
		if (event.target.querySelector?.(INLINE_SAVE_FIELD)) {
			event.target.dataset.kbSubmitted = '1';
		}
	}, true);

	document.addEventListener('focusout', (event) => {
		const field = event.target;
		if (field.matches?.(MENTION_FIELD)) {
			setTimeout(closeMentionMenu, 150);
		}
		// Název tiketu a sloupce se uloží i odchodem z pole, jako v Trellu. Jednou: po Enter pole zmizí
		// s překreslením a odchod z něj by poslal stejnou změnu znovu (druhé překreslení zavře, co je otevřené)
		if (!field.matches?.(INLINE_SAVE_FIELD) || !field.isConnected || field.form.hidden || field.form.dataset.kbSubmitted) {
			return;
		}
		if (field.value.trim() !== '' && field.value !== field.dataset.kbOriginal) {
			field.form.requestSubmit();
		} else {
			cancelInlineEdit(field.closest('[data-kb-inline-edit]'));
		}
	});

	// Soubor přetažený z počítače na detail tiketu se přiloží (jako v Trellu)
	document.addEventListener('dragover', (event) => {
		if (event.target.closest?.('[data-kb-ticket-detail]') && event.dataTransfer?.types.includes('Files')) {
			event.preventDefault();
		}
	});

	document.addEventListener('drop', (event) => {
		const detail = event.target.closest?.('[data-kb-ticket-detail]');
		if (detail && event.dataTransfer?.files.length) {
			event.preventDefault();
			upload(detail, event.dataTransfer.files);
		}
	});

	setPolling(config.pollInterval);
}
