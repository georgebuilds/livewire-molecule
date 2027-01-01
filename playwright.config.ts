import { defineConfig, devices } from '@playwright/test';
import { delimiter, resolve } from 'node:path';

const port = Number(process.env.PLAYWRIGHT_PORT ?? 8000);
const baseURL = `http://127.0.0.1:${port}`;
const chromium = { launchOptions: { args: ['--enable-unsafe-swiftshader'] } };
const installedApp = process.env.MOLECULE_INSTALLED_APP;

export default defineConfig({
  testDir: installedApp ? './tests/Installed' : './tests/Browser',
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: 'list',
  use: {
    baseURL,
    trace: 'retain-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: {
        ...devices['Desktop Chrome'],
        ...chromium,
      },
    },
    ...(!installedApp && process.env.MOLECULE_ALL_BROWSERS ? [
      { name: 'firefox', use: { ...devices['Desktop Firefox'] }, testMatch: 'workbench.spec.ts' },
      { name: 'webkit', use: { ...devices['Desktop Safari'] }, testMatch: 'workbench.spec.ts' },
      { name: 'android-emulation', use: { ...devices['Pixel 7'], ...chromium }, testMatch: 'workbench.spec.ts' },
      { name: 'ios-emulation', use: { ...devices['iPhone 15'] }, testMatch: 'workbench.spec.ts' },
    ] : []),
  ],
  webServer: {
    command: installedApp
      ? `php artisan serve --host=127.0.0.1 --port=${port} --no-reload`
      : `php vendor/bin/testbench serve --host=127.0.0.1 --port=${port}`,
    cwd: installedApp,
    env: {
      PHP_INI_SCAN_DIR: `${process.env.PHP_INI_SCAN_DIR ?? ''}${delimiter}${resolve('workbench/php')}`,
    },
    url: baseURL + '/?inline_only=1',
    reuseExistingServer: !process.env.CI,
    timeout: 120_000,
    stdout: 'ignore',
    stderr: 'pipe',
  },
});
