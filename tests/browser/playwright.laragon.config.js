import { defineConfig } from '@playwright/test';
export default defineConfig({
  testDir: './laragon-specs', workers: 1, timeout: 90000,
  use: { baseURL: 'http://127.0.0.1:8080', browserName: 'chromium', channel: process.platform === 'win32' ? 'msedge' : undefined },
});
