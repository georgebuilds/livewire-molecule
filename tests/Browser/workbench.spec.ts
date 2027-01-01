import { expect, test, type Locator, type Page, type Response } from '@playwright/test';
import { readFile } from 'node:fs/promises';

const bundle = 'node_modules/3dmol/build/3Dmol-min.js';
const cdn = 'https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js';
const viewer = '[data-molecule-viewer]';
const content = '/_molecule/structure/';
const isUpdate = (response: Response) => response.request().method() === 'POST'
  && new URL(response.url()).pathname.endsWith('/update');

type Structure = { text: string; format: 'pdb' | 'sdf' };
type TestModel = {
  getModel(): { selectedAtoms(selection: object): { elem: string }[] };
  isDestroyed(): boolean;
  renderer: { getContext(): WebGLRenderingContext | WebGL2RenderingContext };
};
type TestWindow = Window & {
  LivewireMolecule: { getStructure(root: Element): Promise<Structure> };
  moleculeTestModels: WeakMap<Element, TestModel>;
  cspViolations: string[];
  untrustedInlineRan?: boolean;
  canaryEvalBlocked?: boolean;
};

async function pinnedRenderer(page: Page) {
  const realRenderer = await readFile(bundle, 'utf8');
  await page.route(cdn, (route) => route.fulfill({
    contentType: 'application/javascript',
    headers: { 'access-control-allow-origin': '*' },
    body: realRenderer + '\n' + (() => {
      const library = (window as any).$3Dmol;
      const models = (window as unknown as TestWindow).moleculeTestModels = new WeakMap();
      (window as any).$3Dmol = {
        ...library,
        createViewer(element: HTMLElement, options: object) {
          const model = library.createViewer(element, options);
          models.set(element.closest('[data-molecule-viewer]')!, model);
          return model;
        },
      };
    }).toString().replace(/^/, '(') + ')();',
  }));
}

function structure(root: Locator) {
  return root.evaluate((element) => (window as unknown as TestWindow).LivewireMolecule.getStructure(element));
}

async function expectModel(root: Locator, atoms?: string[]) {
  await expect(root.locator('canvas')).toHaveCount(1, { timeout: 15_000 });
  await expect(root.locator('canvas')).toBeVisible();
  await expect.poll(() => root.evaluate((element) => {
    const model = (window as unknown as TestWindow).moleculeTestModels?.get(element);
    const gl = model?.renderer?.getContext();
    return {
      atoms: model?.getModel()?.selectedAtoms({}).map((atom) => atom.elem).sort() || [],
      webgl: !!gl && !gl.isContextLost() && gl.drawingBufferWidth > 0 && gl.drawingBufferHeight > 0,
    };
  })).toMatchObject({
    atoms: atoms ?? expect.arrayContaining([expect.any(String)]),
    webgl: true,
  });
}

async function clickAndCommit(page: Page, name: string) {
  const [response] = await Promise.all([
    page.waitForResponse(isUpdate),
    page.getByRole('button', { name, exact: true }).click(),
  ]);
  expect(response.ok()).toBe(true);
  await response.finished();
  return response;
}

test.beforeEach(async ({ page }) => {
  await pinnedRenderer(page);
  await page.addInitScript(() => {
    const state = window as unknown as TestWindow;
    state.cspViolations = [];
    document.addEventListener('securitypolicyviolation', (event) => state.cspViolations.push(event.violatedDirective));
  });
});

