const { test, expect } = require('@playwright/test');
const { signIn, loginAs, pathOf } = require('./helpers');
const { resetDb } = require('../db');

test.beforeEach(() => resetDb());

test('špatné heslo', async ({ page }) => {
	await signIn(page, 'nic');
	await expect(page.getByText('Špatné heslo')).toBeVisible();
	expect(pathOf(page)).toBe('/sign/in');
});

test('nepřihlášený je přesměrován na přihlášení', async ({ page }) => {
	await page.goto('/');
	expect(pathOf(page)).toBe('/sign/in');
});

test('přihlášení a výběr profilu', async ({ page }) => {
	await signIn(page);
	await expect(page.getByRole('heading', { name: 'Kdo čte?' })).toBeVisible();
	await expect(page.getByText('Vyber svou knihovnu')).toBeVisible();
	await page.getByRole('button', { name: /^Anton/ }).click();
	expect(pathOf(page)).toBe('/');
	await expect(page.getByText('Zatím žádná kniha')).toBeVisible();
});

test('přepnutí profilu', async ({ page }) => {
	await loginAs(page, 'Anton');
	await page.getByRole('button', { name: 'Profil' }).click();
	const menu = page.locator('#profile-menu');
	await expect(menu.getByRole('button', { name: 'Anton' })).toBeVisible();
	await expect(menu.getByRole('button', { name: 'Odhlásit se' })).toBeVisible();
	await menu.getByRole('button', { name: 'Anna' }).click();
	expect(pathOf(page)).toBe('/');
	await expect(page.locator('.tabbar-profile svg')).toHaveCSS('color', 'rgb(142, 74, 107)');
});

test('odhlášení', async ({ page }) => {
	await loginAs(page, 'Anton');
	await page.getByRole('button', { name: 'Profil' }).click();
	await page.locator('#profile-menu').getByRole('button', { name: 'Odhlásit se' }).click();
	await expect(page).toHaveURL(/\/sign\/in/);
	await page.goto('/');
	expect(pathOf(page)).toBe('/sign/in');
});

test('menu', async ({ page }) => {
	await loginAs(page, 'Anton');
	const nav = page.getByRole('navigation', { name: 'Hlavní menu' });
	for (const name of ['Osa', 'Statistiky', 'Přidat knihu', 'Přání', 'Profil']) {
		await expect(nav.getByRole(name === 'Přidat knihu' || name === 'Profil' ? 'button' : 'link', { name })).toBeVisible();
	}
	await expect(nav.getByRole('link', { name: 'Osa' })).toHaveAttribute('aria-current', 'page');
	await expect(page.locator('.tabbar-profile svg')).toHaveCSS('color', 'rgb(47, 111, 143)');
});
