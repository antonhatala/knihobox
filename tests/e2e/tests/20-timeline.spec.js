const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb, runSqlFile } = require('../db');

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-timeline.sql');
	await loginAs(page, 'Anton');
});

const row = (page, id) => page.locator(`[data-book-id="${id}"]`);

test('rok a počet', async ({ page }) => {
	const year = page.locator('[data-year="2026"]');
	await expect(year.getByRole('heading', { name: '2026' })).toBeVisible();
	await expect(year.getByText('2 knihy', { exact: true })).toBeVisible();
	await expect(page.locator('[data-year="2025"]').getByText('6 knih', { exact: true })).toBeVisible();
});

test('přesné datum', async ({ page }) => {
	const saturnin = row(page, 101);
	await expect(saturnin.getByText('LIS', { exact: true })).toBeVisible();
	await expect(saturnin.getByText('12', { exact: true })).toBeVisible();
	await expect(saturnin.getByText('Román', { exact: true })).toBeVisible();
});

test('jen měsíc', async ({ page }) => {
	const zmizela = row(page, 102);
	await expect(zmizela.getByText('ZÁŘ', { exact: true })).toBeVisible();
	await expect(zmizela.locator('.timeline-day')).toHaveCount(0);
});

test('jen rok', async ({ page }) => {
	const ids = await page.locator('[data-year="2025"] [data-book-id]').evaluateAll((els) => els.map((el) => el.dataset.bookId));
	expect(ids.at(-1)).toBe('109');
	await expect(row(page, 109).locator('.timeline-date')).toHaveText('');
});

test('doplňuje se', async ({ page }) => {
	await expect(row(page, 105).getByText('Doplňuje se…')).toBeVisible();
	await expect(row(page, 105).getByText('AI čte obálku')).toBeVisible();
	const manual = row(page, 106);
	await expect(manual.getByText('Malý princ', { exact: true }).first()).toBeVisible();
	await expect(manual.getByText('Antoine de Saint-Exupéry', { exact: true }).first()).toBeVisible();
	await expect(manual.getByText('Doplňuje se…')).toBeVisible();
});

test('nepodařilo se', async ({ page }) => {
	const failed = row(page, 107);
	await expect(failed.getByText('Neznámá kniha')).toBeVisible();
	await expect(failed.getByText('Obálku se nepodařilo přečíst')).toBeVisible();
	await expect(failed.getByRole('link', { name: 'Doplnit' })).toHaveAttribute('href', '/book/edit/107');
	const manual = row(page, 108);
	await expect(manual.getByText('Lovci knih', { exact: true }).first()).toBeVisible();
	await expect(manual.getByText('Bez kategorie')).toBeVisible();
	await expect(manual.getByRole('link', { name: 'Doplnit' })).toHaveAttribute('href', '/book/edit/108');
});

test('nedočteno', async ({ page }) => {
	await expect(row(page, 103).getByText('Nedočteno', { exact: true })).toBeVisible();
	await expect(row(page, 101).getByText('Nedočteno', { exact: true })).toHaveCount(0);
});

test('barva kategorie', async ({ page }) => {
	await expect(row(page, 101).locator('.timeline-dot')).toHaveCSS('background-color', 'rgb(155, 34, 38)');
	await expect(row(page, 108).locator('.timeline-dot')).toHaveCSS('background-color', 'rgb(214, 211, 209)');
});

test('prázdná osa', async ({ page }) => {
	await page.getByRole('button', { name: 'Profil' }).click();
	await page.locator('#profile-menu').getByRole('button', { name: 'Anna' }).click();
	await expect(page.getByText('Zatím žádná kniha')).toBeVisible();
	await expect(page.locator('main').getByRole('button', { name: 'Přidat knihu' })).toBeVisible();
});
