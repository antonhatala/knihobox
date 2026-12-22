const { test, expect } = require('@playwright/test');
const { loginAs } = require('./helpers');
const { resetDb } = require('../db');

test('nadpis obrazovky je všude na stejném místě', async ({ page }) => {
	resetDb();
	await loginAs(page, 'Anton');
	const boxes = [];
	for (const path of ['/', '/stats/default', '/wish/default', '/import/default']) {
		await page.goto(path);
		const heading = page.getByRole('heading', { level: 1 });
		await expect(heading).toHaveCount(1);
		const box = await heading.boundingBox();
		const fontSize = await heading.evaluate((element) => getComputedStyle(element).fontSize);
		boxes.push({ path, y: Math.round(box.y), height: Math.round(box.height), fontSize });
	}

	for (const box of boxes.slice(1)) {
		expect({ ...box, path: boxes[0].path }).toEqual(boxes[0]);
	}
});
