import { expect, test } from '@playwright/test';

test('workbench renders a 3Dmol canvas without console errors', async ({ page }) => {
  const consoleErrors: string[] = [];

  page.on('console', (message) => {
    if (message.type() === 'error') {
      consoleErrors.push(message.text());
    }
  });

  page.on('pageerror', (error) => {
    consoleErrors.push(error.message);
  });

  await page.goto('/');

  const viewer = page.locator('.molecule-viewer-container').first();
  await expect(viewer).toBeVisible();

  const canvas = viewer.locator('canvas').first();
  await expect(canvas).toBeVisible({ timeout: 30_000 });

  await expect
    .poll(async () => canvas.evaluate((element) => {
      const canvasElement = element as HTMLCanvasElement;

      return canvasElement.width > 0 && canvasElement.height > 0;
    }))
    .toBe(true);

  expect(consoleErrors).toEqual([]);
});
