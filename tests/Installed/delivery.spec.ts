import { expect, test, type Locator, type Response } from '@playwright/test';

const viewer = '[data-molecule-viewer]';
const isDelivery = (response: Response) => response.url().includes('/_molecule/structure/');
const isCommit = (response: Response) => response.request().method() === 'POST' && response.url().endsWith('/update');

type ViewerRoot = HTMLElement & { $wire: { $call(action: string): Promise<unknown> } };
type Runtime = Window & {
  LivewireMolecule: { getStructure(root: Element): Promise<{ text: string; format: string }> };
};

const readStructure = (root: Locator) => root.evaluate((el) => (window as unknown as Runtime).LivewireMolecule.getStructure(el));
const refresh = (root: Locator) => root.evaluate((el) => (el as ViewerRoot).$wire.$call('refresh'));

test.beforeEach(async ({ page }) => {
  await page.route('https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js', route => route.fulfill({
    path: 'node_modules/3dmol/build/3Dmol-min.js',
    contentType: 'application/javascript',
  }));
});

test('delivers identifiers, changes sources and renews the grant across requests', async ({ page }) => {
  const [initial] = await Promise.all([page.waitForResponse(isDelivery), page.goto('/')]);
  expect(initial.status()).toBe(200);
  const root = page.locator(viewer);
  await expect(root.locator('canvas')).toBeVisible();
  await expect(page.locator('body')).toHaveAttribute('data-store', process.env.CACHE_STORE ?? 'database');
  if (process.env.MOLECULE_EXPECT_RESTRICTED_CACHE === '1') {
    await expect(page.locator('body')).toHaveAttribute('data-serializable-classes', 'false');
  }
  if (process.env.MOLECULE_EXPECT_CACHED_APP === '1') {
    await expect(page.locator('body')).toHaveAttribute('data-config-cached', 'yes');
    await expect(page.locator('body')).toHaveAttribute('data-routes-cached', 'yes');
  }
  expect((await readStructure(root)).text).toContain('4HHB');

  const [updated] = await Promise.all([
    page.waitForResponse(isDelivery),
    page.getByLabel('Structure').selectOption('6VXX'),
  ]);
  expect(updated.status()).toBe(200);
  expect((await readStructure(root)).text).toContain('6VXX');
  expect((await page.request.get(initial.url())).status()).toBe(404);

  const [renewed] = await Promise.all([page.waitForResponse(isDelivery), refresh(root)]);
  expect(renewed.status()).toBe(200);
  expect(renewed.url()).not.toBe(updated.url());
  expect((await readStructure(root)).text).toContain('6VXX');
});

test('delivers the committed parent source when the lazy child mounts', async ({ page }) => {
  const deliveries: string[] = [];
  page.on('response', response => {
    if (isDelivery(response)) deliveries.push(response.url());
  });
  await page.goto('/?lazy=1');
  const [commit] = await Promise.all([
    page.waitForResponse(isCommit),
    page.getByLabel('Structure').selectOption('6VXX'),
  ]);
  expect(commit.status()).toBe(200);
  expect(deliveries).toHaveLength(0);

  const [delivery] = await Promise.all([
    page.waitForResponse(isDelivery),
    page.locator('[data-spacer]').evaluate(el => window.scrollTo(0, el.getBoundingClientRect().bottom)),
  ]);
  expect(delivery.status()).toBe(200);
  const root = page.locator(viewer);
  await expect(root.locator('canvas')).toBeVisible();
  expect((await readStructure(root)).text).toContain('6VXX');
});

test('delivers an authenticated reference and denies it after revocation', async ({ page }) => {
  const [initial] = await Promise.all([page.waitForResponse(isDelivery), page.goto('/login')]);
  expect(initial.status()).toBe(200);
  const root = page.locator(viewer);
  await expect(root.locator('canvas')).toBeVisible();
  expect((await readStructure(root)).format).toBe('sdf');
  expect((await readStructure(root)).text).toContain('MOLECULE-TEST-Ethanol');

  const [commit] = await Promise.all([
    page.waitForResponse(isCommit),
    page.getByRole('button', { name: 'Revoke access' }).click(),
  ]);
  expect(commit.status()).toBe(200);

  const previous = await page.request.get(initial.url());
  expect(previous.status()).toBe(404);
  expect(await previous.text()).toBe('');
  const [denial] = await Promise.all([page.waitForResponse(isDelivery), refresh(root)]);
  expect(denial.status()).toBe(404);
  await expect(root.locator('canvas')).toHaveCount(0);
  await expect(root.getByText('This structure is unavailable.', { exact: false })).toBeVisible();
});
