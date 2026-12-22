import { Tooltip } from 'bootstrap';
import { request } from './ajax.js';
import { flushDeferredRefresh, scheduleRefresh } from './board.js';
import { dateAt, formatRange, parseJson, storageGet, storageSet } from './utils.js';

// Časová osa (Ganttův diagram): na boardu tikety po sloupcích, na přehledu po boardech. Pozice pruhů
// jsou ve dnech v data atributech, tady se z nich stanou CSS proměnné (--kb-start, --kb-span; šířku
// dne dává měřítko třídou zoom-*). Přetažení pruhu nebo jeho okraje pošle nové datum POST na signál
// timelineDates a server osu překreslí. Měřítko a sbalené skupiny si pamatuje prohlížeč, posun
// osy drží modul přes překreslení snippetu.

const ZOOMS = ['days', 'weeks', 'months'];
const ZOOM_KEY = 'kanbadt-timeline-zoom';
const COLLAPSED_KEY = 'kanbadt-timeline-collapsed';
// Pohyb myši, od kterého je to přetažení, ne klik na pruh (otevření tiketu)
const DRAG_THRESHOLD = 4;

let drag = null;
let suppressClick = false;
let scrollState = null;

function currentZoom() {
	const zoom = storageGet(ZOOM_KEY);
	return ZOOMS.includes(zoom) ? zoom : 'weeks';
}

function collapsedGroups() {
	return new Set(parseJson(storageGet(COLLAPSED_KEY), []));
}

function dayWidth(timeline) {
	return parseFloat(getComputedStyle(timeline).getPropertyValue('--kb-day-width')) || 16;
}

function sideWidth(timeline) {
	return timeline.querySelector('.kb-timeline-corner')?.offsetWidth ?? 0;
}

function applyVars(timeline) {
	timeline.style.setProperty('--kb-timeline-days', timeline.dataset.kbDays);
	timeline.style.setProperty('--kb-timeline-today', timeline.dataset.kbToday);
	timeline.querySelectorAll('[data-kb-start]').forEach((element) => element.style.setProperty('--kb-start', element.dataset.kbStart));
	timeline.querySelectorAll('[data-kb-span]').forEach((element) => element.style.setProperty('--kb-span', element.dataset.kbSpan));
	timeline.querySelectorAll('[data-kb-progress]').forEach((element) => element.style.setProperty('--kb-progress', element.dataset.kbProgress + '%'));
	timeline.querySelectorAll('[data-kb-label-color]').forEach((element) => element.style.setProperty('--kb-label-color', element.dataset.kbLabelColor));
}

function applyZoom(timeline, zoom) {
	ZOOMS.forEach((value) => timeline.classList.toggle('zoom-' + value, value === zoom));
	timeline.querySelectorAll('[data-kb-timeline-zoom]').forEach((button) => {
		const active = button.dataset.kbTimelineZoom === zoom;
		button.classList.toggle('active', active);
		button.setAttribute('aria-pressed', String(active));
	});
	// Okrajový měsíc s pár dny by ukázal jen první písmeno názvu
	timeline.querySelectorAll('.kb-timeline-month').forEach((month) => {
		month.classList.toggle('is-cramped', (month.firstElementChild?.offsetWidth ?? 0) > month.clientWidth);
	});
	// Název, který se do krátkého pruhu nevejde, jde vedle pruhu (pruh oříznutý zleva ho drží u kraje)
	timeline.querySelectorAll('.kb-timeline-bar:not(.is-clipped-start)').forEach((bar) => {
		bar.classList.remove('is-label-outside');
		const title = bar.querySelector('.kb-timeline-bar-title');
		bar.classList.toggle('is-label-outside', Boolean(title) && title.scrollWidth > title.clientWidth);
	});
}

function applyCollapsed(timeline) {
	const collapsed = collapsedGroups();
	timeline.querySelectorAll('[data-kb-timeline-group]').forEach((group) => {
		const isCollapsed = collapsed.has(group.dataset.kbTimelineGroup);
		group.classList.toggle('is-collapsed', isCollapsed);
		group.querySelector('[data-kb-timeline-group-toggle]')?.setAttribute('aria-expanded', String(!isCollapsed));
	});
}

