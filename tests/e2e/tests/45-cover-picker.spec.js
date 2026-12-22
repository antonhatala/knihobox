const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb, runSqlFile, placePhoto } = require('../db');

const jpeg = fs.readFileSync(path.join(__dirname, '../../fixtures/cover.jpg'));

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-covers.sql');
	placePhoto('anton/e2e00000000000000000000000000201.jpg');
	placePhoto('anton/e2e00000000000000000000000000202.jpg');
	await page.route('https://books.google.com/**', (route) => (route.request().url().includes('nonexistent')
		? route.fulfill({ status: 404, body: '' })
		: route.fulfill({ status: 200, contentType: 'image/jpeg', body: jpeg })));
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
	await expect(page.locator('main img.cover')).toHaveAttribute('src', 'https://books.google.com/e2e-cover-1990');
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
