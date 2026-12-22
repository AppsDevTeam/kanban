// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';

describe('kanbadt entry', () => {
	it('initializes board roots, label colors, timeline vars and the opened ticket modal', async () => {
		document.body.innerHTML = `
			<div data-kb-board data-kb-board-id="5" data-kb-me="1" data-kb-param-prefix="board-" data-kb-ticket-param="board-ticket"
				data-kb-signal-open-ticket="/b?do=board-openTicket&board-ticketId=0" data-kb-signal-refresh="/b?do=board-refresh">
				<div data-kb-lanes>
					<section data-kb-lane-id="1"><div data-kb-lane-tickets>
						<a class="kb-card" data-kb-ticket-id="9" data-kb-member-ids="[2]" href="#"><span data-kb-label-color="#4BCE97"></span></a>
					</div></section>
				</div>
				<div data-kb-timeline data-kb-days="84" data-kb-today="10" data-kb-range-start="2026-12-07">
					<div data-kb-timeline-scroll></div>
					<a data-kb-timeline-bar="9" data-kb-start="3" data-kb-span="4" href="#"></a>
				</div>
			</div>
			<div class="modal" data-kb-ticket-modal data-kb-open><div class="modal-dialog"><div class="modal-content"><div data-kb-ticket-detail="9"></div></div></div></div>`;
		const errors = [];
		window.addEventListener('error', (event) => errors.push(event.message));
		const api = await import('../../assets/js/kanbadt.js');
		await new Promise((resolve) => setTimeout(resolve, 20));

		expect(errors).toEqual([]);
		expect(typeof api.configure).toBe('function');
		expect(typeof api.actions.toggleMe).toBe('function');
		expect(document.querySelector('[data-kb-label-color]').style.getPropertyValue('--kb-label-color')).toBe('#4BCE97');
		expect(document.querySelector('[data-kb-timeline-bar]').style.getPropertyValue('--kb-span')).toBe('4');
		const modal = document.querySelector('[data-kb-ticket-modal]');
		expect(modal.parentElement).toBe(document.body);
		expect(modal.hasAttribute('data-kb-open')).toBe(false);
	});
});
