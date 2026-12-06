'use strict';
const fs = require('node:fs'),
  path = require('node:path');
const { chromium } = require(
  process.env.COREVIA_PLAYWRIGHT || '../../tools/node_modules/playwright-core',
);
let browser;
(async () => {
  browser = await chromium.launch({
    headless: true,
    channel: process.platform === 'win32' ? 'chrome' : undefined,
  });
  const page = await browser.newPage({ viewport: { width: 1365, height: 900 } });
  page.setDefaultTimeout(15000);
  const origin = process.env.APP_URL,
    out = process.env.ADMIN_EVIDENCE_DIR;
  fs.mkdirSync(out, { recursive: true });
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => {
    if (m.type() === 'error' && /content security policy|refused to|uncaught/i.test(m.text()))
      errors.push(m.text());
  });
  await page.goto(origin + '/admin/login');
  await page.getByLabel('Email', { exact: true }).fill('admin@example.test');
  await page.getByLabel('Password', { exact: true }).fill(process.env.ADMIN_TEST_SECRET);
  await Promise.all([
    page.waitForURL(origin + '/admin'),
    page.getByRole('button', { name: 'Sign in', exact: true }).click(),
  ]);
  await page.setViewportSize({ width: 390, height: 844 });
  const menu = page.getByRole('button', { name: 'Menu', exact: true });
  await menu.waitFor();
  if ((await menu.getAttribute('aria-expanded')) !== 'false')
    throw Error('Mobile menu should start collapsed.');
  await menu.click();
  if ((await menu.getAttribute('aria-expanded')) !== 'true')
    throw Error('Mobile navigation did not open.');
  const nav = page.getByRole('navigation', { name: 'Administration', exact: true });
  await nav.getByRole('link', { name: 'Users', exact: true }).focus();
  await page.keyboard.press('Escape');
  if (
    (await menu.getAttribute('aria-expanded')) !== 'false' ||
    !(await menu.evaluate((el) => el === document.activeElement))
  )
    throw Error('Mobile Escape/focus restoration failed.');
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
    throw Error('Mobile navigation overflow.');
  await page.screenshot({ path: path.join(out, 'mobile-navigation.png'), fullPage: true });
  await page.setViewportSize({ width: 1365, height: 900 });
  await page.goto(origin + '/admin/users');
  await page.getByLabel('Search email', { exact: true }).fill('no-such-account.invalid');
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Search', exact: true }).click(),
  ]);
  await page.getByText('No users match your search.', { exact: false }).waitFor();
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('link', { name: 'Clear search', exact: true }).click(),
  ]);
  const token = await page.locator('input[name=_token]').first().inputValue();
  const email = 'delete-' + Date.now() + '@example.test';
  const created = await page.request.post(origin + '/admin/api/users', {
    headers: { 'X-CSRF-Token': token },
    data: {
      name: '<img src=x onerror=alert(1)>',
      email,
      password: 'Disposable-delete-fixture-403!',
      roles: ['viewer'],
      active: true,
    },
  });
  if (created.status() !== 201) throw Error('Disposable confirmation account was not created.');
  const id = (await created.json()).data.id;
  await page.reload();
  const row = page.locator('tbody tr').filter({ hasText: email });
  if (await row.locator('img').count()) throw Error('Account markup was not escaped.');
  const deletion = row.getByRole('button', { name: 'Delete user', exact: true });
  await deletion.click();
  const dialog = page.getByRole('dialog', { name: 'Confirm deletion', exact: true });
  await dialog.waitFor();
  if (
    !(await dialog
      .getByRole('button', { name: 'Cancel', exact: true })
      .evaluate((el) => el === document.activeElement))
  )
    throw Error('Destructive dialog should focus Cancel first.');
  await page.screenshot({ path: path.join(out, 'confirmation.png'), fullPage: true });
  await page.keyboard.press('Escape');
  await dialog.waitFor({ state: 'hidden' });
  if ((await page.request.get(origin + '/admin/api/users/' + id)).status() !== 200)
    throw Error('Cancel performed a deletion.');
  await deletion.click();
  await Promise.all([
    page.waitForNavigation(),
    dialog.getByRole('button', { name: 'Delete', exact: true }).click(),
  ]);
  if ((await page.request.get(origin + '/admin/api/users/' + id)).status() !== 404)
    throw Error('Confirmed deletion did not reach the real backend.');
  await page.goto(origin + '/admin/settings');
  await page.getByLabel('Theme', { exact: true }).selectOption('midnight');
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Apply preset', exact: true }).click(),
  ]);
  await page.getByLabel('Primary color', { exact: true }).fill('#d946ef');
  await page.getByLabel('Navigation', { exact: true }).selectOption('topnav');
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Save settings', exact: true }).click(),
  ]);
  await page.reload();
  if (
    (await page.getByLabel('Primary color', { exact: true }).inputValue()) !== '#d946ef' ||
    (await page.locator('body.admin-layout-topnav').count()) !== 1
  )
    throw Error('Custom colors/layout were not preserved.');
  await page.screenshot({ path: path.join(out, 'custom-theme-topnav.png'), fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.getByRole('button', { name: 'Menu', exact: true }).click();
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
    throw Error('Topnav mobile overflow.');
  await page.screenshot({ path: path.join(out, 'topnav-mobile.png'), fullPage: true });
  if (errors.length) throw Error(errors.join('\n'));
  await browser.close();
  console.log(
    JSON.stringify({
      passed: true,
      mobile_navigation: true,
      keyboard_focus: true,
      real_confirmation_delete: true,
      empty_state: true,
      escaped_names: true,
      custom_theme_preserved: true,
      csp_errors: 0,
    }),
  );
})().catch(async (error) => {
  const secret = process.env.ADMIN_TEST_SECRET;
  console.error(secret ? String(error.message).replaceAll(secret, '[redacted]') : error.message);
  if (browser) await browser.close();
  process.exitCode = 1;
});
