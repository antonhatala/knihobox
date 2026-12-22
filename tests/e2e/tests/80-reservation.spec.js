const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb, runSqlFile } = require('../db');

async function shareLink(page) {
	await page.goto('/wish');
	await page.getByRole('button', { name: 'Sdílet' }).click();
	return page.getByRole('dialog').getByLabel('Odkaz').inputValue();
}

const row = (page, title) => page.locator('.public-wish-row', { hasText: title });

let link;

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-wishes.sql');
	await loginAs(page, 'Anton');
	link = await shareLink(page);
});

test('koupím a zrušit', async ({ browser }) => {
	const visitor = await browser.newContext();
	const page = await visitor.newPage();
	await page.goto(link);
	await expect(row(page, 'Tichá zahrada').getByRole('button', { name: 'Koupím' })).toBeVisible();
	await row(page, 'Tichá zahrada').getByRole('button', { name: 'Koupím' }).click();
	await expect(row(page, 'Tichá zahrada').getByText('Kupuješ ty')).toBeVisible();
	await expect(row(page, 'Tichá zahrada').getByRole('button', { name: 'Zrušit' })).toBeVisible();
	await expect(row(page, 'Lesní cesty').getByRole('button', { name: 'Koupím' })).toBeVisible();
	const cookie = (await visitor.cookies()).find((c) => c.name === 'kb_visitor');
	expect(cookie.value).toMatch(/^[0-9a-f]{32}$/);
	expect(cookie.httpOnly).toBe(true);
	expect(cookie.sameSite).toBe('Lax');
	expect(cookie.expires * 1000 - Date.now()).toBeGreaterThan(360 * 24 * 3600 * 1000);
	await row(page, 'Tichá zahrada').getByRole('button', { name: 'Zrušit' }).click();
	await expect(row(page, 'Tichá zahrada').getByRole('button', { name: 'Koupím' })).toBeVisible();
	await visitor.close();
});

test('jiný návštěvník', async ({ browser }) => {
	const first = await browser.newContext();
	const a = await first.newPage();
	await a.goto(link);
	await row(a, 'Tichá zahrada').getByRole('button', { name: 'Koupím' }).click();
	await expect(row(a, 'Tichá zahrada').getByText('Kupuješ ty')).toBeVisible();

	const second = await browser.newContext();
	const b = await second.newPage();
	await b.goto(link);
	await expect(row(b, 'Tichá zahrada').getByText('Už ji někdo kupuje')).toBeVisible();
	await expect(row(b, 'Tichá zahrada').getByRole('button')).toHaveCount(0);
	await expect(row(b, 'Tichá zahrada')).toHaveClass(/public-wish-row-taken/);
	await first.close();
	await second.close();
});

test('cizí zrušení nic nezmění', async ({ browser }) => {
	const first = await browser.newContext();
	const a = await first.newPage();
	await a.goto(link);
	await row(a, 'Tichá zahrada').getByRole('button', { name: 'Koupím' }).click();
	await expect(row(a, 'Tichá zahrada').getByText('Kupuješ ty')).toBeVisible();

	const second = await browser.newContext();
	const b = await second.newPage();
	await b.goto(link);
	await b.evaluate(async (url) => {
		await fetch(url, { method: 'POST' });
	}, `${link}/cancel/402`);
	await a.reload();
	await expect(row(a, 'Tichá zahrada').getByText('Kupuješ ty')).toBeVisible();
	await first.close();
	await second.close();
});

test('rezervace jen přes POST', async ({ browser }) => {
	const visitor = await browser.newContext();
	const response = await visitor.request.get(`${link}/reserve/402`);
	expect(response.status()).toBeGreaterThanOrEqual(400);
	await visitor.close();
});

test('majitel nevidí', async ({ page, browser }) => {
	const visitor = await browser.newContext();
	const a = await visitor.newPage();
	await a.goto(link);
	await row(a, 'Tichá zahrada').getByRole('button', { name: 'Koupím' }).click();
	await expect(row(a, 'Tichá zahrada').getByText('Kupuješ ty')).toBeVisible();
	await visitor.close();

	await page.goto('/wish');
	await expect(page.getByText(/kupuj/i)).toHaveCount(0);
	await page.goto('/book/detail/402');
	await expect(page.getByText(/kupuj/i)).toHaveCount(0);
});

test('přečteno ruší rezervaci', async ({ page, browser }) => {
	const visitor = await browser.newContext();
	const a = await visitor.newPage();
	await a.goto(link);
	await row(a, 'Tichá zahrada').getByRole('button', { name: 'Koupím' }).click();
	await expect(row(a, 'Tichá zahrada').getByText('Kupuješ ty')).toBeVisible();

	await page.goto('/book/detail/402');
	await page.getByRole('button', { name: 'Přečteno' }).click();
	await expect(page).toHaveURL(/\/$/);

	await a.reload();
	await expect(row(a, 'Tichá zahrada')).toHaveCount(0);
	await expect(a.getByText('2 knihy', { exact: true })).toBeVisible();
	await visitor.close();
});
