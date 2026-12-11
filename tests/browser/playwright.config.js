import { defineConfig } from '@playwright/test';
import { readFileSync, existsSync } from 'node:fs';

// WEB-01: browser tests for the current architecture (ADR-003): the Admin project is the single backend with the database and API;
// the Website is a thin Blade client that calls it. Both run on PHP's built-in server with variables_order=EGPCS so the
// environment below reaches the apps. The Admin database must be an isolated *_test database: it is wiped before the run.
// Do not run these at the same time as `php artisan test` in portal/admin (same test database).
const file = '../../portal/admin/.env.testing';
const database = process.env.DB_DATABASE || (existsSync(file) ? readFileSync(file, 'utf8').match(/^DB_DATABASE=(.*)$/m)?.[1]?.trim() : null);
if (!database?.includes('_test')) throw new Error('Browser integration requires an isolated _test database (portal/admin/.env.testing).');
const server = (cwd, port, env) => ({
  command: `php -d variables_order=EGPCS -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
  cwd, url: `http://127.0.0.1:${port}/up`, reuseExistingServer: false, env: { APP_ENV: 'testing', ...env },
});
export default defineConfig({
  testDir: './specs', workers: 1, timeout: 90000, globalSetup: './global-setup.js',
  use: { baseURL: 'http://127.0.0.1:8001', browserName: 'chromium', channel: process.platform === 'win32' ? 'msedge' : undefined },
  webServer: [
    server('../../portal/admin/public', 8003, { DB_DATABASE: database, QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array' }),
    server('../../portal/website/public', 8001, { SESSION_DRIVER: 'file', CACHE_STORE: 'file', BACKEND_API_URL: 'http://127.0.0.1:8003/api/v1', ADMIN_URL: 'http://127.0.0.1:8003', WEBSITE_URL: 'http://127.0.0.1:8001' }),
  ],
});
