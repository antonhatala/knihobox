const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb } = require('../db');

const monthsGenitive = ['ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];
const abbreviations = ['LED', 'ÚNO', 'BŘE', 'DUB', 'KVĚ', 'ČRV', 'ČVC', 'SRP', 'ZÁŘ', 'ŘÍJ', 'LIS', 'PRO'];

function prague() {
	const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Prague', year: 'numeric', month: '2-digit', day: '2-digit' })
		.formatToParts(new Date()).map((p) => [p.type, p.value]));
	return { year: Number(parts.year), month: Number(parts.month), day: Number(parts.day) };
}

test.beforeEach(async ({ page }) => {
	resetDb();
	await loginAs(page, 'Anton');
});

async function openManual(page) {
	await page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('button', { name: 'Přidat knihu' }).click();
	await page.locator('#add-sheet').getByRole('button', { name: 'Napsat ručně' }).click();
	await expect(page.getByRole('heading', { name: 'Napsat ručně' })).toBeVisible();
}

async function fillBook(page, title = 'Malý princ', author = 'Antoine de Saint-Exupéry') {
	await page.getByLabel('Název').fill(title);
	await page.getByLabel('Autor').fill(author);
}

test('nabídka plus', async ({ page }) => {
	await page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('button', { name: 'Přidat knihu' }).click();
	const sheet = page.locator('#add-sheet');
	await expect(sheet.getByRole('heading', { name: 'Přidat knihu' })).toBeVisible();
	await expect(sheet.getByText('Vyfotit obálku')).toBeVisible();
	await expect(sheet.getByText('Vybrat z galerie')).toBeVisible();
	await expect(sheet.getByRole('button', { name: 'Napsat ručně' })).toBeVisible();
	await expect(sheet.getByRole('radio', { name: 'Přečtená' })).toBeChecked();
	await sheet.getByRole('button', { name: 'Zavřít' }).click();
	await expect(sheet).toBeHidden();
});

test('napsat ručně', async ({ page }) => {
	await openManual(page);
	const t = prague();
	await expect(page.getByText('Kategorie a obálka se doplní samy.')).toBeVisible();
	await expect(page.getByText(`Dnes, ${t.day}. ${monthsGenitive[t.month - 1]} ${t.year}`)).toBeVisible();
	await fillBook(page);
	await page.getByRole('button', { name: 'Uložit knihu' }).click();
	await expect(page).toHaveURL(/\/$/);
	await expect(page.getByText('Malý princ', { exact: true }).first()).toBeVisible();
	await expect(page.getByText('Doplňuje se…')).toBeVisible();
	await expect(page.locator('.timeline-month').first()).toHaveText('DNES');
});

test('jen měsíc', async ({ page }) => {
	await openManual(page);
	await fillBook(page);
	await page.getByText('Jen měsíc', { exact: true }).click();
	await expect(page.locator('input[name="month"]')).toBeVisible();
	await expect(page.locator('input[name="day"]')).toBeHidden();
	await page.locator('input[name="month"]').fill('2025-09');
	await expect(page.getByText('Září 2025', { exact: true })).toBeVisible();
	await page.getByRole('button', { name: 'Uložit knihu' }).click();
	const row = page.locator('[data-year="2025"] .timeline-row').first();
	await expect(row.locator('.timeline-month')).toHaveText('ZÁŘ');
	await expect(row.locator('.timeline-day')).toHaveCount(0);
});

test('jen rok', async ({ page }) => {
	await openManual(page);
	await fillBook(page);
	await page.getByText('Jen rok', { exact: true }).click();
	await expect(page.locator('select[name="year"]')).toBeVisible();
	await page.locator('select[name="year"]').selectOption('2019');
	await expect(page.locator('[data-date-label="year"]')).toHaveText('2019');
	await page.getByRole('button', { name: 'Uložit knihu' }).click();
	const row = page.locator('[data-year="2019"] .timeline-row').first();
	await expect(row.locator('.timeline-date')).toHaveText('');
	await expect(row.getByText('Malý princ', { exact: true }).first()).toBeVisible();
});

test('přesné datum v minulosti', async ({ page }) => {
	await openManual(page);
	await fillBook(page);
	await page.locator('input[name="day"]').fill('2024-03-07');
	await expect(page.getByText('7. března 2024', { exact: true })).toBeVisible();
	await page.getByRole('button', { name: 'Uložit knihu' }).click();
	const row = page.locator('[data-year="2024"] .timeline-row').first();
	await expect(row.locator('.timeline-month')).toHaveText(abbreviations[2]);
	await expect(row.locator('.timeline-day')).toHaveText('7');
});

test('nedočteno', async ({ page }) => {
	await openManual(page);
	await fillBook(page, 'Kafka na pobřeží', 'Haruki Murakami');
	await page.getByText('Nedočteno', { exact: true }).click();
	await page.getByRole('button', { name: 'Uložit knihu' }).click();
	await expect(page.locator('.timeline-row').first().getByText('Nedočteno', { exact: true })).toBeVisible();
});

test('bez názvu', async ({ page }) => {
	await openManual(page);
	await page.locator('form').first().evaluate((form) => { form.noValidate = true; });
	await page.getByRole('button', { name: 'Uložit knihu' }).click();
	await expect(page.getByText('Vyplň název.')).toBeVisible();
});

test('přidat do přání', async ({ page }) => {
	await page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('button', { name: 'Přidat knihu' }).click();
	const sheet = page.locator('#add-sheet');
	await sheet.getByText('Přání', { exact: true }).click();
	await sheet.getByRole('button', { name: 'Napsat ručně' }).click();
	await expect(page.getByRole('heading', { name: 'Přidat do přání' })).toBeVisible();
	await expect(page.getByText('Dočteno')).toHaveCount(0);
	await expect(page.getByText('Nedočteno')).toHaveCount(0);
	await expect(page.getByRole('button', { name: 'Uložit', exact: true })).toBeVisible();
});

test('budoucí datum', async ({ page }) => {
	await openManual(page);
	await fillBook(page);
	await page.locator('form').first().evaluate((form) => { form.noValidate = true; });
	await page.locator('input[name="day"]').fill('2099-01-01');
	await page.getByRole('button', { name: 'Uložit knihu' }).click();
	await expect(page.getByText('Datum nemůže být v budoucnu.')).toBeVisible();
	await expect(page.getByLabel('Název')).toHaveValue('Malý princ');
});