test('updates committed raw SDF with real atoms and destroys the superseded viewer', async ({ page }) => {
  const pageErrors: string[] = [];
  page.on('pageerror', (error) => pageErrors.push(error.message));
  await page.goto('/rerenders');
  const root = page.locator(viewer);
  await expectModel(root, ['C', 'C', 'O']);
  const old = await root.evaluateHandle((element) => (window as unknown as TestWindow).moleculeTestModels.get(element));
  const source = page.getByLabel('Molecule', { exact: true });
  const id = await root.getAttribute('wire:id');

  await root.evaluate((element) => (element as any).$wire.$set('sdf', 'optimistic edit', false));
  expect((await structure(root)).text).toContain('Ethanol');
  await root.evaluate((element) => (element as any).$wire.$set('sdf', (element as any).__livewire.canonical.sdf, false));

  await source.selectOption('carbon-dioxide');
  await expectModel(root, ['C', 'O', 'O']);
  await expect.poll(() => old.evaluate((model) => model?.isDestroyed())).toBe(true);
  await old.dispose();
  expect((await structure(root)).text).toContain('Carbon dioxide');

  await source.selectOption('missing');
  await expect(root.getByText('No molecule identifier provided.', { exact: false })).toBeVisible();
  await expect(root.locator('canvas')).toHaveCount(0);

  await source.selectOption('ethanol');
  await expectModel(root, ['C', 'C', 'O']);
  await expect(root).toHaveAttribute('wire:id', id!);
  expect(pageErrors).toEqual([]);
});

test('keeps identifier bytes outside Livewire under nonce-based CSP', async ({ page }) => {
  const downloads: string[] = [];
  page.on('request', (request) => {
    if (request.url().includes(content)) downloads.push(request.url());
  });
  const initial = await page.goto('/qualification');
  expect(initial?.ok()).toBe(true);
  const root = page.locator(viewer);
  await expectModel(root);
  const result = await structure(root);
  expect(result.format).toBe('pdb');
  expect(result.text).toMatch(/^HEADER/);
  expect(await initial?.text()).not.toContain(result.text.slice(0, 18));
  expect(downloads).toHaveLength(1);

  const controls = ['Change style', 'Change mode', 'Change width', 'Update counter'];
  for (const control of controls) {
    const response = await clickAndCommit(page, control);
    expect(response.request().postDataBuffer()!.length).toBeLessThan(16 * 1024);
    expect((await response.body()).length).toBeLessThan(16 * 1024);
    expect(await response.text()).not.toContain(result.text.slice(0, 18));
  }

  await page.getByLabel('Lower priority source').fill('CCCC');
  await page.getByLabel('Lower priority source').blur();
  await expect.poll(() => root.evaluate((el) => (el as any).__livewire.canonical.smiles)).toBe('CCCC');
  expect(downloads).toHaveLength(1);
  await expect(root).toHaveCSS('width', /^(\d+\.)?\d+px$/);

  await page.getByLabel('Molecule', { exact: true }).selectOption('BAD');
  await expect(root.getByText('The structure must contain valid UTF-8 PDB or SDF text.')).toBeVisible();
  await expect(root.locator('canvas')).toHaveCount(0);
  await page.getByLabel('Molecule', { exact: true }).selectOption('4HHB');
  await expectModel(root);

  await root.evaluate((el) => (el as any).$wire.$call('refresh'));
  await expectModel(root);
  expect(downloads).toHaveLength(4);
  expect(await page.evaluate(() => (window as unknown as TestWindow).cspViolations)).toEqual([]);
  await expect(page.locator('script[data-molecule-runtime]')).toHaveCount(1);
  await expect(page.locator('script[data-molecule-vendor]')).toHaveCount(1);
  expect(await page.locator('script[data-molecule-vendor]').getAttribute('integrity')).toBeNull();
});

test('holds stale responses behind a barrier and renders only the current generation', async ({ page }) => {
  const urls: string[] = [];
  let releaseFirst!: () => void;
  const first = new Promise<void>((resolve) => { releaseFirst = resolve; });
  await page.route('**/_molecule/structure/*', async (route) => {
    const requestNumber = urls.push(route.request().url());
    const response = await route.fetch();
    if (requestNumber === 1) await first;
    await route.fulfill({ response }).catch(() => {});
  });

  await page.goto('/qualification');
  const root = page.locator(viewer);
  await expect.poll(() => urls.length).toBe(1);
  const waiting = root.evaluate((element) => (window as unknown as TestWindow).LivewireMolecule
    .getStructure(element).then(() => 'loaded', (error) => error.code));
  await page.getByLabel('Molecule', { exact: true }).selectOption('6VXX');
  await expectModel(root);
  expect(await waiting).toBe('superseded');
  const middle = await structure(root);
  releaseFirst();
  await page.getByLabel('Molecule', { exact: true }).selectOption('4HHB');
  await expect.poll(async () => (await structure(root)).text).not.toBe(middle.text);
  expect(urls).toHaveLength(3);
  await expectModel(root);
});

