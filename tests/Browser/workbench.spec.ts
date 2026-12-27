import { expect, test, type Locator } from '@playwright/test';

function getViewer(element: Element) {
  const { Alpine } = window as unknown as {
    Alpine: {
      $data(element: Element): {
        viewer: {
          getModel(): { selectedAtoms(selection: object): { elem: string }[] } | null;
          isDestroyed(): boolean;
          renderer: { getContext(): WebGLRenderingContext | WebGL2RenderingContext };
        } | null;
      };
    };
  };

  return Alpine.$data(element).viewer;
}

async function expectRenderedMolecule(component: Locator, elements: string[]) {
  const canvas = component.locator('[x-ref="viewer"] canvas');
  await expect(canvas).toBeVisible();
  await expect.poll(async () => {
    const viewer = await component.evaluateHandle(getViewer);
    try {
      return await viewer.evaluate((instance) => {
        // 3Dmol uses an offscreen WebGL context and blits to the visible canvas in Chromium.
        const gl = instance?.renderer?.getContext();
        return {
          elements: instance?.getModel()?.selectedAtoms({}).map((atom) => atom.elem).sort(),
          webgl: !!gl && !gl.isContextLost() && gl.drawingBufferWidth > 0 && gl.drawingBufferHeight > 0,
        };
      });
    } finally {
      await viewer.dispose();
    }
  }).toEqual({ elements, webgl: true });
  return component.evaluateHandle(getViewer);
}

test('renders real WebGL models across Livewire updates and recovers from a missing source', async ({ page }) => {
  const consoleErrors: string[] = [];

  page.on('console', (message) => {
    if (message.type() === 'error') {
      consoleErrors.push(message.text());
    }
  });

  page.on('pageerror', (error) => {
    consoleErrors.push(error.message);
  });

  await page.route('https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js', (route) => route.fulfill({
    contentType: 'application/javascript',
    path: 'node_modules/3dmol/build/3Dmol-min.js',
  }));
  expect((await page.goto('/rerenders'))?.status()).toBe(200);

  const component = page.locator('.molecule-viewer-container');
  const source = page.getByLabel('Molecule', { exact: true });
  const originalId = await component.getAttribute('wire:id');
  expect(originalId).toBeTruthy();
  const ethanol = await expectRenderedMolecule(component, ['C', 'C', 'O']);

  const [update] = await Promise.all([
    page.waitForResponse((response) => response.request().method() === 'POST'
      && new URL(response.url()).pathname.endsWith('/update')),
    source.selectOption('carbon-dioxide'),
  ]);
  expect(update.ok()).toBe(true);
  const carbonDioxide = await expectRenderedMolecule(component, ['C', 'O', 'O']);
  await expect.poll(() => ethanol.evaluate((viewer) => viewer?.isDestroyed())).toBe(true);
  await ethanol.dispose();

  await source.selectOption('missing');
  await expect(component.getByText('No molecule identifier provided.', { exact: false })).toBeVisible();
  await expect(component.locator('canvas')).toHaveCount(0);
  await expect.poll(() => carbonDioxide.evaluate((viewer) => viewer?.isDestroyed())).toBe(true);
  await carbonDioxide.dispose();

  await source.selectOption('ethanol');
  await expect(component.locator('.molecule-error')).toBeHidden();
  await (await expectRenderedMolecule(component, ['C', 'C', 'O'])).dispose();
  expect(await component.getAttribute('wire:id')).toBe(originalId);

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
