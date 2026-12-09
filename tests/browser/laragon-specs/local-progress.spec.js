import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

async function mailLink(request, email, pattern) {
  let result;
  await expect.poll(async () => {
    const response=await request.get('http://127.0.0.1:8025/api/v1/search?query='+encodeURIComponent('to:'+email));
    const list=(await response.json()).messages || [];
    for (const entry of list) {
      const detail=await (await request.get('http://127.0.0.1:8025/api/v1/message/'+entry.ID)).json();
      const match=(detail.Text+' '+detail.HTML).replaceAll('&amp;','&').match(pattern);
      if(match){result=match[0];return true;}
    }
    return false;
  },{timeout:20000}).toBe(true);
  return result;
}

test('Laragon Apache, MySQL, Mailpit, real verification/recovery and separate Admin login', async ({ page, context }) => {
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const email=`laragon-check-${Date.now()}@example.test`;
  await page.goto('/');await expect(page.getByRole('heading',{name:'Legal work, thoughtfully organised.'})).toBeVisible();
  await page.goto('/register/client');
  expect((await page.request.post('/register',{data:{}})).status()).toBe(419);
  await page.getByLabel('Full name').fill('Laragon Verification Client');await page.getByLabel('Mobile number').fill('9999999999');
  await page.getByLabel('Email address').fill(email);await page.getByLabel('Password',{exact:true}).fill('LocalMailTest12345');
  await page.getByLabel('Confirm password').fill('LocalMailTest12345');await page.getByRole('button',{name:/Create account/}).click();
  await expect(page.getByRole('heading',{name:'Verify your email'})).toBeVisible();
  const verification=await mailLink(page.request,email,/http:\/\/127\.0\.0\.1:8080\/email\/verify\/[^\s<>"']+/);
  expect((await page.request.get(verification)).status()).toBe(200);
  expect((await page.request.get(verification)).status()).toBe(409);
  await page.goto('/dashboard');await expect(page.getByRole('heading',{name:'Your basic account is active'})).toBeVisible();
  await page.getByRole('button',{name:'Sign out',exact:true}).click();
  await page.getByRole('link',{name:'Forgot password?'}).click();await page.getByLabel('Email address').fill(email);
  await page.getByRole('button',{name:/Send recovery email/}).click();
  const recovery=await mailLink(page.request,email,/http:\/\/127\.0\.0\.1:8080\/reset-password\/[^\s<>"']+/);
  await page.goto(recovery);await page.getByLabel('Password',{exact:true}).fill('RecoveredLocal12345');
  await page.getByLabel('Confirm password').fill('RecoveredLocal12345');await page.getByRole('button',{name:/Reset password/}).click();
  await page.getByLabel('Email address').fill(email);await page.getByLabel('Password',{exact:true}).fill('RecoveredLocal12345');
  await page.getByRole('button',{name:/Sign in/}).click();await expect(page.getByRole('heading',{name:'Your basic account is active'})).toBeVisible();
  const access=readFileSync('../../portal/storage/local-setup/LOCAL-ACCESS.txt','utf8');
  const adminEmail=access.match(/^Email: (.*)$/m)?.[1], password=access.match(/^Password: (.*)$/m)?.[1];
  expect(adminEmail).toBeTruthy();expect(password).toBeTruthy();
  const admin=await context.newPage();await admin.goto('http://127.0.0.1:8082/login');
  await admin.getByLabel('Email address').fill(email);await admin.getByLabel('Password',{exact:true}).fill('RecoveredLocal12345');
  await admin.getByRole('button',{name:/Sign in/}).click();await expect(admin.getByRole('alert')).toContainText('credentials could not be verified');
  await admin.getByLabel('Email address').fill(adminEmail);await admin.getByLabel('Password',{exact:true}).fill(password);
  await admin.getByRole('button',{name:/Sign in/}).click();await expect(admin.getByRole('heading',{name:'Lawyer review queue'})).toBeVisible();
  await page.reload();await expect(page.getByRole('heading',{name:'Your basic account is active'})).toBeVisible();
  expect((await page.request.get('/api/v1/admin/applications')).status()).toBe(404);
  expect((await admin.request.post('http://127.0.0.1:8082/register',{data:{}})).status()).toBe(404);
  await page.setViewportSize({width:390,height:844});expect(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth)).toBe(false);
  await page.getByRole('button',{name:'Sign out',exact:true}).click();await admin.reload();
  await expect(admin.getByRole('heading',{name:'Lawyer review queue'})).toBeVisible();expect(errors).toEqual([]);
});

test('real scanned credential upload and Admin review of a synthetic local Lawyer account', async ({ page, context }) => {
  test.setTimeout(180000);
  const suffix=Date.now(), email=`laragon-lawyer-${suffix}@example.test`, name=`Synthetic QA Lawyer ${suffix} (not a professional)`;
  await page.goto('/register/lawyer');
  await page.getByLabel('Full name').fill(name);await page.getByLabel('Mobile number').fill('9999999999');
  await page.getByLabel('Email address').fill(email);await page.getByLabel('Password',{exact:true}).fill('LocalLawyerTest12345');
  await page.getByLabel('Confirm password').fill('LocalLawyerTest12345');await page.getByRole('button',{name:/Create account/}).click();
  await expect(page.getByRole('heading',{name:'Verify your email'})).toBeVisible();
  const link=await mailLink(page.request,email,/http:\/\/127\.0\.0\.1:8080\/email\/verify\/[^\s<>"']+/);
  expect((await page.request.get(link)).status()).toBe(200);await page.goto('/dashboard');
  await page.getByLabel('Bar Council',{exact:true}).fill('SYNTHETIC LOCAL QA — NOT REAL CREDENTIALS');
  await page.getByLabel('Enrolment number').fill('QA-ONLY-'+suffix);
  await page.getByLabel('Practice / firm name').fill('Synthetic local integration fixture');await page.getByLabel('City',{exact:true}).fill('Lucknow');
  await page.getByRole('button',{name:/Submit professional details/}).click();
  await page.getByLabel('Credential file').setInputFiles({name:'synthetic-test-image.png',mimeType:'image/png',buffer:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jCuoAAAAASUVORK5CYII=','base64')});
  await page.getByRole('button',{name:/Upload for safety scan/}).click();
  await expect(page.getByText(/synthetic-test-image\.png.*clean/)).toBeVisible({timeout:45000});
  const access=readFileSync('../../portal/storage/local-setup/LOCAL-ACCESS.txt','utf8');
  const admin=await context.newPage();await admin.goto('http://127.0.0.1:8082/login');
  await admin.getByLabel('Email address').fill(access.match(/^Email: (.*)$/m)[1]);await admin.getByLabel('Password',{exact:true}).fill(access.match(/^Password: (.*)$/m)[1]);
  await admin.getByRole('button',{name:/Sign in/}).click();
  await admin.locator('article').filter({hasText:name}).getByRole('link',{name:/Open application/}).click();
  const download=await admin.request.get(new URL(await admin.getByRole('link',{name:'Download for review'}).getAttribute('href'),admin.url()).toString());
  expect(download.status()).toBe(200);expect(download.headers()['cache-control']).toContain('no-store');
  await expect(admin.getByRole('heading',{name:'Record verification outcome'})).toBeVisible();
  await admin.getByRole('combobox').selectOption('approved');
  await admin.getByLabel('Verification details / reason').fill('Synthetic local integration test only: scanner and version-specific review flow verified. This is not a real professional approval.');
  const [reviewResponse]=await Promise.all([
    admin.waitForResponse(response=>response.request().method()==='POST' && /\/applications\/\d+\/decision/.test(response.url())),
    admin.getByRole('button',{name:/Record decision/}).click(),
  ]);
  expect(reviewResponse.status(),'HTML Admin review request should redirect after saving').toBe(302);
  await expect(admin.locator('.badge')).toHaveText('approved');await page.reload();
  await expect(page.locator('.status-grid')).toContainText('approved');
  await expect(page.getByText(/Professional actions require approved credentials/)).toBeVisible();
});