test('waits for lazy intersection and cleans up during navigation and history traversal', async ({ page }) => {
  test.setTimeout(60_000);
  const urls: string[] = [];
  page.on('request', (request) => {
    if (request.url().includes(content)) urls.push(request.url());
  });
  await page.goto('/qualification?scenario=lazy');
  expect(urls).toHaveLength(0);
  await Promise.all([
    page.waitForResponse(isUpdate),
    page.getByLabel('Molecule', { exact: true }).selectOption('6VXX'),
  ]);
  expect(urls).toHaveLength(0);
  await page.locator('.qualification-spacer').evaluate((element) => window.scrollTo(0, element.getBoundingClientRect().bottom));
  const root = page.locator(viewer);
  await expectModel(root);
  expect(urls).toHaveLength(1);
  expect((await structure(root)).text).toContain('6VXX');
  const old = await root.evaluateHandle((element) => (window as unknown as TestWindow).moleculeTestModels.get(element));

  await page.getByRole('link', { name: 'Empty page' }).click();
  await expect(root).toHaveCount(0);
  await expect.poll(() => old.evaluate((model) => model?.isDestroyed())).toBe(true);
  await old.dispose();
  await page.getByRole('link', { name: 'Viewers', exact: true }).click();
  await expectModel(root);
  await page.goBack();
  await expect(root).toHaveCount(0);
  await page.goForward();
  await expectModel(root);
  for (let revisit = 0; revisit < 3; revisit++) {
    await page.getByRole('link', { name: 'Empty page' }).click();
    await expect(root).toHaveCount(0);
    await page.getByRole('link', { name: 'Viewers', exact: true }).click();
    await expectModel(root);
  }
  await expect(page.locator('script[data-molecule-runtime]')).toHaveCount(1);
  await expect(page.locator('script[data-molecule-vendor]')).toHaveCount(1);
  expect(await page.evaluate(() => (window as unknown as TestWindow).cspViolations)).toEqual([]);
});

test('mounts deferred viewers and introduces the runtime from an initially empty page', async ({ page }) => {
  await page.goto('/qualification?scenario=defer');
  await expectModel(page.locator(viewer));

  await page.goto('/qualification?scenario=empty');
  await expect(page.locator('script[data-molecule-runtime]')).toHaveCount(0);
  await page.getByRole('link', { name: 'Viewers', exact: true }).click();
  await expectModel(page.locator(viewer));
  expect(await page.evaluate(() => (window as unknown as TestWindow).cspViolations)).toEqual([]);
});

test('uses a source committed while the isolated lazy resume is in flight', async ({ page }) => {
  let released!: () => void;
  let started!: () => void;
  const hold = new Promise<void>((resolve) => { released = resolve; });
  const resume = new Promise<void>((resolve) => { started = resolve; });
  await page.route('**/update', async (route) => {
    if (route.request().postData()?.includes('__lazyLoad')) {
      started();
      await hold;
    }
    await route.continue();
  });

  await page.goto('/qualification?scenario=lazy');
  await page.locator('.qualification-spacer').evaluate((element) => window.scrollTo(0, element.getBoundingClientRect().bottom));
  await resume;
  try {
    // Run the real Livewire parent interaction while the isolated child request is held.
    await Promise.all([
      page.waitForResponse((response) => isUpdate(response)
        && response.request().postData()?.includes('6VXX') === true, { timeout: 10_000 }),
      page.getByLabel('Molecule', { exact: true }).selectOption('6VXX'),
    ]);
  } finally {
    released();
  }
  const root = page.locator(viewer);
  await expectModel(root);
  expect((await structure(root)).text).toContain('6VXX');
});

