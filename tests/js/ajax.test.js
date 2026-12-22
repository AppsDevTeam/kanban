// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { applySnippets, handlePayload, installAjax, on, request } from '../../assets/js/ajax.js';
import { CLIENT_ID, configure } from '../../assets/js/config.js';

function jsonResponse(payload, status = 200) {
	return new Response(JSON.stringify(payload), { status, headers: { 'Content-Type': 'application/json' } });
}

beforeEach(() => {
	document.body.innerHTML = `
		<div id="snippet-board-board"><span>old</span></div>
		<div id="snippet-board-progress">10 %</div>
		<a href="/board?do=board-toggle" data-kb-ajax id="toggle">toggle</a>
		<a href="/board?do=board-open" data-kb-ajax="get" id="open">open</a>
		<a href="/board?do=board-delete" data-kb-ajax data-kb-confirm="Smazat?" id="delete">delete</a>
		<form action="/board?do=board-add" method="post" data-kb-ajax id="form">
			<input name="title" value="Nový tiket">
			<button type="submit" name="remove" value="1" id="remove">Odebrat</button>
		</form>`;
	installAjax();
});

afterEach(() => {
	vi.restoreAllMocks();
	document.querySelectorAll('.kb-toasts').forEach((element) => element.remove());
});

describe('applySnippets', () => {
	it('replaces content of snippets by id and skips unknown ones', () => {
		const updated = applySnippets({ 'snippet-board-board': '<b>new</b>', 'snippet-missing': 'x' });
		expect(updated.map((element) => element.id)).toEqual(['snippet-board-board']);
		expect(document.getElementById('snippet-board-board').innerHTML).toBe('<b>new</b>');
		expect(document.getElementById('snippet-board-progress').textContent).toBe('10 %');
	});

	it('lets listeners clean up the old content first', () => {
		const seen = [];
		on('beforeApply', (element) => seen.push(element.innerHTML));
		applySnippets({ 'snippet-board-progress': '20 %' });
		expect(seen.at(-1)).toBe('10 %');
	});
});

describe('handlePayload', () => {
	it('dispatches kanbadt:updated per snippet and success with payload', () => {
		const roots = [];
		const listener = (event) => roots.push(event.detail.root.id);
		document.addEventListener('kanbadt:updated', listener);
		const payloads = [];
		on('success', (payload) => payloads.push(payload));

		handlePayload({ snippets: { 'snippet-board-board': 'a', 'snippet-board-progress': 'b' }, kbTicketModal: 7 });

		document.removeEventListener('kanbadt:updated', listener);
		expect(roots).toEqual(['snippet-board-board', 'snippet-board-progress']);
		expect(payloads.at(-1).kbTicketModal).toBe(7);
	});

	it('shows messages as toast unless the project handles them', () => {
		handlePayload({ kbMessages: [{ type: 'danger', text: 'Soubor je moc velký.' }] });
		expect(document.querySelector('.kb-toasts .alert-danger').textContent).toContain('Soubor je moc velký.');

		const handled = [];
		const listener = (event) => {
			event.preventDefault();
			handled.push(event.detail);
		};
		document.addEventListener('kanbadt:message', listener);
		handlePayload({ kbMessages: [{ type: 'success', text: 'Uloženo.' }] });
		document.removeEventListener('kanbadt:message', listener);
		expect(handled).toEqual([{ type: 'success', text: 'Uloženo.' }]);
		expect(document.querySelectorAll('.kb-toast')).toHaveLength(1);
	});
});

describe('request', () => {
	it('sends AJAX and client id headers and applies the response', async () => {
		configure({ clientIdHeader: 'X-Test-Client' });
		const fetch = vi.spyOn(globalThis, 'fetch').mockResolvedValue(jsonResponse({ snippets: { 'snippet-board-progress': '50 %' } }));

		await request('/board?do=board-refresh');

		const [, options] = fetch.mock.calls[0];
		expect(options.method).toBe('GET');
		expect(options.headers['X-Requested-With']).toBe('XMLHttpRequest');
		expect(options.headers['X-Test-Client']).toBe(CLIENT_ID);
		expect(document.getElementById('snippet-board-progress').textContent).toBe('50 %');
		configure({ clientIdHeader: 'X-Kanbadt-Client' });
	});

	it('reports a failed request and rejects', async () => {
		vi.spyOn(globalThis, 'fetch').mockResolvedValue(jsonResponse({}, 500));
		await expect(request('/board')).rejects.toThrow('HTTP 500');
		expect(document.querySelector('.kb-toasts .alert-danger')).not.toBeNull();
	});
});

describe('interception', () => {
	it('sends data-kb-ajax links as POST, data-kb-ajax="get" as GET', async () => {
		const fetch = vi.spyOn(globalThis, 'fetch').mockResolvedValue(jsonResponse({}));
		document.getElementById('toggle').click();
		document.getElementById('open').click();
		await Promise.resolve();
		expect(fetch.mock.calls.map(([url, options]) => [new URL(url, 'http://x').search, options.method])).toEqual([
			['?do=board-toggle', 'POST'],
			['?do=board-open', 'GET'],
		]);
	});

	it('asks for confirmation first', () => {
		const fetch = vi.spyOn(globalThis, 'fetch').mockResolvedValue(jsonResponse({}));
		vi.spyOn(window, 'confirm').mockReturnValue(false);
		document.getElementById('delete').click();
		expect(window.confirm).toHaveBeenCalledWith('Smazat?');
		expect(fetch).not.toHaveBeenCalled();
	});

	it('posts forms as FormData including the submitter', async () => {
		const fetch = vi.spyOn(globalThis, 'fetch').mockResolvedValue(jsonResponse({}));
		document.getElementById('remove').click();
		await Promise.resolve();
		const [url, options] = fetch.mock.calls[0];
		expect(url).toContain('do=board-add');
		expect(options.method).toBe('POST');
		expect(options.body.get('title')).toBe('Nový tiket');
		expect(options.body.get('remove')).toBe('1');
	});
});
