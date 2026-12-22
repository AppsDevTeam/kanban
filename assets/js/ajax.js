import { CLIENT_ID, config } from './config.js';

// AJAX komponent knihovny bez Naja: fetch na signál, odpověď Nette (snippets, redirect, payload)
// aplikuje sama. Odkazy a formuláře s data-kb-ajax zachytí v capture fázi, takže je nezpracuje
// AJAX hostitele (třeba Naja, která dělá ajaxem všechny odkazy).

const hooks = { before: [], success: [], error: [], complete: [], beforeApply: [], updated: [] };

/** Háček životního cyklu požadavku: before, success, error, complete, beforeApply (element snippetu), updated */
export function on(name, listener) {
	hooks[name].push(listener);
}

function emit(name, ...args) {
	hooks[name].forEach((listener) => listener(...args));
}

/**
 * Nahradí obsah snippetů podle odpovědi Nette (`snippets`: id elementu → HTML)
 *
 * @returns {Element[]} překreslené elementy
 */
export function applySnippets(snippets, doc = document) {
	const updated = [];
	Object.entries(snippets ?? {}).forEach(([id, html]) => {
		const element = doc.getElementById(id);
		if (!element) {
			return;
		}
		emit('beforeApply', element);
		element.innerHTML = html;
		updated.push(element);
	});
	return updated;
}

/** Hláška pro uživatele: projekt ji může ukázat sám (preventDefault na kanbadt:message), jinak toast knihovny */
export function showMessage(text, type = 'info') {
	const event = new CustomEvent('kanbadt:message', { cancelable: true, detail: { text, type } });
	if (document.dispatchEvent(event)) {
		showToast(text, type);
	}
}

function showToast(text, type) {
	let container = document.querySelector('.kb-toasts');
	if (!container) {
		container = document.createElement('div');
		container.className = 'kb-toasts';
		container.setAttribute('aria-live', 'polite');
		document.body.append(container);
	}
	const toast = document.createElement('div');
	toast.className = `alert alert-${type} alert-dismissible kb-toast`;
	toast.setAttribute('role', type === 'danger' || type === 'warning' ? 'alert' : 'status');
	toast.textContent = text;
	const close = document.createElement('button');
	close.type = 'button';
	close.className = 'btn-close';
	close.setAttribute('aria-label', 'Zavřít');
	close.addEventListener('click', () => toast.remove());
	toast.append(close);
	container.append(toast);
	if (type === 'success' || type === 'info') {
		setTimeout(() => toast.remove(), 3000);
	}
}

/** Odpověď Nette: přesměrování, snippety, hlášky (kbMessages); vrací payload */
export function handlePayload(payload, element = null) {
	if (payload?.redirect) {
		window.location.href = payload.redirect;
		return payload;
	}
	const updated = applySnippets(payload?.snippets);
	(payload?.kbMessages ?? []).forEach((message) => showMessage(message.text, message.type));
	emit('success', payload ?? {}, element);
	updated.forEach((root) => {
		emit('updated', root);
		document.dispatchEvent(new CustomEvent('kanbadt:updated', { detail: { root } }));
	});
	return payload;
}

/**
 * Požadavek na signál komponenty
 *
 * @param {string} url
 * @param {{method?: string, body?: FormData|URLSearchParams|null, element?: Element|null}} options
 */
export async function request(url, { method = 'GET', body = null, element = null } = {}) {
	emit('before', element);
	try {
		const response = await fetch(url, {
			method,
			body,
			credentials: 'same-origin',
			headers: {
				'X-Requested-With': 'XMLHttpRequest',
				Accept: 'application/json',
				[config.clientIdHeader]: CLIENT_ID,
			},
		});
		if (!response.ok) {
			throw new Error(`HTTP ${response.status}`);
		}
		const type = response.headers.get('Content-Type') ?? '';
		const payload = type.includes('json') ? await response.json() : {};
		return handlePayload(payload, element);
	} catch (error) {
		emit('error', error, element);
		showMessage('Akce se nepovedla. Zkuste to znovu, případně obnovte stránku.', 'danger');
		throw error;
	} finally {
		emit('complete', element);
	}
}

function confirmed(element) {
	const text = element?.closest('[data-kb-confirm]')?.dataset.kbConfirm;
	return !text || window.confirm(text);
}

let installed = false;

export function installAjax() {
	if (installed) {
		return;
	}
	installed = true;

	document.addEventListener('click', (event) => {
		if (event.defaultPrevented || event.button > 0 || event.metaKey || event.ctrlKey || event.shiftKey) {
			return;
		}
		const target = event.target instanceof Element ? event.target : null;
		const confirmable = target?.closest('[data-kb-confirm]');
		// Tlačítko formuláře potvrzuje submit, tady jen odkazy a tlačítka mimo formulář
		if (confirmable && !confirmable.matches('[type="submit"]') && !confirmed(confirmable)) {
			event.preventDefault();
			event.stopImmediatePropagation();
			return;
		}
		const link = target?.closest('a[data-kb-ajax]');
		if (!link) {
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		request(link.href, { method: link.dataset.kbAjax === 'get' ? 'GET' : 'POST', element: link }).catch(() => {});
	}, true);

	document.addEventListener('submit', (event) => {
		const form = event.target;
		if (!(form instanceof HTMLFormElement) || !form.matches('[data-kb-ajax]') || event.defaultPrevented) {
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		if (!confirmed(event.submitter) || !confirmed(form)) {
			return;
		}
		const body = event.submitter ? new FormData(form, event.submitter) : new FormData(form);
		request(form.action, { method: 'POST', body, element: form }).catch(() => {});
	}, true);
}
