const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb, runSqlFile, runSql, placePhoto, placeCover } = require('../db');

async function shareLink(page) {
	await page.goto('/wish');
	await page.getByRole('button', { name: 'Sdílet' }).click();
	const sheet = page.getByRole('dialog');
	await expect(sheet.getByRole('heading', { name: 'Sdílet přání' })).toBeVisible();
	return sheet.getByLabel('Odkaz').inputValue();
}

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-wishes.sql');
	runSqlFile('seed-covers.sql');
	placePhoto('anton/e2e00000000000000000000000000201.jpg');
	placePhoto('anton/e2e00000000000000000000000000202.jpg');
	runSql("UPDATE book SET list = 'wish', read_on = NULL, read_precision = NULL, cover_source = 'photo' WHERE id = 201");
	await loginAs(page, 'Anton');
});

test('sdílená stránka', async ({ page, browser }) => {
	const link = await shareLink(page);
	expect(link).toMatch(/^http:\/\/localhost\/prani\/[0-9A-Za-z]{16}$/);
	const guest = await browser.newContext();
	const publicPage = await guest.newPage();
	const response = await publicPage.goto(link);
	expect(response.status()).toBe(200);
	await expect(publicPage.getByRole('heading', { name: 'Anton si přeje' })).toBeVisible();
	await expect(publicPage.getByText('4 knihy', { exact: true })).toBeVisible();
	const titles = publicPage.locator('.public-wish-row p.font-serif');
	await expect(titles).toHaveText(['Lesní cesty', 'Tichá zahrada', 'Vymyšlené návyky', 'Saturnin']);
	await expect(publicPage.getByRole('navigation', { name: 'Hlavní menu' })).toHaveCount(0);
	await expect(publicPage.getByText('Ztracená obálka')).toHaveCount(0);
	const photo = publicPage.locator('.public-wish-row', { hasText: 'Saturnin' }).locator('img.cover');
	await expect(photo).toHaveAttribute('src', /\/prani\/[0-9A-Za-z]{16}\/foto\/201/);
	await expect.poll(() => photo.evaluate((el) => el.naturalWidth)).toBeGreaterThan(0);
	await guest.close();
});

test('fotka jen z přání', async ({ page, browser }) => {
	const link = await shareLink(page);
	const guest = await browser.newContext();
	const response = await guest.request.get(`${link}/foto/202`);
	expect(response.status()).toBe(404);
	const ok = await guest.request.get(`${link}/foto/201`);
	expect(ok.status()).toBe(200);
	await guest.close();
});

test('nový odkaz', async ({ page, browser }) => {
	const old = await shareLink(page);
	await page.getByRole('dialog').getByRole('button', { name: 'Vytvořit nový odkaz' }).click();
	await expect(page.getByRole('dialog').getByRole('heading', { name: 'Sdílet přání' })).toBeVisible();
	const fresh = await page.getByRole('dialog').getByLabel('Odkaz').inputValue();
	expect(fresh).not.toBe(old);
	const guest = await browser.newContext();
	expect((await guest.request.get(old)).status()).toBe(404);
	expect((await guest.request.get(fresh)).status()).toBe(200);
	await guest.close();
});

test('kopírovat', async ({ page, browserName }) => {
	test.skip(browserName === 'webkit', 'Schránka v headless WebKitu není dostupná.');
	await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
	const link = await shareLink(page);
	const copy = page.getByRole('dialog').getByRole('button', { name: 'Kopírovat' });
	await copy.click();
	await expect(page.getByRole('dialog').getByRole('button', { name: 'Zkopírováno' })).toBeVisible();
	expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(link);
	await expect(page.getByRole('dialog').getByRole('button', { name: 'Kopírovat' })).toBeVisible({ timeout: 4000 });
});

test('noindex a neplatný odkaz', async ({ page, browser }) => {
	const link = await shareLink(page);
	const guest = await browser.newContext();
	const response = await guest.request.get(link);
	expect(response.headers()['x-robots-tag']).toBe('noindex');
	expect(await response.text()).toContain('<meta name="robots" content="noindex">');
	expect((await guest.request.get('/prani/neexistuje1234567')).status()).toBe(404);
	expect((await guest.request.get('/prani/kratky')).status()).toBe(404);
	await guest.close();
});

test('veřejná obálka jen u přání', async ({ page, browser }) => {
	placeCover('e2e00000000000000000000000000301.jpg');
	placeCover('e2e00000000000000000000000000304.jpg');
	runSql("UPDATE book SET cover_source = 'candidate', cover_candidate_id = 301 WHERE id = 201");
	const link = await shareLink(page);
	const guest = await browser.newContext();
	const publicPage = await guest.newPage();
	await publicPage.goto(link);
	const cover = publicPage.locator('.public-wish-row', { hasText: 'Saturnin' }).locator('img.cover');
	await expect(cover).toHaveAttribute('src', /\/prani\/[0-9A-Za-z]{16}\/obalka\/301\?v=e2e00000$/);
	await expect.poll(() => cover.evaluate((el) => el.naturalWidth)).toBeGreaterThan(0);
	expect((await publicPage.request.get(`${link}/obalka/304`)).status()).toBe(404);
	expect((await publicPage.request.get(`${link}/obalka/999`)).status()).toBe(404);
	await guest.close();
});