/** Dnešek zhruba do třetiny viditelné části osy */
function scrollToToday(timeline, behavior = 'auto') {
	const scroll = timeline.querySelector('[data-kb-timeline-scroll]');
	const visible = scroll.clientWidth - sideWidth(timeline);
	scroll.scrollTo?.({ left: Math.max(0, Number(timeline.dataset.kbToday) * dayWidth(timeline) - visible / 3), behavior });
}

export function initTimelines() {
	document.querySelectorAll('[data-kb-timeline]').forEach((timeline) => {
		applyVars(timeline);
		applyZoom(timeline, currentZoom());
		applyCollapsed(timeline);

		const scroll = timeline.querySelector('[data-kb-timeline-scroll]');
		if (!scroll) {
			return;
		}
		if (scrollState && scrollState.path === window.location.pathname && scrollState.zoom === currentZoom()) {
			scroll.scrollLeft = scrollState.left;
			scroll.scrollTop = scrollState.top;
		} else {
			scrollToToday(timeline);
		}
	});
}

/** Obnova podle serveru po nepovedeném přetažení: board nebo přehled boardů */
function refreshTimeline(timeline) {
	const url = timeline.dataset.kbSignalRefresh ?? timeline.closest('[data-kb-board-list]')?.dataset.kbSignalRefresh;
	if (url) {
		request(url).catch(() => {});
	} else {
		scheduleRefresh();
	}
}

function endDrag(cancelled) {
	const current = drag;
	drag = null;
	if (!current?.moved) {
		return;
	}
	current.bar.classList.remove('is-dragging');
	current.timeline.classList.remove('is-dragging');
	// Prohlížeč po puštění pošle na pruh klik - ten nesmí otevřít tiket
	suppressClick = true;
	setTimeout(() => { suppressClick = false; });

	const unchanged = current.newStart === current.start && current.newSpan === current.span;
	if (cancelled || unchanged) {
		current.bar.style.setProperty('--kb-start', current.start);
		current.bar.style.setProperty('--kb-span', current.span);
		flushDeferredRefresh();
		return;
	}

	// Posun zachová, které datum tiket má (jen termín zůstane jen termínem), okraj nastaví obě
	const { bar, timeline } = current;
	const rangeStart = timeline.dataset.kbRangeStart;
	const from = dateAt(rangeStart, current.newStart);
	const to = dateAt(rangeStart, current.newStart + current.newSpan - 1);
	const move = current.mode === 'move';
	const body = new URLSearchParams({
		ticketId: bar.dataset.kbTimelineBar,
		startDate: !move || bar.dataset.kbStartDate ? from : '',
		dueDate: !move || bar.dataset.kbDueDate ? to : '',
	});
	request(timeline.dataset.kbSignalDates, { method: 'POST', body })
		.catch(() => refreshTimeline(timeline))
		.finally(flushDeferredRefresh);
}

let installed = false;

