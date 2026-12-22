// Čisté pomocné funkce bez DOM stránky - testuje je tests/js/utils.test.js

/** Text bez diakritiky a velkých písmen - hledání jmen („jiri“ najde „Jiří“) */
export function normalize(text) {
	return String(text).normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('cs');
}

/**
 * Rozepsané „@jmé“ před kurzorem, null = kurzor v označení není
 *
 * @returns {{query: string, start: number}|null} start = index zavináče
 */
export function mentionQuery(value, caret = value.length) {
	const before = value.slice(0, caret);
	const match = /(?:^|\s)@([^\s@]{0,30})$/u.exec(before);
	return match ? { query: match[1], start: before.length - match[1].length - 1 } : null;
}

/** Kandidáti označení, jejichž jméno nebo příjmení začíná rozepsaným textem */
export function filterCandidates(candidates, query) {
	const normalized = normalize(query);
	return candidates.filter((candidate) => normalize(candidate.name).split(/\s+/).some((part) => part.startsWith(normalized)));
}

/** Den osy (index od začátku) jako RRRR-MM-DD - počítá se v UTC, ať den neposune letní čas */
export function dateAt(rangeStart, index) {
	const [year, month, day] = rangeStart.split('-').map(Number);
	return new Date(Date.UTC(year, month - 1, day + index)).toISOString().slice(0, 10);
}

/** RRRR-MM-DD jako „4. 11.“ */
export function formatDate(iso) {
	const [, month, day] = iso.split('-').map(Number);
	return `${day}. ${month}.`;
}

/** „4. 11.“ nebo „4. 11. - 9. 11.“ */
export function formatRange(from, to) {
	return from === to ? formatDate(from) : `${formatDate(from)} - ${formatDate(to)}`;
}

/**
 * Adresa signálu komponenty s doplněnými parametry. Parametry signálu jsou v adrese s prefixem
 * komponenty (`board-ticketId`), prefix dává kořen v data-kb-param-prefix.
 */
export function signalUrl(template, prefix = '', params = {}, base = globalThis.location?.href) {
	const url = new URL(template, base);
	Object.entries(params).forEach(([name, value]) => url.searchParams.set(prefix + name, String(value)));
	return url.toString();
}

/** Iniciály pro avatar bez obrázku: první písmeno prvního a posledního slova */
export function initials(name) {
	const parts = String(name).trim().split(/\s+/).filter(Boolean);
	if (parts.length === 0) {
		return '?';
	}
	const first = parts[0][0];
	const last = parts.length > 1 ? parts[parts.length - 1][0] : '';
	return (first + last).toLocaleUpperCase('cs');
}

export function storageGet(key) {
	try {
		return window.localStorage.getItem(key);
	} catch {
		return null;
	}
}

/** null = smazat; soukromé okno nebo zakázané úložiště volbu jen nezapamatuje */
export function storageSet(key, value) {
	try {
		if (value === null) {
			window.localStorage.removeItem(key);
		} else {
			window.localStorage.setItem(key, value);
		}
	} catch {
		// úložiště nejde použít
	}
}

export function parseJson(value, fallback) {
	if (!value) {
		return fallback;
	}
	try {
		return JSON.parse(value);
	} catch {
		return fallback;
	}
}
