import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';

test('Client activation, CSRF protection, single-use link, responsive view and logout', async ({ page }) => {
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.goto('/client');
  await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
  const denied = await page.request.post('/api/v1/register', { data: {} });
  expect(denied.status()).toBe(419);
  await page.getByRole('button', { name: 'Create an account', exact: true }).click();
  const email = `browser-smoke-${Date.now()}@example.test`;
  await page.getByLabel('Full name', { exact: true }).fill('Browser Smoke Client');
  await page.getByLabel('Mobile number').fill('9999999999');
  await page.getByLabel('Email address').fill(email);
  await page.getByLabel('Password', { exact: true }).fill('BrowserSmoke12345');
  await page.getByLabel('Confirm password').fill('BrowserSmoke12345');
  await page.getByRole('button', { name: /^Create account/ }).click();
  await expect(page.getByRole('heading', { name: 'Verify your email', exact: true })).toBeVisible();
  // Generate a real signed URL for a synthetic account in the isolated test database, without logging it.
  const script = String.raw`require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!str_contains(config('database.connections.'.config('database.default').'.database'), '_test')) { exit(2); }
    Illuminate\Support\Facades\URL::forceRootUrl('http://127.0.0.1:8001');
    $u=App\Models\User::where('email',$argv[1])->firstOrFail();
    echo Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify',now()->addMinutes(5),['id'=>$u->id,'hash'=>sha1($u->email)]);`;
  const link = execFileSync('php', ['-r', script, email], { cwd: '../backend', env: { ...process.env, APP_ENV: 'testing' } }).toString().trim();
  expect((await page.request.get(link)).status()).toBe(200);
  expect((await page.request.get(link)).status()).toBe(409);
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Your basic account is active', exact: true })).toBeVisible();
  await page.setViewportSize({ width: 390, height: 844 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)).toBe(false);
  await page.getByRole('button', { name: 'Sign out', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Welcome back', exact: true })).toBeVisible();
  expect(errors).toEqual([]);
});
