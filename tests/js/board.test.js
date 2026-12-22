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
});
