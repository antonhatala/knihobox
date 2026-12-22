const { test, expect } = require('@playwright/test');
const { loginAs, switchProfile } = require('./helpers');
const { resetDb, runSqlFile, placePhoto, placeCover } = require('../db');

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-covers.sql');
	placePhoto('anton/e2e00000000000000000000000000201.jpg');
	placePhoto('anton/e2e00000000000000000000000000202.jpg');
	for (const id of [301, 302, 303]) {
		placeCover(`e2e00000000000000000000000000${id}.jpg`);
	}
	await loginAs(page, 'Anton');
});

test('řada obálek', async ({ page }) => {
	await page.goto('/book/edit/201');
	const row = page.locator('.cover-picker');
	for (const label of ['2022', '2008', '1990', 'Moje fotka', 'Vyfotit']) {
		await expect(row.getByText(label, { exact: true })).toBeVisible();
	}
	await expect(row.getByRole('radio', { name: '2022' })).toBeChecked();
	await expect(row.getByRole('radio', { name: 'Moje fotka' })).not.toBeChecked();
	await expect(row.locator('input[type="file"]')).toHaveAttribute('capture', 'environment');
});

test('změna obálky', async ({ page }) => {
	await page.goto('/book/edit/201');
	await page.locator('.cover-picker').getByText('Moje fotka', { exact: true }).click();
	await page.getByRole('button', { name: 'Uložit' }).click();
	await expect(page).toHaveURL(/\/book\/detail\/201$/);
	await expect(page.locator('main img.cover')).toHaveAttribute('src', /^\/photo\/show\/201/);
	await page.goto('/book/edit/201');
	await expect(page.locator('.cover-picker').getByRole('radio', { name: 'Moje fotka' })).toBeChecked();
	await page.locator('.cover-picker').getByText('1990', { exact: true }).click();
	await page.getByRole('button', { name: 'Uložit' }).click();
	const cover = page.locator('main img.cover');
	await expect(cover).toHaveAttribute('src', /^\/cover\/show\/303\?v=e2e00000$/);
	await expect.poll(() => cover.evaluate((el) => el.naturalWidth)).toBeGreaterThan(0);
});

test('cizí obálka vrací 404', async ({ page }) => {
	expect((await page.request.get('/cover/show/301')).status()).toBe(200);
	await switchProfile(page, 'Anna');
	expect((await page.request.get('/cover/show/301')).status()).toBe(404);
});

test('nedostupná obálka', async ({ page }) => {
	await page.goto('/book/detail/202');
	const photo = page.locator('main img.cover');
	await expect(photo).toHaveAttribute('src', /^\/photo\/show\/202/);
	await expect.poll(() => photo.evaluate((el) => el.naturalWidth)).toBeGreaterThan(0);
	await page.goto('/book/detail/203');
	await expect(page.locator('main .cover-generated')).toBeVisible();
	await expect(page.locator('main .cover-generated').getByText('Bez fotky')).toBeVisible();
	await expect(page.locator('main img.cover')).toBeHidden();
});

test('nedostupná obálka na ose', async ({ page }) => {
	const row = page.locator('[data-book-id="203"]');
	await expect(row.locator('.cover-generated')).toBeVisible();
	await expect(row.locator('img.cover')).toBeHidden();
});

test('obálka se drží v cache prohlížeče', async ({ page }) => {
	const response = await page.request.get('/cover/show/301?v=e2e00000');
	expect(response.status()).toBe(200);
	const headers = response.headers();
	expect(headers['cache-control']).toBe('private, max-age=31536000, immutable');
	expect(headers['pragma']).toBeUndefined();
	expect(headers['expires']).toBeUndefined();
	expect(headers['etag']).toBeTruthy();
	const again = await page.request.get('/cover/show/301?v=e2e00000', { headers: { 'If-None-Match': headers['etag'] } });
	expect(again.status()).toBe(304);
});
