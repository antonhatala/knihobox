const path = require('path');
const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb } = require('../db');

const rows = path.join(__dirname, '../../fixtures/import/rows.json');

test.beforeEach(async ({ page }) => {
	resetDb();
	await loginAs(page, 'Anton');
});

test('nahrání importu', async ({ page }) => {
	await page.goto('/import');
	await expect(page.getByRole('heading', { name: 'Import knih', level: 1 })).toBeVisible();
	await page.getByLabel('Soubor').setInputFiles(rows);
	await page.getByRole('button', { name: 'Naimportovat' }).click();
	await expect(page).toHaveURL(/localhost\/(\?_fid=\w+)?$/);
	await expect(page.locator('.flash')).toHaveText('Naimportováno 4 knihy.');
	const year2024 = page.locator('[data-year="2024"]');
	await expect(year2024.getByText('2 knihy', { exact: true })).toBeVisible();
	const rows2024 = year2024.locator('.timeline-row');
	await expect(rows2024).toHaveCount(3);
	expect(await rows2024.locator('.timeline-link').evaluateAll((links) => links.map((link) => link.getAttribute('aria-label')))).toEqual(['Třetí vymyšlená', 'Druhá vymyšlená', 'První vymyšlená']);
	await expect(rows2024.first().getByText('Nedočteno', { exact: true })).toBeVisible();
	await expect(page.locator('[data-year="2023"] .timeline-link')).toHaveAttribute('aria-label', 'Starší vymyšlená');

	await page.goto('/import');
	await expect(page.getByText('Import už proběhl.')).toBeVisible();
	await expect(page.getByRole('button', { name: 'Naimportovat' })).toHaveCount(0);
});

test('vadný soubor', async ({ page }) => {
	await page.goto('/import');
	await page.getByLabel('Soubor').setInputFiles({ name: 'seznam.json', mimeType: 'application/json', buffer: Buffer.from('není json') });
	await page.getByRole('button', { name: 'Naimportovat' }).click();
	await expect(page.getByRole('alert')).toHaveText('Soubor nejde načíst.');
	await expect(page).toHaveURL(/\/import\/?$/);
});

test('import v menu není', async ({ page }) => {
	await expect(page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('link', { name: /import/i })).toHaveCount(0);
});
