import { defineConfig, devices } from '@playwright/test';
import { delimiter, resolve } from 'node:path';

const port = Number(process.env.PLAYWRIGHT_PORT ?? 8000);
const baseURL = `http://127.0.0.1:${port}`;

export default defineConfig({
  testDir: './tests/Browser',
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
        launchOptions: { args: ['--enable-unsafe-swiftshader'] },
      },
    },
  ],
  webServer: {
    command: `php vendor/bin/testbench serve --host=127.0.0.1 --port=${port}`,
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
