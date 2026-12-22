import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { compile } from 'sass';
import { describe, expect, it } from 'vitest';

const root = fileURLToPath(new URL('../../', import.meta.url));

// Zkompilované styly v dist/ jsou v gitu pro projekty bez Sassu - nesmí se rozejít se SCSS
describe('dist', () => {
	it.each([
		['dist/kanbadt.css', 'expanded'],
		['dist/kanbadt.min.css', 'compressed'],
	])('%s odpovídá assets/scss (npm run build)', (file, style) => {
		const expected = compile(root + 'assets/scss/kanbadt.scss', { style }).css;
		expect(readFileSync(root + file, 'utf8').trim()).toBe(expected.trim());
	});

	// Sass ve vlastní vlastnosti (--kb-…: …) funkci nevyhodnotí - bez #{} by v CSS zůstalo kb-var(…),
	// hodnota by byla neplatná a třeba lepkavý sloupec časové osy by zprůhledněl
	it('ve stylech nezůstane nevyhodnocená funkce Sassu', () => {
		const css = compile(root + 'assets/scss/kanbadt.scss').css;
		expect(css).not.toMatch(/kb-var\(|map\.get\(/);
	});
});
