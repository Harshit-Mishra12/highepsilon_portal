import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';

// Runs inside the Admin project (the backend): the Website has no database.
const php = (code, ...args) => execFileSync('php', ['-r', code, ...args], { cwd: '../../portal/admin', env: { ...process.env, APP_ENV: 'testing' } }).toString().trim();
// Unnamed `throttle:` limits share one counter per visitor address, so earlier steps can use up the login allowance; start the login steps fresh.
const resetLimits = () => execFileSync('php', ['artisan', 'cache:clear'], { cwd: '../../portal/admin', env: { ...process.env, APP_ENV: 'testing' } });
const BOOT = String.raw`require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  if(!str_contains(config('database.connections.'.config('database.default').'.database'),'_test'))exit(2);`;

test('Website (thin client) and Admin keep separate sessions on one backend', async ({ page, context }) => {
  const errors = []; page.on('pageerror', (e) => errors.push(e.message));
  await page.goto('/register/client');
  await expect(page.getByRole('heading', { name: 'Create your account' })).toBeVisible();
  expect((await page.request.post('/register', { data: {} })).status()).toBe(419); // CSRF protects the Website form
  const suffix = Date.now(), email = `client-${suffix}@example.test`, adminEmail = `admin-${suffix}@example.test`;
  await page.getByLabel('Full name').fill('Browser Client');
  await page.getByLabel('Mobile number').fill('9999999999');
  await page.getByLabel('Email address').fill(email);
  await page.getByLabel('Password', { exact: true }).fill('BrowserClient12345');
  await page.getByLabel('Confirm password').fill('BrowserClient12345');
  await page.getByRole('button', { name: /Create account/ }).click();
  await expect(page.getByRole('heading', { name: 'Verify your email' })).toBeVisible();

  // The account exists in the backend database, not in the Website.
  expect(php(BOOT + String.raw`echo HighEpsilon\Platform\Models\User::where('email',$argv[1])->exists()?'yes':'no';`, email)).toBe('yes');
  const relative = php(BOOT + String.raw`$u=HighEpsilon\Platform\Models\User::where('email',$argv[1])->firstOrFail();
    $admin=new HighEpsilon\Platform\Models\User(['name'=>'Synthetic Browser Admin','email'=>$argv[2],'password'=>'BrowserAdmin12345']);
    $admin->forceFill(['account_type'=>'admin','admin_role'=>'super_admin','account_status'=>'active','email_verified_at'=>now()])->save();
    echo Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify',now()->addMinutes(5),['id'=>$u->id,'hash'=>sha1($u->email)],false);`, email, adminEmail);
  const link = relative.replace('/api/v1', ''); // the Website forwards this path, with its signature, to the backend
  expect((await page.request.get(link)).status()).toBe(200);
  expect((await page.request.get(link)).status()).toBe(409); // a link works once
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Hello, Browser Client' })).toBeVisible();
  expect((await page.request.get('/api/admin/v1/admin/applications')).status()).toBe(404); // Admin routes are not on the Website

  const admin = await context.newPage();
  await admin.goto('http://127.0.0.1:8003/login');
  await admin.getByLabel('Email address').fill(email);
  await admin.getByLabel('Password', { exact: true }).fill('BrowserClient12345');
  await admin.getByRole('button', { name: /Sign in/ }).click();
  await expect(admin.getByRole('alert')).toContainText('credentials could not be verified'); // a client cannot enter Admin
  await admin.getByLabel('Email address').fill(adminEmail);
  await admin.getByLabel('Password', { exact: true }).fill('BrowserAdmin12345');
  await admin.getByRole('button', { name: /Sign in/ }).click();
  await expect(admin.getByRole('heading', { name: 'Platform overview' })).toBeVisible();
  const names = (await context.cookies()).map((c) => c.name);
  expect(names).toContain('highepsilon_website_session');
  expect(names).toContain('highepsilon_admin_session');
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Hello, Browser Client' })).toBeVisible();
  await page.setViewportSize({ width: 390, height: 844 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)).toBe(false);

  await page.setViewportSize({ width: 1280, height: 800 }); // the sign-out button sits in the drawer on phones
  await page.getByRole('button', { name: 'Sign out', exact: true }).click();
  resetLimits();
  await page.getByLabel('Email address').fill(adminEmail); // an Admin account cannot sign in on the Website
  await page.getByLabel('Password', { exact: true }).fill('BrowserAdmin12345');
  await page.getByRole('button', { name: /Sign in/ }).click();
  await expect(page.getByRole('alert')).toContainText('credentials could not be verified');
  await admin.reload();
  await expect(admin.getByRole('heading', { name: 'Platform overview' })).toBeVisible(); // signing out of the Website left Admin signed in
  expect(errors).toEqual([]);
});

test('API errors reach the browser in the standard shape', async ({ request }) => {
  const missing = await request.get('http://127.0.0.1:8003/api/v1/does-not-exist');
  expect(missing.status()).toBe(404);
  expect((await missing.json()).code).toBe('not_found');
  const anon = await request.get('http://127.0.0.1:8003/api/v1/dashboard');
  expect(anon.status()).toBe(401);
  expect((await anon.json()).code).toBe('unauthenticated');
});
