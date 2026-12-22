const { test, expect } = require('@playwright/test');
const { loginAs, switchProfile } = require('./helpers');
const { resetDb, runSqlFile } = require('../db');

const menu = (page) => page.getByRole('navigation', { name: 'Hlavní menu' });

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-wishes.sql');
	await loginAs(page, 'Anton');
	await menu(page).getByRole('link', { name: 'Přání' }).click();
	await expect(page.getByRole('heading', { name: 'Přání', level: 1 })).toBeVisible();
});

test('mřížka přání', async ({ page }) => {
	await expect(page.getByText('3 knihy', { exact: true })).toBeVisible();
	const items = page.locator('.wish-item');
	await expect(items).toHaveCount(3);
	await expect(items.first()).toContainText('Lesní cesty');
	await expect(items.first()).toContainText('Eva Vymyšlená');
	const first = await items.nth(0).boundingBox();
	const third = await items.nth(2).boundingBox();
	expect(Math.abs(first.y - third.y)).toBeLessThan(2);
	await expect(menu(page).getByRole('link', { name: 'Přání' })).toHaveAttribute('aria-current', 'page');
});

test('prázdné a přidání', async ({ page }) => {
	await menu(page).getByRole('button', { name: 'Přidat knihu' }).click();
	await expect(page.locator('#add-sheet').getByRole('radio', { name: 'Přání' })).toBeChecked();
	await page.locator('#add-sheet').getByRole('button', { name: 'Napsat ručně' }).click();
	await expect(page.getByRole('heading', { name: 'Přidat do přání' })).toBeVisible();
	await expect(page.getByText('Kategorie a obálka se doplní samy.')).toBeVisible();
	await expect(page.getByText('Dočteno')).toHaveCount(0);
	await expect(page.getByText('Nedočteno')).toHaveCount(0);
	await page.getByLabel('Název').fill('Nová vymyšlená kniha');
	await page.getByLabel('Autor').fill('Autor Smyšlený');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page).toHaveURL(/\/wish\/?$/);
	await expect(page.locator('.wish-item').first()).toContainText('Nová vymyšlená kniha');
	await expect(page.getByText('4 knihy', { exact: true })).toBeVisible();
});

test('přečteno', async ({ page }) => {
	await page.locator('.wish-item', { hasText: 'Tichá zahrada' }).getByRole('link').click();
	await expect(page.getByRole('link', { name: 'Přání' }).first()).toBeVisible();
	await expect(page.getByText('Dočteno')).toHaveCount(0);
	await expect(menu(page).getByRole('link', { name: 'Přání' })).toHaveAttribute('aria-current', 'page');
	await expect(menu(page).getByRole('link', { name: 'Osa' })).not.toHaveAttribute('aria-current', 'page');
	await page.getByRole('button', { name: 'Přečteno' }).click();
	await expect(page).toHaveURL(/\/$/);
	const row = page.locator('.timeline-row', { hasText: 'Tichá zahrada' });
	await expect(row).toBeVisible();
	await expect(row.getByText('DNES')).toBeVisible();
	await menu(page).getByRole('link', { name: 'Přání' }).click();
	await expect(page.locator('.wish-item')).toHaveCount(2);
});

test('upravit přání', async ({ page }) => {
	await page.locator('.wish-item', { hasText: 'Tichá zahrada' }).getByRole('link').click();
	await page.getByRole('link', { name: 'Upravit' }).click();
	await expect(page.getByText('Dočteno')).toHaveCount(0);
	await expect(page.getByText('Nedočteno')).toHaveCount(0);
	await expect(page.getByRole('button', { name: 'Smazat z přání' })).toBeVisible();
});

test('smazat z přání', async ({ page }) => {
	await page.locator('.wish-item', { hasText: 'Lesní cesty' }).getByRole('link').click();
	await page.getByRole('button', { name: 'Smazat z přání' }).click();
	const dialog = page.getByRole('dialog');
	await expect(dialog.getByRole('heading', { name: 'Smazat z přání Lesní cesty?' })).toBeVisible();
	await dialog.getByRole('button', { name: 'Smazat' }).click();
	await expect(page).toHaveURL(/\/wish\/?$/);
	await expect(page.locator('.wish-item')).toHaveCount(2);
	await expect(page.getByText('Lesní cesty')).toHaveCount(0);
});

test('přečteno jen přes POST', async ({ page }) => {
	const response = await page.request.get('/wish/mark-read/401');
	expect(response.status()).toBeGreaterThanOrEqual(400);
});

test('oddělené profily', async ({ page }) => {
	await switchProfile(page, 'Anna');
	await page.goto('/wish');
	await expect(page.locator('.wish-item')).toHaveCount(0);
	await expect(page.getByText('Zatím žádná kniha')).toBeVisible();
	const response = await page.goto('/book/detail/401');
	expect(response.status()).toBe(404);
});
