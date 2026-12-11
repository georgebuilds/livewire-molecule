import { expect, test } from '@playwright/test';

test('redraws the fallback canvas when a WebGL preset change fails', async ({ page }) => {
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
        this.canvas.dataset.lastPreset = document.querySelector<HTMLElement>('[data-preset][aria-selected="true"]')?.dataset.preset;
      }
      return clearRect.apply(this, args);
    };
  });
  await page.goto('/quality-pass-landing');

  const badge = page.locator('#renderer-badge');
  await expect(badge).toHaveText('3dmol.js · webgl');
  await page.locator('[data-preset="caffeine"]').click();

  const fallback = page.locator('#fallback-canvas');
  await expect(fallback).toBeVisible();
  await expect(fallback).toHaveAttribute('data-last-preset', 'caffeine');
  await expect(badge).toHaveText('3d canvas · sdf');
});
