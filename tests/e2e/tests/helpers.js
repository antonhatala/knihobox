const { expect } = require('@playwright/test');

async function hideTracyBar(page) {
	await page.addInitScript(() => {
		document.addEventListener('DOMContentLoaded', () => {
			const style = document.createElement('style');
			style.textContent = '#tracy-debug { display: none !important; }';
			document.head.appendChild(style);
		});
	});
}

async function signIn(page, password = 'knihobox') {
	await hideTracyBar(page);
	await page.goto('/sign/in');
	await page.getByLabel('Heslo', { exact: true }).fill(password);
	await page.getByRole('button', { name: 'Pokračovat' }).click();
}

async function loginAs(page, name = 'Anton') {
	await signIn(page);
	await expect(page.getByRole('heading', { name: 'Kdo čte?' })).toBeVisible();
	await page.getByRole('button', { name: new RegExp(`^${name}`) }).click();
	await expect(page).toHaveURL(/\/$/);
}

async function switchProfile(page, name) {
	await page.getByRole('button', { name: 'Profil' }).click();
	await page.locator('#profile-menu').getByRole('button', { name }).click();
	const colors = { Anton: 'rgb(47, 111, 143)', Anna: 'rgb(142, 74, 107)' };
	await expect(page.locator('.tabbar-profile')).toHaveCSS('color', colors[name]);
}

function pathOf(page) {
	return new URL(page.url()).pathname;
}

module.exports = { hideTracyBar, signIn, loginAs, switchProfile, pathOf };