export function installTimeline() {
	if (installed) {
		return;
	}
	installed = true;

	// Událost scroll neprobublává - zachytí ji jen posluchač ve fázi capture
	document.addEventListener('scroll', (event) => {
		if (event.target instanceof Element && event.target.matches('[data-kb-timeline-scroll]')) {
			scrollState = { path: window.location.pathname, zoom: currentZoom(), left: event.target.scrollLeft, top: event.target.scrollTop };
		}
	}, true);

	document.addEventListener('click', (event) => {
		const target = event.target instanceof Element ? event.target : null;
		if (!target) {
			return;
		}
		if (suppressClick && target.closest('[data-kb-timeline-bar]')) {
			event.preventDefault();
			event.stopImmediatePropagation();
			suppressClick = false;
			return;
		}

		const timeline = target.closest('[data-kb-timeline]');
		if (!timeline) {
			return;
		}
		const zoomButton = target.closest('[data-kb-timeline-zoom]');
		if (zoomButton) {
			// Střed viditelné části zůstane na stejném dni
			const scroll = timeline.querySelector('[data-kb-timeline-scroll]');
			const visible = scroll.clientWidth - sideWidth(timeline);
			const centerDay = (scroll.scrollLeft + visible / 2) / dayWidth(timeline);
			storageSet(ZOOM_KEY, zoomButton.dataset.kbTimelineZoom);
			applyZoom(timeline, zoomButton.dataset.kbTimelineZoom);
			scroll.scrollLeft = Math.max(0, centerDay * dayWidth(timeline) - visible / 2);
			return;
		}
		if (target.closest('[data-kb-timeline-today]')) {
			scrollToToday(timeline, 'smooth');
			return;
		}
		const toggle = target.closest('[data-kb-timeline-group-toggle]');
		if (toggle) {
			const key = toggle.closest('[data-kb-timeline-group]').dataset.kbTimelineGroup;
			const collapsed = collapsedGroups();
			if (collapsed.has(key)) {
				collapsed.delete(key);
			} else {
				collapsed.add(key);
			}
			storageSet(COLLAPSED_KEY, JSON.stringify([...collapsed]));
			applyCollapsed(timeline);
		}
	}, true);

	// Přetažení pruhu (posun celého pruhu, okraj = začátek nebo termín)
	document.addEventListener('pointerdown', (event) => {
		const bar = event.target.closest?.('[data-kb-timeline-bar]');
		if (!bar || event.button !== 0) {
			return;
		}
		const timeline = bar.closest('[data-kb-timeline]');
		if (!timeline?.dataset.kbSignalDates) {
			return;
		}
		drag = {
			bar,
			timeline,
			mode: event.target.closest('[data-kb-timeline-handle]')?.dataset.kbTimelineHandle ?? 'move',
			pointerX: event.clientX,
			start: Number(bar.dataset.kbStart),
			span: Number(bar.dataset.kbSpan),
			newStart: Number(bar.dataset.kbStart),
			newSpan: Number(bar.dataset.kbSpan),
			dayWidth: dayWidth(timeline),
			moved: false,
		};
		bar.setPointerCapture?.(event.pointerId);
		// Bez toho by prohlížeč začal vybírat text nebo táhnout odkaz
		event.preventDefault();
	});

	document.addEventListener('pointermove', (event) => {
		if (!drag) {
			return;
		}
		const dx = event.clientX - drag.pointerX;
		if (!drag.moved) {
			if (Math.abs(dx) < DRAG_THRESHOLD) {
				return;
			}
			drag.moved = true;
			Tooltip.getInstance(drag.bar)?.hide();
			drag.bar.classList.add('is-dragging');
			drag.timeline.classList.add('is-dragging');
		}

		const days = Number(drag.timeline.dataset.kbDays);
		const delta = Math.round(dx / drag.dayWidth);
		const end = drag.start + drag.span - 1;
		let start = drag.start;
		let last = end;
		if (drag.mode === 'move') {
			const shift = Math.max(-drag.start, Math.min(delta, days - 1 - end));
			start += shift;
			last += shift;
		} else if (drag.mode === 'start') {
			start = Math.max(0, Math.min(drag.start + delta, end));
		} else {
			last = Math.min(days - 1, Math.max(end + delta, drag.start));
		}
		drag.newStart = start;
		drag.newSpan = last - start + 1;
		drag.bar.style.setProperty('--kb-start', start);
		drag.bar.style.setProperty('--kb-span', drag.newSpan);

		const rangeStart = drag.timeline.dataset.kbRangeStart;
		const dates = drag.bar.querySelector('[data-kb-timeline-bar-dates]');
		if (dates) {
			dates.textContent = formatRange(dateAt(rangeStart, start), dateAt(rangeStart, last));
		}
	});

	document.addEventListener('pointerup', () => endDrag(false));
	document.addEventListener('pointercancel', () => endDrag(true));
}
