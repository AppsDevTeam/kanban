import { describe, expect, it } from 'vitest';
import { dateAt, filterCandidates, formatDate, formatRange, initials, mentionQuery, normalize, parseJson, signalUrl } from '../../assets/js/utils.js';

describe('normalize', () => {
	it('drops diacritics and case', () => {
		expect(normalize('Jiří ŠŤASTNÝ')).toBe('jiri stastny');
	});
});

describe('mentionQuery', () => {
	it('finds the mention being typed before the caret', () => {
		expect(mentionQuery('Ahoj @Ji')).toEqual({ query: 'Ji', start: 5 });
		expect(mentionQuery('@')).toEqual({ query: '', start: 0 });
	});

	it('ignores e-mails, finished mentions and text after the caret', () => {
		expect(mentionQuery('mail@example')).toBeNull();
		expect(mentionQuery('@Jana ')).toBeNull();
		expect(mentionQuery('@Jana Nová', 5)).toEqual({ query: 'Jana', start: 0 });
	});
});

describe('filterCandidates', () => {
	const candidates = [{ id: 1, name: 'Jiří Novák' }, { id: 2, name: 'Jana Svobodová' }, { id: 3, name: 'Petr Nejedlý' }];

	it('matches the start of first or last name without diacritics', () => {
		expect(filterCandidates(candidates, 'ji').map((c) => c.id)).toEqual([1]);
		expect(filterCandidates(candidates, 'n').map((c) => c.id)).toEqual([1, 3]);
		expect(filterCandidates(candidates, 'svob').map((c) => c.id)).toEqual([2]);
		expect(filterCandidates(candidates, '').map((c) => c.id)).toEqual([1, 2, 3]);
	});
});

describe('dates', () => {
	it('counts days of the timeline in UTC, across the DST change', () => {
		expect(dateAt('2026-03-23', 0)).toBe('2026-03-23');
		expect(dateAt('2026-03-23', 7)).toBe('2026-03-30');
		expect(dateAt('2026-12-28', 5)).toBe('2027-01-02');
	});

	it('formats without leading zeros', () => {
		expect(formatDate('2026-01-04')).toBe('4. 1.');
		expect(formatRange('2026-01-04', '2026-01-04')).toBe('4. 1.');
		expect(formatRange('2026-01-04', '2026-02-10')).toBe('4. 1. - 10. 2.');
	});
});

describe('signalUrl', () => {
	it('sets prefixed parameters of the component signal', () => {
		const url = signalUrl('/boards/5?do=board-openTicket&board-ticketId=0', 'board-', { ticketId: 42 }, 'https://example.test/');
		expect(url).toBe('https://example.test/boards/5?do=board-openTicket&board-ticketId=42');
	});

	it('keeps parameters without prefix', () => {
		expect(signalUrl('/x?do=refresh', '', { ticketId: 3 }, 'https://example.test/')).toBe('https://example.test/x?do=refresh&ticketId=3');
	});
});

describe('initials', () => {
	it('takes the first and last word', () => {
		expect(initials('Jiří Novák')).toBe('JN');
		expect(initials('Marie Anna Dvořáková')).toBe('MD');
		expect(initials('čeněk')).toBe('Č');
		expect(initials('  ')).toBe('?');
	});
});

describe('parseJson', () => {
	it('falls back on empty or broken value', () => {
		expect(parseJson('[1,2]', [])).toEqual([1, 2]);
		expect(parseJson('', [])).toEqual([]);
		expect(parseJson('{oops', null)).toBeNull();
	});
});
