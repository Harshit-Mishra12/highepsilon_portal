import { defineConfig } from '@playwright/test';
import { readFileSync, existsSync } from 'node:fs';
const file = '../../portal/website/.env.testing';
const database = process.env.DB_DATABASE || (existsSync(file) ? readFileSync(file, 'utf8').match(/^DB_DATABASE=(.*)$/m)?.[1]?.trim() : null);
if (!database?.includes('_test')) throw new Error('Browser integration requires an isolated _test database.');
export default defineConfig({
  testDir: './specs', workers: 1, timeout: 60000,
  use: { baseURL: 'http://127.0.0.1:8001', browserName: 'chromium', channel: process.platform === 'win32' ? 'msedge' : undefined },
  webServer: [
    { command: 'php artisan serve --host=127.0.0.1 --port=8001 --env=testing --no-reload', cwd: '../../portal/website', env: { APP_ENV: 'testing', DB_DATABASE: database }, url: 'http://127.0.0.1:8001/up', reuseExistingServer: false },
    { command: 'php artisan serve --host=127.0.0.1 --port=8003 --env=testing --no-reload', cwd: '../../portal/admin', env: { APP_ENV: 'testing', DB_DATABASE: database }, url: 'http://127.0.0.1:8003/up', reuseExistingServer: false },
  ],
});
