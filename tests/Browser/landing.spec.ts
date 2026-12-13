import { expect, test } from '@playwright/test';

test('copies the selected Vue and Livewire examples', async ({ context, page }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  await page.route('**/snippet-playground', (route) => route.fulfill({
    path: 'landing/index.html',
    contentType: 'text/html',
  }));
  await page.route('**/3dmol@*/build/3Dmol-min.js', (route) => route.abort());
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/snippet-playground#dmol-container');
  const viewer = page.locator('#dmol-container');
  await expect(viewer.locator('#fallback-canvas')).toBeVisible();
  await expect.poll(async () => Math.abs((await viewer.boundingBox())!.y)).toBeLessThan(2);

  await page.locator('[data-preset="caffeine"]').click();
  await page.locator('[data-style="sphere"]').click();
  await page.locator('[data-mode="static"]').click();

  const blade = page.locator('#blade-snippet');
  const vue = page.locator('#vue-snippet');
  await expect(blade).toContainText('smiles="Cn1cnc2c1c(=O)n(c(=O)n2C)C" style="sphere" mode="static"');
  await expect(vue).toContainText("./molecules/caffeine.sdf?raw");
  await expect(vue).toContainText('representation="sphere" mode="static"');
  await expect(page.getByRole('link', { name: 'Run the Camavel example' })).toHaveAttribute(
    'href', 'https://github.com/georgebuilds/livewire-molecule/tree/main/examples/camavel',
  );

  await page.getByRole('button', { name: 'Copy Vue + Inertia snippet' }).click();
  await expect.poll(() => page.evaluate(() => navigator.clipboard.readText())).toBe((await vue.textContent())?.trim());
  await page.getByRole('button', { name: 'Copy Blade + Livewire snippet' }).click();
  await expect.poll(() => page.evaluate(() => navigator.clipboard.readText())).toBe((await blade.textContent())?.trim());
});

test('redraws the fallback canvas when a WebGL preset change fails', async ({ page }) => {
  const pageErrors: string[] = [];
  page.on('pageerror', (error) => pageErrors.push(error.message));

  await page.route('**/quality-pass-landing', (route) => route.fulfill({
    path: 'landing/index.html',
    contentType: 'text/html',
  }));
  await page.route('**/3dmol@*/build/3Dmol-min.js', (route) => route.fulfill({
    contentType: 'application/javascript',
    body: `
      window.$3Dmol = {
        createViewer() {
          let loaded = false;
          return {
            removeAllModels() {},
            addModel() {
              if (loaded) throw new Error('WebGL stopped rendering');
              loaded = true;
            },
            setStyle() {},
            rotate() {},
            zoomTo() {},
            render() {},
          };
        },
      };
    `,
  }));
  await page.addInitScript(() => {
    const clearRect = CanvasRenderingContext2D.prototype.clearRect;
    CanvasRenderingContext2D.prototype.clearRect = function (...args) {
      if (this.canvas.id === 'fallback-canvas') {
        this.canvas.dataset.atomsDrawn = '0';
      }
      return clearRect.apply(this, args);
    };
    const arc = CanvasRenderingContext2D.prototype.arc;
    CanvasRenderingContext2D.prototype.arc = function (...args) {
      if (this.canvas.id === 'fallback-canvas') {
        this.canvas.dataset.atomsDrawn = String(Number(this.canvas.dataset.atomsDrawn) + 1);
      }
      return arc.apply(this, args);
    };
  });
  await page.goto('/quality-pass-landing');

  const badge = page.locator('#renderer-badge');
  await expect(badge).toHaveText('3dmol.js · webgl');
  await page.locator('[data-preset="caffeine"]').click();

  const fallback = page.locator('#fallback-canvas');
  await expect(fallback).toBeVisible();
  await expect(fallback).toHaveAttribute('data-atoms-drawn', '24');
  await expect(badge).toHaveText('3d canvas · sdf');
  expect(pageErrors).toEqual([]);
});
