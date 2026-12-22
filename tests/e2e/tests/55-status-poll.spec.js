const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb, runSqlFile, runSql } = require('../db');

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-timeline.sql');
	await loginAs(page, 'Anton');
});

test('po doplnění se kniha překreslí', async ({ page }) => {
	await expect(page.locator('[data-pending-id="105"]')).toHaveCount(1);
	await expect(page.locator('[data-book-id="105"]').getByText('AI čte obálku')).toBeVisible();
	runSql(`UPDATE book SET status = 'done', title = 'Babička', author = 'Božena Němcová', category_id = (SELECT id FROM category WHERE slug = 'roman') WHERE id = 105`);
	await expect(page.locator('[data-book-id="105"]').getByText('Babička', { exact: true }).first()).toBeVisible({ timeout: 10000 });
	await expect(page.locator('[data-pending-id="105"]')).toHaveCount(0);
});

test('stav vrací jen vlastní rozpracované knihy', async ({ page }) => {
	const own = await page.evaluate(() => fetch('/book/status?ids=105,106,101').then((r) => r.json()));
	expect(own).toEqual({ pending: [105, 106] });
	await page.getByRole('button', { name: 'Profil' }).click();
	await page.locator('#profile-menu').getByRole('button', { name: 'Anna' }).click();
	const foreign = await page.evaluate(() => fetch('/book/status?ids=105,106').then((r) => r.json()));
	expect(foreign).toEqual({ pending: [] });
	const junk = await page.evaluate(() => fetch('/book/status?ids=abc,,-1').then((r) => r.json()));
	expect(junk).toEqual({ pending: [] });
});
