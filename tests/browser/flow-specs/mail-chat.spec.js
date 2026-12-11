import { test, expect } from '@playwright/test';

const PASSWORD = 'FlowTest12345';
const site = 'http://127.0.0.1:8001';
const stamp = Date.now();

/** Waits for a message to `email` in Mailpit whose body matches, and returns it with the matched text. */
async function mail(request, email, pattern) {
  let found;
  await expect.poll(async () => {
    const list = (await (await request.get('http://127.0.0.1:8025/api/v1/search?query=' + encodeURIComponent('to:' + email))).json()).messages || [];
    for (const entry of list) {
      const detail = await (await request.get('http://127.0.0.1:8025/api/v1/message/' + entry.ID)).json();
      const match = (detail.Text + ' ' + detail.HTML).replaceAll('&amp;', '&').match(pattern);
      if (match) { found = { link: match[0], subject: detail.Subject, from: detail.From.Address }; return true; }
    }
    return false;
  }, { timeout: 20000, message: `email to ${email} matching ${pattern}` }).toBe(true);
  return found;
}

async function signIn(page, email, password = PASSWORD) {
  for (let attempt = 0; attempt < 2; attempt++) {
    await page.goto('/login');
    await page.getByLabel('Email address').fill(email);
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByRole('button', { name: /Sign in/ }).click();
    await page.waitForLoadState('load');
    await expect(page.getByText('Too many').or(page.getByRole('link', { name: 'Notifications' })).first()).toBeVisible({ timeout: 15000 });
    if (!(await page.getByText('Too many').count())) return page.waitForURL('**/dashboard');
    await page.waitForTimeout(61000); // five sign-ins a minute per address is the real limit; the whole suite shares one
  }
}

async function register(page, type, email) {
  await page.goto('/register/' + type);
  await page.getByLabel('Full name').fill('Flow Test ' + type);
  await page.getByLabel('Mobile number').fill('9999999999');
  await page.getByLabel('Email address').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByLabel('Confirm password').fill(PASSWORD);
  await page.getByRole('button', { name: /Create account/ }).click();
  await expect(page.getByRole('heading', { name: 'Verify your email' })).toBeVisible();
}

