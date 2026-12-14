import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';

// ADR-005 end to end with the simulator: real sign-in, booking, payment window and both accounts' bookings pages.
const PASSWORD = 'FlowTest12345';
const LAWYER = 'demo.lawyer1@demo.highepsilon.test';

function tinker(code) {
  const env = { ...process.env, APP_ENV: 'testing', MAIL_MAILER: 'array', BROADCAST_CONNECTION: 'log' };
  return execFileSync('php', ['-d', 'variables_order=EGPCS', 'artisan', 'tinker', `--execute=${code}`], { cwd: '../../portal/admin', env }).toString().trim();
}

async function signedIn(browser, email) {
  const page = await (await browser.newContext()).newPage();
  await page.goto('/login');
  await page.getByLabel('Email address').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: /Sign in/ }).click();
  await page.waitForURL('**/dashboard');
  return page;
}

async function bookAndPay(page, publicId, slot) {
  await page.goto('/lawyers/' + publicId);
  await page.locator(`form[action="/slots/${slot}/book"] button`).click();
  await page.getByRole('button', { name: /^Pay INR/ }).click();
  await page.locator('#pay-next').click();
  await page.waitForURL('**/bookings');
}

/** The Meet links on the signed-in person's upcoming bookings with one counterpart. */
async function links(page, name) {
  await page.goto('/bookings?when=upcoming&status=confirmed&mode=online');
  return page.locator('article', { hasText: name }).getByRole('link', { name: 'Join Google Meet' }).evaluateAll(a => a.map(x => x.href));
}

test('one Meet link per lawyer and client, shared by both and never by another pair', async ({ browser }) => {
  test.setTimeout(240_000); // five bookings pages, three sign-ins and the chat step
  const [publicId, ...slots] = tinker(`
    $l = DB::table('users')->where('email', '${LAWYER}')->first();
    DB::table('bookings')->where('lawyer_id', $l->id)->update(['status' => 'cancelled']);
    echo $l->public_id;
    foreach ([10, 11, 12] as $d) { $s = now()->addDays($d)->setTime(11, 0); echo ','.DB::table('availability_slots')->insertGetId(['user_id' => $l->id, 'starts_at' => $s, 'ends_at' => $s->copy()->addMinutes(30), 'mode' => 'online', 'fee_minor' => 50000, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]); }
  `).split(',');
  const one = await signedIn(browser, 'demo.client5@demo.highepsilon.test');
  const two = await signedIn(browser, 'demo.client6@demo.highepsilon.test');

  await bookAndPay(one, publicId, slots[0]);
  await bookAndPay(one, publicId, slots[1]);
  await bookAndPay(two, publicId, slots[2]);

  const first = await links(one, 'Lawyer:');
  const second = await links(two, 'Lawyer:');
  expect(first).toHaveLength(2);
  expect(new Set(first).size).toBe(1);
  if (process.env.MEET_DRIVER === 'google') expect(first[0]).toMatch(/^https:\/\/meet\.google\.com\//);
  expect(second).toHaveLength(1);
  expect(second[0]).not.toBe(first[0]);

  const lawyer = await signedIn(browser, LAWYER);
  expect(await links(lawyer, 'Vikram Yadav')).toEqual(first);
  expect(await links(lawyer, 'Farah Siddiqui')).toEqual(second);
  await lawyer.setViewportSize({ width: 1280, height: 900 });
  await lawyer.screenshot({ path: 'test-results/meet-lawyer.png', fullPage: true });

  // The lawyer replaces the leaked link; the client sees only the new one.
  await lawyer.locator('article', { hasText: 'Vikram Yadav' }).first().getByRole('button', { name: 'Get a new link' }).click();
  await expect(lawyer.getByText('A new meeting link is ready')).toBeVisible();
  const renewed = await links(one, 'Lawyer:');
  expect(renewed[0]).not.toBe(first[0]);
  expect(renewed[0]).not.toBe(second[0]);
  await expect(one.getByRole('button', { name: 'Get a new link' })).toHaveCount(0);
  // The lawyer sends the link in the consultation chat; the client can click it there.
  await lawyer.locator('article', { hasText: 'Vikram Yadav' }).first().locator('form[action^="/messages/booking/"] button').click();
  await lawyer.getByRole('button', { name: 'Send Google Meet link' }).click();
  await expect(lawyer.locator('.chat-message').last().getByRole('link')).toHaveAttribute('href', renewed[0]);
  const chat = lawyer.url();
  await one.goto(new URL(chat).pathname);
  await expect(one.locator('.chat-message').last().getByRole('link')).toHaveAttribute('href', renewed[0]);
  await expect(one.getByRole('button', { name: 'Send Google Meet link' })).toHaveCount(0);
  await one.goto('/bookings?when=upcoming&status=confirmed&mode=online');
  await one.setViewportSize({ width: 375, height: 812 });
  await one.screenshot({ path: 'test-results/meet-client-mobile.png', fullPage: true });
});
