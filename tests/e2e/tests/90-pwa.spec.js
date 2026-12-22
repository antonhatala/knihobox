const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb, runSqlFile } = require('../db');

test.use({ serviceWorkers: 'allow' });

test.beforeEach(() => {
	resetDb();
	runSqlFile('seed-timeline.sql');
});

async function waitForWorker(page) {
	await page.evaluate(async () => {
		await navigator.serviceWorker.ready;
		if (!navigator.serviceWorker.controller) {
			await new Promise((resolve) => navigator.serviceWorker.addEventListener('controllerchange', resolve, { once: true }));
		}
	});
}

test('manifest', async ({ page, request }) => {
	const response = await request.get('/manifest.json');
	expect(response.status()).toBe(200);
	const manifest = await response.json();
	expect(manifest.name).toBe('Knihobox');
	expect(manifest.short_name).toBe('Knihobox');
	expect(manifest.lang).toBe('cs');
	expect(manifest.start_url).toBe('/');
	expect(manifest.display).toBe('standalone');
	expect(manifest.theme_color).toBe('#FFFFFF');
	expect(manifest.icons).toHaveLength(4);
	expect(manifest.icons.filter((icon) => icon.purpose === 'maskable')).toHaveLength(2);
	for (const icon of manifest.icons) {
		const image = await request.get(icon.src);
		expect(image.status()).toBe(200);
		expect(image.headers()['content-type']).toBe('image/png');
	}
	await page.goto('/sign/in');
	await expect(page.locator('link[rel="manifest"]')).toHaveAttribute('href', '/manifest.json');
	const touch = await page.locator('link[rel="apple-touch-icon"]').getAttribute('href');
	expect((await request.get(touch)).status()).toBe(200);
});

test('offline osa', async ({ page, context }) => {
	await loginAs(page, 'Anton');
	await waitForWorker(page);
	await page.reload();
	await expect(page.locator('.timeline-row').first()).toBeVisible();
	await expect(page.getByText('Bez připojení k internetu')).toBeHidden();
	await context.setOffline(true);
	await page.reload();
	await expect(page.getByRole('heading', { name: '2026' })).toBeVisible();
	await expect(page.getByText('Saturnin').first()).toBeVisible();
	await expect(page.getByText('Bez připojení k internetu')).toBeVisible();
	await expect(page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('button', { name: 'Přidat knihu' })).toBeDisabled();
	await page.goto('/stats').catch(() => {});
	await expect(page.getByText('Bez připojení', { exact: false }).first()).toBeVisible();
	await context.setOffline(false);
	await page.goto('/');
	await expect(page.getByText('Bez připojení k internetu')).toBeHidden();
	await expect(page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('button', { name: 'Přidat knihu' })).toBeEnabled();
});

test('po odhlášení', async ({ page, context }) => {
	await loginAs(page, 'Anton');
	await waitForWorker(page);
	await page.reload();
	await expect(page.locator('.timeline-row').first()).toBeVisible();
	await page.getByRole('button', { name: 'Profil' }).click();
	await page.locator('#profile-menu').getByRole('button', { name: 'Odhlásit se' }).click();
	await expect(page).toHaveURL(/\/sign\/in/);
	expect(await page.evaluate(() => caches.has('knihobox-timeline'))).toBe(false);
	await context.setOffline(true);
	await page.goto('/').catch(() => {});
	await expect(page.locator('.timeline-row')).toHaveCount(0);
	await expect(page.getByRole('heading', { name: 'Bez připojení k internetu' })).toBeVisible();
});

test('přepnutí profilu maže uloženou osu', async ({ page }) => {
	await loginAs(page, 'Anton');
	await waitForWorker(page);
	await page.reload();
	expect(await page.evaluate(() => caches.has('knihobox-timeline'))).toBe(true);
	let posted = null;
	await page.route('**/profile/select', async (route) => {
		posted = route.request().postData();
		await route.abort();
	});
	await page.getByRole('button', { name: 'Profil' }).click();
	await page.locator('#profile-menu').getByRole('button', { name: 'Anna' }).click();
	await expect.poll(() => posted).toContain('profile=anna');
	await page.unroute('**/profile/select');
	await page.goto('/manifest.json');
	expect(await page.evaluate(() => caches.has('knihobox-timeline'))).toBe(false);
});

test('na mobilu scrolluje jen obsah', async ({ page, isMobile }) => {
	test.skip(!isMobile, 'Jen mobilní šířka.');
	await loginAs(page, 'Anton');
	const metrics = await page.evaluate(() => ({
		document: document.scrollingElement.scrollHeight - window.innerHeight,
		inner: document.querySelector('.app-scroll').scrollHeight - document.querySelector('.app-scroll').clientHeight,
	}));
	expect(metrics.document).toBeLessThanOrEqual(1);
	expect(metrics.inner).toBeGreaterThan(0);
});
