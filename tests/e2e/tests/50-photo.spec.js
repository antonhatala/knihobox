const path = require('path');
const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb } = require('../db');

const cover = path.join(__dirname, '../../fixtures/cover.jpg');
const pdf = path.join(__dirname, '../../fixtures/not-a-photo.pdf');

test.beforeEach(async ({ page }) => {
	resetDb();
	await loginAs(page, 'Anton');
	await page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('button', { name: 'Přidat knihu' }).click();
});

function galleryInput(page) {
	return page.locator('#add-sheet label', { hasText: 'Vybrat z galerie' }).locator('input[type="file"]');
}

test('nahrání z galerie', async ({ page }) => {
	await galleryInput(page).setInputFiles(cover);
	await expect(page.locator('.timeline-row').first().getByText('Doplňuje se…')).toBeVisible();
	await expect(page.locator('.timeline-row').first().getByText('AI čte obálku')).toBeVisible();
	await expect(page.locator('.timeline-row').first().locator('.timeline-month')).toHaveText('DNES');
});

test('foťák má capture', async ({ page }) => {
	const input = page.locator('#add-sheet label', { hasText: 'Vyfotit obálku' }).locator('input[type="file"]');
	await expect(input).toHaveAttribute('capture', 'environment');
	await expect(input).toHaveAttribute('accept', 'image/*');
});

test('jiný soubor', async ({ page }) => {
	await galleryInput(page).setInputFiles(pdf);
	await expect(page.locator('#add-sheet').getByText('Fotku nejde nahrát.')).toBeVisible();
	await page.goto('/');
	await expect(page.getByText('Zatím žádná kniha')).toBeVisible();
});

test('fotka je vidět', async ({ page }) => {
	await galleryInput(page).setInputFiles(cover);
	await expect(page.locator('.timeline-row').first()).toBeVisible();
	const id = await page.locator('.timeline-row').first().getAttribute('data-book-id');
	await page.goto(`/book/detail/${id}`);
	const img = page.locator(`main img[src^="/photo/show/${id}"]`);
	await expect(img).toBeVisible();
	await expect.poll(() => img.evaluate((el) => el.naturalWidth)).toBeGreaterThan(0);
	const response = await page.request.get(await img.getAttribute('src'));
	expect(response.status()).toBe(200);
	expect(response.headers()['cache-control']).toContain('immutable');
});

test('přání z fotky', async ({ page }) => {
	await page.locator('#add-sheet').getByText('Přání', { exact: true }).click();
	await galleryInput(page).setInputFiles(cover);
	await expect(page).toHaveURL(/\/wish/);
});

test('cizí fotka', async ({ page }) => {
	await galleryInput(page).setInputFiles(cover);
	await expect(page.locator('.timeline-row').first()).toBeVisible();
	const id = await page.locator('.timeline-row').first().getAttribute('data-book-id');
	await page.goto('/');
	await page.getByRole('button', { name: 'Profil' }).click();
	await page.locator('#profile-menu').getByRole('button', { name: 'Anna' }).click();
	const response = await page.goto(`/photo/show/${id}`);
	expect(response.status()).toBe(404);
});

test('výměna fotky', async ({ page }) => {
	await galleryInput(page).setInputFiles(cover);
	await expect(page.locator('.timeline-row').first()).toBeVisible();
	const id = await page.locator('.timeline-row').first().getAttribute('data-book-id');
	await page.goto(`/book/detail/${id}`);
	const before = await page.locator('main img').getAttribute('src');
	const result = await page.evaluate(async (bookId) => {
		const blob = await fetch('/photo/show/' + bookId).then((r) => r.blob());
		const body = new FormData();
		body.append('id', bookId);
		body.append('photo', blob, 'nova.jpg');
		const r = await fetch('/book/replace-photo', { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
		return { status: r.status, json: await r.json() };
	}, id);
	expect(result.status).toBe(200);
	expect(result.json.redirect).toContain(`/book/detail/${id}`);
	await page.goto(result.json.redirect);
	const after = await page.locator('main img').getAttribute('src');
	expect(after).not.toBe(before);
});
