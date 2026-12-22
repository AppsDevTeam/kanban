import { installAjax, on } from './ajax.js';
import { actions, initBoard, installBoard, refresh, setPolling } from './board.js';
import { CLIENT_ID, configure, onConfigure } from './config.js';
import { initTimelines, installTimeline } from './timeline.js';

// Vstup knihovny v prohlížeči: inicializuje se sama po načtení stránky, po každém překreslení
// snippetů a když hostitel vloží kořen komponenty do stránky (přepnutí stránky AJAXem).

export { actions, CLIENT_ID, configure, refresh };
export { request, showMessage } from './ajax.js';

const ROOTS = '[data-kb-board], [data-kb-board-list], [data-kb-timeline], [data-kb-ticket-modal]';

let initScheduled = false;

/** Inicializace jednou po všech snippetech požadavku (jinak by otevřený popover přepsal další snippet) */
function scheduleInit() {
	if (initScheduled) {
		return;
	}
	initScheduled = true;
	setTimeout(() => {
		initScheduled = false;
		// Chyba boardu (třeba rozbitý modal) nesmí shodit osu a naopak
		[initBoard, initTimelines].forEach((init) => {
			try {
				init();
			} catch (error) {
				console.error(error);
			}
		});
	});
}

function containsRoot(node) {
	return node instanceof Element && (node.matches(ROOTS) || node.querySelector(ROOTS) !== null);
}

function start() {
	// Pořadí posluchačů v capture fázi: osa (potlačení kliku po přetažení), board (otevření
	// detailu, příprava formuláře), nakonec AJAX
	installTimeline();
	installBoard();
	installAjax();
	on('updated', scheduleInit);
	onConfigure((options) => setPolling(options.pollInterval));
	scheduleInit();

	new MutationObserver((mutations) => {
		if (mutations.some((mutation) => [...mutation.addedNodes].some(containsRoot))) {
			scheduleInit();
		}
	}).observe(document.body, { childList: true, subtree: true });
}

if (typeof document !== 'undefined') {
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start, { once: true });
	} else {
		start();
	}
}
