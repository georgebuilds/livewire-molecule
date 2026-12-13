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

  await page.goto('/?inline_only=1');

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

test('batches molecule updates and cancels a pending rebuild on teardown', async ({ page }) => {
  await page.route('**/3dmol@*/build/3Dmol-min.js', (route) => route.fulfill({
    contentType: 'application/javascript',
    body: `
      window.$3Dmol = {
        createViewer(element) {
          const builds = Number(element.dataset.builds || 0);
          element.dataset.builds = builds + 1;
          return {
            addModel(data, format) { element.dataset.lastModel = format + ':' + data; },
            clear() {},
            setStyle() {},
            rotate() {},
            zoomTo() {},
            render() {},
          };
        },
      };
    `,
  }));
  await page.goto('/?inline_only=1');

  const component = page.locator('.molecule-viewer-container').first();
  const viewer = component.locator('[x-ref="viewer"]');
  await expect(viewer).toHaveAttribute('data-builds', '1');

  await component.evaluate(async (element) => {
    const id = element.getAttribute('wire:id');
    const livewire = (window as unknown as {
      Livewire: { find(id: string | null): { $set(name: string, value: string, live: boolean): void } };
    }).Livewire;
    const molecule = livewire.find(id);
    molecule.$set('moleculeData', 'updated model', false);
    molecule.$set('moleculeFormat', 'pdb', false);
    await new Promise<void>((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => resolve())));
  });

  await expect(viewer).toHaveAttribute('data-last-model', 'pdb:updated model');
  await expect(viewer).toHaveAttribute('data-builds', '2');

  const teardown = await component.evaluate(async (element) => {
    const alpine = (window as unknown as {
      Alpine: {
        $data(element: Element): { scheduleRebuild(): void; rebuildPending: boolean; createViewer(): void };
        nextTick(): Promise<void>;
      };
    }).Alpine;
    const data = alpine.$data(element);
    let rebuilds = 0;
    data.createViewer = () => { rebuilds++; };
    data.scheduleRebuild();
    const queued = data.rebuildPending;
    element.remove();
    await alpine.nextTick();
    return { queued, rebuilds };
  });

  expect(teardown).toEqual({ queued: true, rebuilds: 0 });
});