for (const type of ['client', 'lawyer']) {
  test(`${type} registration emails a link that verifies the account`, async ({ page }) => {
    const email = `flow-${type}-${stamp}@example.test`;
    await register(page, type, email);
    const message = await mail(page.request, email, /http:\/\/127\.0\.0\.1:8001\/email\/verify\/[^\s<>"')\]]+/);
    expect(message.from).toBe('no-reply@highepsilon.com');
    expect((await page.request.get(message.link)).status()).toBe(200);
    await page.goto('/dashboard');
    await expect(page.getByRole('heading', { name: 'Verify your email' })).toHaveCount(0);
  });
}

test('forgot password emails a reset link and the new password works', async ({ page }) => {
  const email = 'demo.client2@demo.highepsilon.test';
  await page.goto('/forgot-password');
  await page.getByLabel('Email address').fill(email);
  await page.getByRole('button', { name: /Send recovery email/ }).click();
  const message = await mail(page.request, email, /http:\/\/127\.0\.0\.1:8001\/reset-password\/[^\s<>"')\]]+/);
  await page.goto(message.link);
  await page.getByLabel('Password', { exact: true }).fill('FlowReset12345');
  await page.getByLabel('Confirm password').fill('FlowReset12345');
  await page.getByRole('button', { name: /Reset password/ }).click();
  await expect(page).toHaveURL(/\/login/);
  await signIn(page, email, 'FlowReset12345');
});

test('a team invitation is emailed and its link opens account setup', async ({ page, browser }) => {
  await signIn(page, 'demo.lawyer1@demo.highepsilon.test');
  await page.goto('/practices');
  await page.locator('main a[href^="/practices/"]').first().click();
  const practice = page.url().match(/practices\/(\d+)/)[1];
  await page.goto(`/practices/${practice}/team`);
  const email = `flow-clerk-${stamp}@example.test`;
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Assigned role').selectOption('clerk');
  await page.getByRole('button', { name: 'Reserve eligible invitation' }).click();
  await expect(page.getByText(email)).toBeVisible();

  const message = await mail(page.request, email, /http:\/\/127\.0\.0\.1:8001\/team\/setup\/[^\s<>"')\]]+/);
  expect(message.subject).toBe('HighEpsilon team invitation');
  const invitee = await (await browser.newContext({ baseURL: site })).newPage();
  await invitee.goto(message.link);
  await invitee.getByLabel('Name').fill('Flow Test Clerk');
  await invitee.getByLabel('Mobile').fill('9999999999');
  await invitee.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await invitee.getByLabel('Confirm password').fill(PASSWORD);
  await invitee.getByRole('button', { name: 'Create staff account' }).click();
  const verify = await mail(invitee.request, email, /http:\/\/127\.0\.0\.1:8001\/email\/verify\/[^\s<>"')\]]+/);
  expect((await invitee.request.get(verify.link)).status()).toBe(200);
});

test('a notice is shown in the app and emailed', async ({ page, browser }) => {
  await signIn(page, 'demo.lawyer2@demo.highepsilon.test');
  await page.goto('/bookings');
  await page.getByRole('button', { name: 'Add as my client' }).first().click();
  const client = 'demo.client4@demo.highepsilon.test';
  const message = await mail(page.request, client, /Your lawyer asked to link with you/);
  expect(message.subject).toBe('HighEpsilon notification');
  const other = await (await browser.newContext({ baseURL: site })).newPage();
  await signIn(other, client);
  await other.goto('/notifications');
  await expect(other.getByText('Your lawyer asked to link with you.', { exact: false })).toBeVisible();
});

test('chat messages arrive instantly both ways and raise a notification', async ({ browser }) => {
  test.setTimeout(240000);
  const client = await (await browser.newContext({ baseURL: site })).newPage();
  const lawyer = await (await browser.newContext({ baseURL: site })).newPage();
  const errors = [];
  for (const page of [client, lawyer]) {
    page.on('pageerror', (e) => errors.push(e.message));
  }
  await signIn(client, 'demo.client1@demo.highepsilon.test');
  await client.goto('/messages');
  await client.getByRole('button', { name: 'Open chat' }).first().click();
  await client.waitForURL(/\/messages\/\d+/);
  const path = new URL(client.url()).pathname;
  await expect(client.locator('#chat-state')).toHaveText('Live updates connected.', { timeout: 15000 });

  await signIn(lawyer, 'demo.lawyer1@demo.highepsilon.test');
  await lawyer.goto(path);
  await expect(lawyer.locator('#chat-state')).toHaveText('Live updates connected.', { timeout: 15000 });

  // The fallback poll runs every 8 s (32 s while live), so arrival within 4 s proves the live connection delivered it.
  const send = async (from, to, text) => {
    await from.locator('#chat-body').fill(text);
    const started = Date.now();
    await from.getByRole('button', { name: 'Send' }).click();
    await expect(to.locator('#chat-log')).toContainText(text, { timeout: 4000 });
    console.log(`"${text}" delivered in ${Date.now() - started} ms`);
  };
  await send(client, lawyer, 'Hello from the client ' + stamp);
  await send(lawyer, client, 'Reply from the lawyer ' + stamp);
  await send(client, lawyer, 'Second client message ' + stamp);

  await lawyer.goto('/notifications');
  await expect(lawyer.getByText('You have a new message.').first()).toBeVisible();
  await lawyer.reload();
  await lawyer.goto(path);
  await expect(lawyer.locator('#chat-log')).toContainText('Second client message ' + stamp);
  expect(errors).toEqual([]);
});

test('an outsider cannot open someone else\'s conversation', async ({ page }) => {
  await signIn(page, 'demo.client3@demo.highepsilon.test');
  expect((await page.goto('/messages/1')).status()).toBe(404);
});
