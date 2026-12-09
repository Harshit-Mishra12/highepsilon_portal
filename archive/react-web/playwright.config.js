import { defineConfig } from '@playwright/test';
export default defineConfig({
  testDir: './tests', workers: 1, timeout: 45000,
  use: { baseURL: 'http://127.0.0.1:8001', browserName: 'chromium', channel: process.platform === 'win32' ? 'msedge' : undefined },
  webServer: { command: 'php artisan serve --host=127.0.0.1 --port=8001 --env=testing --no-reload', cwd: '../backend',
    env: { APP_ENV: 'testing' }, url: 'http://127.0.0.1:8001/up', reuseExistingServer: false },
});
