const { test, expect } = require('@playwright/test');
const { switchProfile, loginAs } = require('./helpers');
const { resetDb, runSql, runSqlFile } = require('../db');

const text = 'Kapitola 3: říct si o pomoc.\nZkusit příště.\n\nKapitola 7: příběh s vlakem.';

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-timeline.sql');
	await loginAs(page, 'Anton');
});

async function save(page, id, value) {
	await page.goto(`/book/note/${id}`);
	await page.getByLabel('Poznámka').fill(value);
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page).toHaveURL(new RegExp(`/book/detail/${id}$`));
}

test('přidat, upravit a smazat poznámku', async ({ page }) => {
	await page.goto('/book/detail/101');
	await page.getByRole('link', { name: 'Přidat poznámku' }).click();
	await expect(page).toHaveURL(/\/book\/note\/101$/);
	await expect(page.getByRole('heading', { name: 'Poznámka' })).toBeVisible();
	await page.getByLabel('Poznámka').fill(text);
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page).toHaveURL(/\/book\/detail\/101$/);
	await expect(page.getByRole('heading', { name: 'Poznámka' })).toBeVisible();
	expect(await page.locator('.book-note').innerText()).toBe(text);
	await expect(page.getByRole('link', { name: 'Přidat poznámku' })).toHaveCount(0);

	await page.getByRole('link', { name: 'Upravit poznámku' }).click();
	await expect(page.getByLabel('Poznámka')).toHaveValue(text);
	await page.getByLabel('Poznámka').fill('  \n ');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByRole('link', { name: 'Přidat poznámku' })).toBeVisible();
	await expect(page.locator('.book-note')).toHaveCount(0);
});

test('poznámka u nedočtené a neznámé knihy', async ({ page }) => {
	for (const id of [103, 107]) {
		await save(page, id, 'Dál už mě to nebavilo.');
		await expect(page.locator('.book-note')).toHaveText('Dál už mě to nebavilo.');
	}
	await page.goto('/');
	await expect(page.locator('[data-book-id="107"]').getByRole('link', { name: 'Doplnit' })).toBeVisible();
	await expect(page.getByText('Dál už mě to nebavilo.')).toHaveCount(0);
});

test('zrušit psaní', async ({ page }) => {
	await page.goto('/book/note/101');
	await page.getByLabel('Poznámka').fill('Nic');
	await page.getByRole('link', { name: 'Zrušit' }).click();
	await expect(page.getByRole('link', { name: 'Přidat poznámku' })).toBeVisible();
});

test('úprava knihy poznámku zachová a HTML je jen text', async ({ page }) => {
	await save(page, 101, '<b>tučně</b>');
	await page.goto('/book/edit/101');
	await page.getByLabel('Název').fill('Saturnin se vrací');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.locator('.book-note')).toHaveText('<b>tučně</b>');
});

test('cizí kniha a přání poznámku nemají', async ({ page }) => {
	runSql(`INSERT INTO book (id, profile, list, title, status, source, cover_source, created_at, updated_at) VALUES (160, 'anton', 'wish', 'Vysněná', 'done', 'manual', 'none', '2026-12-01T10:00:00+01:00', '2026-12-01T10:00:00+01:00')`);
	await page.goto('/book/detail/160');
	await expect(page.getByRole('link', { name: 'Přidat poznámku' })).toHaveCount(0);
	expect((await page.goto('/book/note/160')).status()).toBe(404);
	await page.goto('/');
	await switchProfile(page, 'Anna');
	expect((await page.goto('/book/note/101')).status()).toBe(404);
});

test('bez připojení nejde uložit', async ({ page, context }) => {
	await page.goto('/book/note/101');
	await page.getByLabel('Poznámka').fill('Rozepsané');
	await context.setOffline(true);
	await expect(page.getByRole('button', { name: 'Uložit' })).toBeDisabled();
	await context.setOffline(false);
	await expect(page.getByRole('button', { name: 'Uložit' })).toBeEnabled();
	await expect(page.getByLabel('Poznámka')).toHaveValue('Rozepsané');
});
