const { test, expect } = require('@playwright/test');
const { signIn, hideTracyBar } = require('./helpers');
const { resetDb, runSqlFile } = require('../db');

const clickable = [
	'button',
	'[role="button"]',
	'summary',
	'select',
	'input[type="submit"]',
	'input[type="file"]',
	'input[type="checkbox"]',
	'input[type="radio"]',
	'label:has(input[type="radio"])',
	'label:has(input[type="checkbox"])',
	'label:has(input[type="file"])',
].join(', ');

async function wrongCursors(page, screen) {
	const found = await page.evaluate((selector) => [...document.querySelectorAll(selector)]
		.filter((element) => {
			const rect = element.getBoundingClientRect();
			const style = getComputedStyle(element);
			return rect.width > 2 && rect.height > 2 && style.visibility !== 'hidden' && !element.matches(':disabled') && !element.closest('#tracy-debug');
		})
		.filter((element) => getComputedStyle(element).cursor !== 'pointer')
		.map((element) => `${element.tagName.toLowerCase()} ${(element.getAttribute('aria-label') ?? element.textContent ?? '').trim().replace(/\s+/g, ' ').slice(0, 40)} (${getComputedStyle(element).cursor})`), clickable);

	return found.map((line) => `${screen}: ${line}`);
}

test('všechny ovládací prvky mají ručičku', async ({ page, browser }) => {
	resetDb();
	runSqlFile('seed-timeline.sql');
	runSqlFile('seed-covers.sql');
	runSqlFile('seed-wishes.sql');
	const wrong = [];

	await hideTracyBar(page);
	await page.goto('/sign/in');
	wrong.push(...await wrongCursors(page, 'přihlášení'));

	await signIn(page);
	await expect(page.getByRole('heading', { name: 'Kdo čte?' })).toBeVisible();
	wrong.push(...await wrongCursors(page, 'výběr profilu'));
	await page.getByRole('button', { name: /^Anton/ }).click();
	await expect(page).toHaveURL(/\/$/);
	wrong.push(...await wrongCursors(page, 'časová osa'));

	await page.getByRole('button', { name: 'Profil' }).click();
	wrong.push(...await wrongCursors(page, 'menu profilu'));
	await page.keyboard.press('Escape');

	await page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('button', { name: 'Přidat knihu' }).click();
	await expect(page.locator('#add-sheet').getByRole('button', { name: 'Napsat ručně' })).toBeVisible();
	wrong.push(...await wrongCursors(page, 'přidat knihu'));
	await page.locator('#add-sheet').getByRole('button', { name: 'Napsat ručně' }).click();
	await expect(page.getByRole('button', { name: 'Uložit knihu' })).toBeVisible();
	wrong.push(...await wrongCursors(page, 'ruční přidání'));

	await page.goto('/book/detail/201');
	wrong.push(...await wrongCursors(page, 'detail'));

	await page.goto('/book/edit/201');
	wrong.push(...await wrongCursors(page, 'úprava'));
	await page.getByRole('button', { name: 'Smazat knihu' }).click();
	await expect(page.getByRole('dialog')).toBeVisible();
	wrong.push(...await wrongCursors(page, 'smazání'));

	await page.goto('/wish');
	wrong.push(...await wrongCursors(page, 'přání'));
	await page.getByRole('button', { name: 'Sdílet' }).click();
	const sheet = page.getByRole('dialog');
	await expect(sheet.getByRole('heading', { name: 'Sdílet přání' })).toBeVisible();
	wrong.push(...await wrongCursors(page, 'sdílení'));
	const link = await sheet.getByLabel('Odkaz').inputValue();

	await page.goto('/stats');
	wrong.push(...await wrongCursors(page, 'statistiky'));

	await page.goto('/import');
	wrong.push(...await wrongCursors(page, 'import'));

	const visitor = await browser.newContext();
	const publicPage = await visitor.newPage();
	await hideTracyBar(publicPage);
	await publicPage.goto(link);
	wrong.push(...await wrongCursors(publicPage, 'veřejné přání'));
	await visitor.close();

	expect(wrong).toEqual([]);
});