test('counts raw lazy mount parameters separately from the committed child state', async ({ page }) => {
  const downloads: string[] = [];
  page.on('request', (request) => {
    if (request.url().includes(content)) downloads.push(request.url());
  });
  await page.goto('/qualification?scenario=lazy-raw');
  const mount = await page.locator('[x-intersect]').getAttribute('x-intersect');
  expect(Buffer.from(mount!.match(/'([^']+)'/)![1], 'base64').toString('utf8')).toContain('MOLECULE-TEST-Ethanol');
  await page.locator('.qualification-spacer').evaluate((element) => window.scrollTo(0, element.getBoundingClientRect().bottom));
  const root = page.locator(viewer);
  await expectModel(root, ['C', 'C', 'O']);
  expect(await root.evaluate((element) => Object.values((element as any).__livewire.snapshot.data)
    .filter((value) => typeof value === 'string' && value.includes('MOLECULE-TEST-Ethanol')).length)).toBe(1);
  expect(downloads).toHaveLength(0);
});

test('keeps reference bytes out of the snapshot and reauthorizes on refresh and history', async ({ page }) => {
  const initial = await page.goto('/qualification?scenario=reference');
  const root = page.locator(viewer);
  await expectModel(root, ['C', 'C', 'O']);
  expect((await structure(root)).text.length).toBeGreaterThan(400 * 1024);
  expect(await initial?.text()).not.toContain('MOLECULE-TEST-Ethanol');
  const result = await clickAndCommit(page, 'Revoke access');
  expect((await result.body()).length).toBeLessThan(16 * 1024);
  await root.evaluate((el) => (el as any).$wire.$call('refresh'));
  await expect(root.getByText('This structure is unavailable.', { exact: false })).toBeVisible();
  await expect(root.locator('canvas')).toHaveCount(0);
  await page.getByRole('link', { name: 'Empty page' }).click();
  await expect(root).toHaveCount(0);
  await page.goBack();
  await expect(root.getByText('This structure is unavailable.', { exact: false })).toBeVisible();
});

test('bounds the download pool and releases removed controllers', async ({ page }) => {
  test.setTimeout(60_000);
  let requests = 0;
  let active = 0;
  let maximum = 0;
  await page.route('**/_molecule/structure/*', async (route) => {
    requests++;
    maximum = Math.max(maximum, ++active);
    const response = await route.fetch();
    await new Promise((resolve) => setTimeout(resolve, 50));
    active--;
    await route.fulfill({ response });
  });
  await page.goto('/qualification?count=20');
  const roots = page.locator(viewer);
  await expect(roots.locator('canvas')).toHaveCount(20, { timeout: 35_000 });
  expect(requests).toBe(20);
  expect(maximum).toBeLessThanOrEqual(4);
  const first = await roots.first().evaluateHandle((element) => (window as unknown as TestWindow).moleculeTestModels.get(element));
  await clickAndCommit(page, 'Toggle viewers');
  await expect(roots).toHaveCount(0);
  await expect.poll(() => first.evaluate((model) => model?.isDestroyed())).toBe(true);
  await first.dispose();
});

test('renders under a touch profile and handles a tap on the live canvas', async ({ page, isMobile }) => {
  test.skip(!isMobile, 'Requires a touch emulation profile');
  await page.goto('/qualification?scenario=raw');
  const root = page.locator(viewer);
  await expectModel(root, ['C', 'C', 'O']);
  await root.locator('canvas').tap();
  await clickAndCommit(page, 'Change style');
  await expectModel(root, ['C', 'C', 'O']);
});

test('keeps a raw prop once in child state and preserves the aggregate Livewire cap', async ({ page }) => {
  await page.goto('/qualification?scenario=raw');
  const root = page.locator(viewer);
  await expectModel(root, ['C', 'C', 'O']);
  const values = await root.evaluate((el) => Object.values((el as any).__livewire.snapshot.data));
  expect(values.filter((value) => typeof value === 'string' && value.includes('MOLECULE-TEST-Ethanol'))).toHaveLength(1);

  await page.goto('/qualification?scenario=oversize-raw&count=2');
  await expect(root.locator('canvas')).toHaveCount(2);
  const [response] = await Promise.all([
    page.waitForResponse(isUpdate),
    page.getByRole('button', { name: 'Update counter', exact: true }).click(),
  ]);
  expect(response.request().postDataBuffer()!.length).toBeGreaterThan(1_048_576);
  expect(response.ok()).toBe(false);
});

test('cancels startup on unmount before the vendor script arrives', async ({ page }) => {
  let release!: () => void;
  const barrier = new Promise<void>((resolve) => { release = resolve; });
  const vendorStarted = page.waitForRequest(cdn);
  await page.route(cdn, async (route) => {
    await barrier;
    await route.fallback();
  });
  await page.goto('/qualification', { waitUntil: 'domcontentloaded' });
  await vendorStarted;
  const root = page.locator(viewer);
  await expect(root.getByText('Loading molecule…')).toBeVisible();
  await clickAndCommit(page, 'Toggle viewers');
  await expect(root).toHaveCount(0);
  release();
  await clickAndCommit(page, 'Toggle viewers');
  await expectModel(root);
});

test('limits a decoded download before rendering it', async ({ page }) => {
  await page.route('**/_molecule/structure/*', (route) => route.fulfill({
    headers: { 'x-molecule-format': 'pdb' },
    contentType: 'text/plain',
    body: 'x'.repeat(8 * 1024 * 1024 + 1),
  }));
  await page.goto('/qualification');
  const root = page.locator(viewer);
  await expect(root.getByText('The structure exceeds the 8 MiB limit.')).toBeVisible();
  await expect(root.locator('canvas')).toHaveCount(0);
});

test('enforces CSP against inline script and eval canaries', async ({ page }) => {
  await page.goto('/qualification?canary=1');
  await expectModel(page.locator(viewer));
  await expect.poll(() => page.evaluate(() => (window as unknown as TestWindow).cspViolations)).toContain('script-src-elem');
  expect(await page.evaluate(() => (window as unknown as TestWindow).untrustedInlineRan)).toBeUndefined();
  expect(await page.evaluate(() => (window as unknown as TestWindow).canaryEvalBlocked)).toBe(true);
});

test('surfaces a blocked script and retries when it becomes available', async ({ page }) => {
  const block = (route: any) => route.abort();
  await page.route(cdn, block);
  await page.goto('/qualification');
  const root = page.locator(viewer);
  await expect(root.getByText('Failed to load 3Dmol.js.', { exact: false })).toBeVisible();
  await page.unroute(cdn, block);
  await root.getByRole('button', { name: 'Retry' }).click();
  await expectModel(root);
});

test('renders with exact SRI bytes from the pin and a same-origin mirror, and with a bundled global', async ({ page }) => {
  await page.unroute(cdn);
  await page.route(cdn, (route) => route.fulfill({
    contentType: 'application/javascript',
    headers: { 'access-control-allow-origin': '*' },
    path: bundle,
  }));

  for (const mode of ['pinned-sri', 'mirror', 'bundled', 'wrong-sri']) {
    await page.goto('/qualification?vendor=' + mode);
    const root = page.locator(viewer);
    if (mode === 'wrong-sri') {
      await expect(root.getByText('Failed to load 3Dmol.js.', { exact: false })).toBeVisible();
      await expect(root.locator('canvas')).toHaveCount(0);
    } else {
      await expect(root.locator('canvas')).toBeVisible();
      expect((await structure(root)).format).toBe('pdb');
      if (mode !== 'bundled') {
        await expect(page.locator('script[data-molecule-vendor]')).toHaveAttribute('integrity', /^sha384-/);
      } else {
        await expect(page.locator('script[data-molecule-vendor]')).toHaveCount(0);
      }
      expect(await page.evaluate(() => (window as unknown as TestWindow).cspViolations)).toEqual([]);
    }
  }
});
