const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb, runSqlFile, placeCover } = require('../db');

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-covers.sql');
	for (const id of [301, 302, 303]) {
		placeCover(`e2e00000000000000000000000000${id}.jpg`);
	}
	await loginAs(page, 'Anton');
});

async function ringed(page, screen) {
	const found = await page.evaluate(() => [...document.querySelectorAll('body *')]
		.filter((element) => !element.closest('#tracy-debug'))
		.filter((element) => {
			const style = getComputedStyle(element);
			return style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0;
		})
		.map((element) => `${element.tagName.toLowerCase()}.${element.className}`));

	return found.map((line) => `${screen}: ${line}`);
}

const outline = (locator) => locator.evaluate((element) => getComputedStyle(element).outlineStyle);

test('kliknutí myší nekreslí rámeček fokusu', async ({ page }) => {
	await page.goto('/stats/default');
	const select = page.getByLabel('Rok');
	await select.click({ force: true });
	await expect(select).toBeFocused();
	expect(await outline(select)).toBe('none');

	await page.locator('.tabbar-add').click();
	const sheet = page.locator('#add-sheet');
	await expect(sheet).toBeVisible();
	expect(await outline(sheet)).toBe('none');
});

test('klávesnice rámeček fokusu ukáže', async ({ page }) => {
	await page.goto('/stats/default');
	const select = page.getByLabel('Rok');
	await select.focus();
	await page.keyboard.press('Shift+Tab');
	await page.keyboard.press('Tab');
	await expect(select).toBeFocused();
	expect(await outline(select)).not.toBe('none');
});

test('nikde po kliknutí myší nezůstane rámeček', async ({ page }) => {
	const found = [];
	await page.goto('/stats/default');
	await page.getByLabel('Rok').click({ force: true });
	found.push(...await ringed(page, 'statistiky'));

	await page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('button', { name: 'Přidat knihu' }).click();
	await page.locator('#add-sheet').getByText('Přání', { exact: true }).click();
	found.push(...await ringed(page, 'přidat'));
	await page.locator('#add-sheet').getByText('Přečtená', { exact: true }).click();
	await page.locator('#add-sheet').getByRole('button', { name: 'Napsat ručně' }).click();
	await page.getByText('Jen měsíc', { exact: true }).click();
	found.push(...await ringed(page, 'ručně'));

	await page.goto('/book/edit/201');
	await page.locator('.cover-option').nth(1).click();
	found.push(...await ringed(page, 'úprava'));

	await page.goto('/wish/default');
	await page.getByRole('button', { name: 'Sdílet' }).click();
	found.push(...await ringed(page, 'přání'));

	await page.goto('/');
	await page.getByRole('button', { name: 'Profil' }).click();
	found.push(...await ringed(page, 'profil'));

	expect(found).toEqual([]);
});
