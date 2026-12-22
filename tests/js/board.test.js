// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';

describe('board', () => {
	it('dvě inicializace hned po sobě nechají na každém seznamu jedinou instanci SortableJS', async () => {
		document.body.innerHTML = `
			<div data-kb-board data-kb-board-id="1" data-kb-me="1" data-kb-param-prefix="board-">
				<div data-kb-lanes>
					<section data-kb-lane-id="1"><div data-kb-lane-tickets></div></section>
					<section data-kb-lane-id="2"><div data-kb-lane-tickets></div></section>
				</div>
			</div>`;
		const { default: Sortable } = await import('sortablejs');
		const live = new Set();
		const create = Sortable.create.bind(Sortable);
		vi.spyOn(Sortable, 'create').mockImplementation((element, options) => {
			const instance = create(element, options);
			live.add(instance);
			const destroy = instance.destroy.bind(instance);
			instance.destroy = () => {
				live.delete(instance);
				destroy();
			};
			return instance;
		});
		const { initBoard } = await import('../../assets/js/board.js');
		initBoard();
		initBoard();
		await new Promise((resolve) => setTimeout(resolve, 50));

		const elements = [...live].map((instance) => instance.el);
		expect(elements).toHaveLength(3);
		expect(new Set(elements).size).toBe(3);
	});

	it('po překreslení detailu vrátí fokus z body do modalu, aby Esc modal zavřel', async () => {
		document.body.innerHTML = '<div class="modal show" tabindex="-1" data-kb-ticket-modal><button type="button">Akce</button></div>';
		const { keepFocusInModal } = await import('../../assets/js/board.js');
		const modal = document.querySelector('[data-kb-ticket-modal]');
		document.activeElement?.blur();
		keepFocusInModal();
		expect(document.activeElement).toBe(modal);

		const button = modal.querySelector('button');
		button.focus();
		keepFocusInModal();
		expect(document.activeElement).toBe(button);
	});

	it('otevřený detail dá kurzor do komentáře (autofocus), ne do prvního pole', async () => {
		document.body.innerHTML = `
			<div class="modal show" tabindex="-1" data-kb-ticket-modal>
				<div data-kb-ticket-detail="1">
					<textarea name="description"></textarea>
					<textarea name="text" autofocus></textarea>
				</div>
			</div>`;
		const { installBoard } = await import('../../assets/js/board.js');
		installBoard();
		const modal = document.querySelector('[data-kb-ticket-modal]');
		modal.dispatchEvent(new Event('shown.bs.modal', { bubbles: true }));
		expect(document.activeElement).toBe(modal.querySelector('textarea[name="text"]'));
	});

	it('přejmenování sloupce odeslané Enterem se odchodem z pole neodešle podruhé', async () => {
		document.body.innerHTML = `
			<div data-kb-board>
				<form class="kb-lane-rename-form"><input name="name" value="Nový"></form>
			</div>`;
		const { installBoard } = await import('../../assets/js/board.js');
		installBoard();
		const form = document.querySelector('form');
		const input = form.querySelector('input');
		input.dataset.kbOriginal = 'Starý';
		const submits = vi.fn((event) => event.preventDefault());
		form.addEventListener('submit', submits);
		input.focus();
		form.requestSubmit();
		input.blur();
		expect(submits).toHaveBeenCalledTimes(1);
	});

	it('pole přidání tiketu se po odeslání vyprázdní, odeslaná data ale název mají', async () => {
		// jsdom CSS.escape nemá
		globalThis.CSS ??= { escape: (value) => String(value) };
		document.body.innerHTML = `
			<div data-kb-board>
				<details class="kb-lane-add" data-kb-lane-add="1" open>
					<summary>Přidat tiket</summary>
					<form><input type="text" name="title" value="Nový tiket"></form>
				</details>
			</div>`;
		const { installBoard } = await import('../../assets/js/board.js');
		installBoard();
		const form = document.querySelector('form');
		let sent = null;
		form.addEventListener('submit', (event) => {
			event.preventDefault();
			sent = new FormData(form).get('title');
		});
		form.requestSubmit();
		expect(sent).toBe('Nový tiket');
		await new Promise((resolve) => setTimeout(resolve));
		expect(form.querySelector('input').value).toBe('');
	});

	it('otevřený detail z boardu zmizí i s backdropem, když hostitel přejde na stránku bez boardu', async () => {
		document.body.innerHTML = `
			<div class="modal fade show kb-ticket-modal" id="board-ticket-modal" data-kb-ticket-modal></div>
			<div class="modal-backdrop fade show"></div>
			<main><p>Přehled bez boardu</p></main>`;
		document.body.classList.add('modal-open');
		document.body.style.overflow = 'hidden';
		const { initBoard } = await import('../../assets/js/board.js');
		initBoard();
		expect(document.querySelector('[data-kb-ticket-modal]')).toBeNull();
		expect(document.querySelector('.modal-backdrop')).toBeNull();
		expect(document.body.classList.contains('modal-open')).toBe(false);
		expect(document.body.style.overflow).toBe('');
	});

	it('text napsaný během ukládání předchozího tiketu zůstane v poli i po překreslení sloupce', async () => {
		globalThis.CSS ??= { escape: (value) => String(value) };
		const lane = (value) => `
			<details class="kb-lane-add" data-kb-lane-add="7" open>
				<summary>Přidat tiket</summary>
				<form><input type="text" name="title" value="${value}"></form>
			</details>`;
		document.body.innerHTML = `<div data-kb-board data-kb-board-id="1"><div id="snippet-board-board">${lane('Rychlý A')}</div></div>`;
		const { applySnippets } = await import('../../assets/js/ajax.js');
		const { initBoard, installBoard } = await import('../../assets/js/board.js');
		installBoard();
		const form = document.querySelector('form');
		form.addEventListener('submit', (event) => event.preventDefault());
		form.requestSubmit();
		await new Promise((resolve) => setTimeout(resolve));
		form.querySelector('input').value = 'Rychlý B';

		applySnippets({ 'snippet-board-board': lane('') });
		initBoard();
		expect(document.querySelector('.kb-lane-add').open).toBe(true);
		expect(document.querySelector('.kb-lane-add input').value).toBe('Rychlý B');
	});

	it('formulář přidání zůstane otevřený i po dvou rychle odeslaných ticketech', async () => {
		globalThis.CSS ??= { escape: (value) => String(value) };
		// jsdom posun prvku nemá
		Element.prototype.scrollTo ??= () => {};
		const lane = (titles) => `
			<section data-kb-lane-id="9">
				<div data-kb-lane-tickets>${titles.map((title) => `<a class="kb-card" data-kb-ticket-id="${title}">${title}</a>`).join('')}</div>
				<details class="kb-lane-add" data-kb-lane-add="9">
					<summary>Přidat tiket</summary>
					<form action="/board?do=board-addTicket" method="post" data-kb-ajax><input type="text" name="title"></form>
				</details>
			</section>`;
		document.body.innerHTML = `<div data-kb-board data-kb-board-id="2"><div id="snippet-board-board">${lane([])}</div></div>`;
		document.querySelector('.kb-lane-add').open = true;
		const resolvers = [];
		vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise((resolve) => resolvers.push(resolve)));
		const { installAjax, on } = await import('../../assets/js/ajax.js');
		const { initBoard, installBoard } = await import('../../assets/js/board.js');
		installBoard();
		installAjax();
		on('updated', () => setTimeout(initBoard));
		const submit = (title) => {
			const form = document.querySelector('.kb-lane-add form');
			form.querySelector('input').value = title;
			form.requestSubmit();
		};
		submit('A');
		await new Promise((resolve) => setTimeout(resolve));
		submit('B');
		const respond = (index, titles) => resolvers[index](new Response(JSON.stringify({ snippets: { 'snippet-board-board': lane(titles) } }), { headers: { 'Content-Type': 'application/json' } }));
		respond(0, ['A']);
		await new Promise((resolve) => setTimeout(resolve, 20));
		expect(document.querySelector('.kb-lane-add').open).toBe(true);
		respond(1, ['A', 'B']);
		await new Promise((resolve) => setTimeout(resolve, 20));
		expect(document.querySelectorAll('.kb-card')).toHaveLength(2);
		expect(document.querySelector('.kb-lane-add').open).toBe(true);
	});
});
