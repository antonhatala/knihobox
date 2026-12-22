const { test, expect } = require('@playwright/test');
const { loginAs, switchProfile } = require('./helpers');
const { resetDb, runSql, runSqlFile } = require('../db');

test.beforeEach(async ({ page }) => {
	resetDb();
	runSqlFile('seed-stats.sql');
	await loginAs(page, 'Anton');
	await page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('link', { name: 'Statistiky' }).click();
	await expect(page.getByRole('heading', { name: 'Statistiky' })).toBeVisible();
});

test('statistiky', async ({ page }) => {
	await expect(page.locator('.stats-total')).toHaveText('42');
	await expect(page.getByText('knih celkem')).toBeVisible();
	await expect(page.getByText('od roku 2022, průměrně 9 knih za rok')).toBeVisible();
	await expect(page.getByText('Co nejradši čtu')).toBeVisible();
	await expect(page.getByRole('heading', { name: 'Nejčastěji čteš romány' })).toBeVisible();
	await expect(page.getByText('Další: Společnost 2, Zdraví 2, Životopisy 2')).toBeVisible();
	await expect(page.getByText('Kolik čtu po letech')).toBeVisible();
	await expect(page.getByRole('heading', { name: 'Nejvíc knih v roce 2024' })).toBeVisible();
	await expect(page.getByText('zatím')).toBeVisible();
	const bars = page.locator('.year-bar');
	await expect(bars).toHaveCount(5);
	await expect(page.locator('.year-bar[data-year="2026"]')).toHaveClass(/year-bar-current/);
	await expect(page.locator('.year-bar[data-year="2024"]')).toHaveClass(/year-bar-best/);
	await expect(page.getByRole('navigation', { name: 'Hlavní menu' }).getByRole('link', { name: 'Statistiky' })).toHaveAttribute('aria-current', 'page');
});

test('výběr roku', async ({ page }) => {
	const select = page.getByLabel('Rok');
	await expect(select).toHaveValue('');
	await select.selectOption('2025');
	await expect(page).toHaveURL(/year=2025/);
	await expect(page.getByRole('heading', { name: 'V roce 2025 nejčastěji detektivky a thrillery' })).toBeVisible();
	await expect(page.locator('.stats-total')).toHaveText('42');
	await expect(page.getByLabel('Rok')).toHaveValue('2025');
	await page.getByLabel('Rok').selectOption('');
	await expect(page.getByRole('heading', { name: 'Nejčastěji čteš romány' })).toBeVisible();
});

test('bez knih', async ({ page }) => {
	await switchProfile(page, 'Anna');
	await page.goto('/stats');
	await expect(page.locator('.stats-total')).toHaveText('0');
	await expect(page.getByText('knih celkem')).toBeVisible();
	await expect(page.getByText('Zatím žádná kniha')).toBeVisible();
	await expect(page.getByText('Co nejradši čtu')).toHaveCount(0);
});

test('skloňování celkového počtu', async ({ page }) => {
	await switchProfile(page, 'Anna');
	runSql(`INSERT INTO book (profile, list, title, author, read_on, read_precision, unfinished, status, source, cover_source, locked_fields, created_at, updated_at) VALUES ('anna', 'read', 'Vymyšlená první', 'Autorka', '2026-03-01', 'day', 0, 'done', 'manual', 'none', '[]', '2026-03-01T10:00:00+01:00', '2026-03-01T10:00:00+01:00')`);
	await page.goto('/stats');
	await expect(page.locator('.stats-total')).toHaveText('1');
	await expect(page.getByText('kniha celkem', { exact: true })).toBeVisible();
	runSql(`INSERT INTO book (profile, list, title, author, read_on, read_precision, unfinished, status, source, cover_source, locked_fields, created_at, updated_at) VALUES ('anna', 'read', 'Vymyšlená druhá', 'Autorka', '2026-04-01', 'day', 0, 'done', 'manual', 'none', '[]', '2026-04-01T10:00:00+01:00', '2026-04-01T10:00:00+01:00')`);
	await page.goto('/stats');
	await expect(page.locator('.stats-total')).toHaveText('2');
	await expect(page.getByText('knihy celkem', { exact: true })).toBeVisible();
});
