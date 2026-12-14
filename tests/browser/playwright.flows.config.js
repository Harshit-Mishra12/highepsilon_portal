import { defineConfig } from '@playwright/test';
import { readFileSync, existsSync } from 'node:fs';

// Email, chat and notification flows, end to end: real SMTP into Mailpit (127.0.0.1:1025/8025), a real Reverb server for
// instant chat, throwaway app servers and the isolated *_test database (wiped first). Needs MySQL and Mailpit running.
// Do not run at the same time as `php artisan test` in portal/admin or the other browser configs.
const file = '../../portal/admin/.env.testing';
const database = process.env.DB_DATABASE || (existsSync(file) ? readFileSync(file, 'utf8').match(/^DB_DATABASE=(.*)$/m)?.[1]?.trim() : null);
if (!database?.includes('_test')) throw new Error('Browser integration requires an isolated _test database (portal/admin/.env.testing).');

// REVERB_PUBLIC_PORT can point the browser at a WebSocket proxy in front of Reverb.
const reverb = {
  BROADCAST_CONNECTION: 'reverb', REVERB_APP_ID: 'flows', REVERB_APP_KEY: 'flowskey', REVERB_APP_SECRET: 'flowssecret',
  REVERB_HOST: '127.0.0.1', REVERB_PORT: '8090', REVERB_SCHEME: 'http', REVERB_PUBLIC_PORT: process.env.REVERB_PUBLIC_PORT || '8090',
};
const admin = {
  APP_ENV: 'testing', DB_DATABASE: database, QUEUE_CONNECTION: 'sync', PAYMENTS_DRIVER: 'simulated', PUSH_DRIVER: 'none', MEET_DRIVER: process.env.MEET_DRIVER || 'simulator',
  MAIL_MAILER: 'smtp', MAIL_HOST: '127.0.0.1', MAIL_PORT: '1025', MAIL_SCHEME: 'smtp', MAIL_USERNAME: '', MAIL_PASSWORD: '',
  MAIL_FROM_ADDRESS: 'no-reply@highepsilon.com', MAIL_FROM_NAME: 'HighEpsilon',
  WEBSITE_URL: 'http://127.0.0.1:8001', ADMIN_URL: 'http://127.0.0.1:8003', ...reverb,
};
const server = (cwd, port, env) => ({
  command: `php -d variables_order=EGPCS -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
  cwd, url: `http://127.0.0.1:${port}/up`, reuseExistingServer: false, env: { APP_ENV: 'testing', ...env },
});

export default defineConfig({
  testDir: './flow-specs', workers: 1, timeout: 90000, globalSetup: './flows-setup.js',
  use: { baseURL: 'http://127.0.0.1:8001', browserName: 'chromium', channel: process.platform === 'win32' ? 'msedge' : undefined },
  webServer: [
    server('../../portal/admin/public', 8003, admin),
    server('../../portal/website/public', 8001, {
      SESSION_DRIVER: 'file', CACHE_STORE: 'file', BACKEND_API_URL: 'http://127.0.0.1:8003/api/v1', ADMIN_URL: 'http://127.0.0.1:8003', WEBSITE_URL: 'http://127.0.0.1:8001',
    }),
    { command: 'php -d variables_order=EGPCS artisan reverb:start --host=127.0.0.1 --port=8090', cwd: '../../portal/admin', port: 8090, reuseExistingServer: false, env: admin },
  ],
});
