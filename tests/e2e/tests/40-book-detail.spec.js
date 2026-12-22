const { test, expect } = require('@playwright/test');
const { switchProfile, loginAs, pathOf } = require('./helpers');
const { resetDb, runSql, runSqlFile } = require('../db');

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-timeline.sql');
	await loginAs(page, 'Anton');
});

async function openDetail(page, id, title) {
	await page.locator(`[data-book-id="${id}"]`).getByRole('link', { name: title }).click();
	await expect(page).toHaveURL(new RegExp(`/book/detail/${id}$`));
}

test('detail', async ({ page }) => {
	await openDetail(page, 101, 'Saturnin');
	await expect(page.locator('main').getByRole('link', { name: 'Osa' })).toHaveAttribute('href', '/');
	await expect(page.getByRole('link', { name: 'Upravit' })).toHaveAttribute('href', '/book/edit/101');
	await expect(page.getByRole('heading', { name: 'Saturnin' })).toBeVisible();
	await expect(page.locator('main p').filter({ hasText: 'Zdeněk Jirotka' })).toBeVisible();
	const info = page.locator('.info-card');
	await expect(info.getByText('Kategorie')).toBeVisible();
	await expect(info.getByText('Román')).toBeVisible();
	await expect(info.getByText('Dočteno')).toBeVisible();
	await expect(info.getByText('12. listopadu 2026')).toBeVisible();
	await expect(page.getByText('Nedočteno', { exact: true })).toHaveCount(0);
	await expect(page.getByRole('navigation', { name: 'Hlavní menu' })).toBeVisible();
});

test('detail nedočtené', async ({ page }) => {
	await openDetail(page, 103, 'Kafka na pobřeží');
	await expect(page.getByText('Nedočteno', { exact: true })).toBeVisible();
});

test('upravit', async ({ page }) => {
	await openDetail(page, 101, 'Saturnin');
	await page.getByRole('link', { name: 'Upravit' }).click();
	await expect(page.getByRole('heading', { name: 'Upravit knihu' })).toBeVisible();
	await expect(page.getByLabel('Název')).toHaveValue('Saturnin');
	await expect(page.getByRole('radio', { name: 'Román' })).toBeChecked();
	await expect(page.getByText('12. listopadu 2026')).toBeVisible();
	await page.getByLabel('Název').fill('Saturnin se vrací');
	await page.getByText('Fantasy', { exact: true }).click();
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page).toHaveURL(/\/book\/detail\/101$/);
	await expect(page.getByRole('heading', { name: 'Saturnin se vrací' })).toBeVisible();
	await expect(page.locator('.info-card').getByText('Fantasy')).toBeVisible();
});

test('zrušit úpravu', async ({ page }) => {
	await page.goto('/book/edit/101');
	await page.getByLabel('Název').fill('Něco jiného');
	await page.getByRole('link', { name: 'Zrušit' }).click();
	await expect(page.getByRole('heading', { name: 'Saturnin' })).toBeVisible();
});

test('smazat', async ({ page }) => {
	await page.goto('/book/edit/101');
	await page.getByRole('button', { name: 'Smazat knihu' }).click();
	const dialog = page.getByRole('dialog');
	await expect(dialog.getByRole('heading', { name: 'Smazat knihu Saturnin?' })).toBeVisible();
	await dialog.getByRole('button', { name: 'Zrušit' }).click();
	await expect(dialog).toBeHidden();
	await page.getByRole('button', { name: 'Smazat knihu' }).click();
	await page.getByRole('dialog').getByRole('button', { name: 'Smazat', exact: true }).click();
	await expect(page).toHaveURL(/\/$/);
	await expect(page.locator('[data-book-id="101"]')).toHaveCount(0);
	await expect(page.locator('[data-book-id="102"]')).toHaveCount(1);
});

test('doplnit neznámou knihu', async ({ page }) => {
	await page.locator('[data-book-id="107"]').getByRole('link', { name: 'Doplnit' }).click();
	await expect(page).toHaveURL(/\/book\/edit\/107$/);
	await page.getByLabel('Název').fill('Hobit');
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page.getByRole('heading', { name: 'Hobit' })).toBeVisible();
	await page.locator('main').getByRole('link', { name: 'Osa' }).click();
	await expect(page.locator('[data-book-id="107"]').getByText('Doplňuje se…')).toBeVisible();
});

test('cizí kniha', async ({ page }) => {
	await switchProfile(page, 'Anna');
	for (const path of ['/book/detail/101', '/book/edit/101']) {
		const response = await page.goto(path);
		expect(response.status()).toBe(404);
	}
	await page.goto('/');
	const status = await page.evaluate(() => fetch('/book/delete/101', { method: 'POST', redirect: 'manual' }).then((r) => r.status));
	expect(status).toBe(404);
});

test('úprava během doplňování nepřepíše doplněné', async ({ page }) => {
	runSql(`INSERT INTO book (id, profile, list, title, author, category_id, read_on, read_precision, unfinished, status, source, photo_path, cover_source, cover_candidate_id, locked_fields, created_at, updated_at) VALUES (150, 'anton', 'read', 'Maly princ', NULL, NULL, '2026-12-01', 'day', 0, 'pending', 'manual', NULL, 'none', NULL, '[]', '2026-12-01T10:00:00+01:00', '2026-12-01T10:00:00+01:00')`);
	await page.goto('/book/edit/150');
	await expect(page.getByLabel('Název')).toHaveValue('Maly princ');
	runSql(`UPDATE book SET title = 'Malý princ', author = 'Antoine de Saint-Exupéry', category_id = (SELECT id FROM category WHERE slug = 'roman'), status = 'done' WHERE id = 150; DELETE FROM job WHERE book_id = 150`);
	await page.getByLabel('Nedočteno').check({ force: true });
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page).toHaveURL(/\/book\/detail\/150$/);
	await expect(page.getByRole('heading', { name: 'Malý princ' })).toBeVisible();
	await expect(page.getByText('Antoine de Saint-Exupéry').first()).toBeVisible();
	await expect(page.locator('.info-card').getByText('Román')).toBeVisible();
});
