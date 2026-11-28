'use strict';
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.COREVIA_PLAYWRIGHT || '../../tools/node_modules/playwright-core');
let activeBrowser;
(async () => {
  const browser = await chromium.launch({ channel: process.env.COREVIA_BROWSER_CHANNEL || (process.platform === 'win32' ? 'chrome' : undefined), headless: true, timeout: 20000 });
  activeBrowser=browser;

  const page = await browser.newPage({ viewport: { width: 1365, height: 900 } });
  page.setDefaultTimeout(12000);
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  page.on('console', message => {
    if (message.type() === 'error' && /content security policy|refused to|uncaught/i.test(message.text())) errors.push(message.text());
  });
  const url = process.env.APP_URL;
  const out = process.env.ADMIN_EVIDENCE_DIR;
  fs.mkdirSync(out, { recursive: true });
  await page.goto(url + '/admin/login');
  await page.screenshot({ path: path.join(out, 'admin-login.png'), fullPage: true });
  await page.getByLabel('Email', { exact: true }).fill('admin@example.test');
  await page.getByLabel('Password', { exact: true }).fill(process.env.ADMIN_TEST_SECRET);
  await Promise.all([
    page.waitForURL(url + '/admin'),
    page.getByRole('button', { name: 'Sign in', exact: true }).click(),
  ]);
  if (await page.getByRole('heading', { name: 'Dashboard', exact: true }).count() !== 1) throw new Error('Real dashboard is missing.');
  await page.screenshot({ path: path.join(out, 'admin-dashboard-desktop.png'), fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(url + '/admin/users');
  if (await page.getByRole('link', { name: 'Create user', exact: true }).count() !== 1) throw new Error('User management is missing.');
  await page.screenshot({ path: path.join(out, 'admin-users-mobile.png'), fullPage: true });
  await page.goto(url + '/admin/settings');
  for (const theme of ['teal', 'blue', 'dark']) {
    await page.getByLabel('Theme', { exact: true }).selectOption(theme);
    await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Save settings', exact: true }).click()]);
    await page.reload();
    if (await page.getByLabel('Theme', { exact: true }).inputValue() !== theme) throw new Error('Theme did not persist after reload.');
    await page.screenshot({ path: path.join(out, 'admin-theme-' + theme + '.png'), fullPage: true });
  }
  // Exercise the real PHP multipart upload path, not a synthetic UploadedFile object.
  const image = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64');
  await page.locator('input[type=file][name=logo]').setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: image });
  await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Upload logo', exact: true }).click()]);
  const logo = await page.request.get(url + '/admin/branding/logo');
  if (!logo.ok() || !String(logo.headers()['content-type']).startsWith('image/png') || !(await logo.body()).equals(image)) throw new Error('Validated logo round trip failed.');
  await page.locator('input[type=file][name=logo]').setInputFiles({ name: 'evil.svg', mimeType: 'image/svg+xml', buffer: Buffer.from('<svg onload="alert(1)"/>') });
  await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Upload logo', exact: true }).click()]);
  if (!(await page.locator('[role=alert]').innerText()).includes('use_png_jpeg_webp')) throw new Error('Active-content upload was not rejected.');
  const csrf = await page.locator('input[name=_token]').first().inputValue();
  const nested = await page.request.post(url + '/admin/settings/logo', { multipart: { _token: csrf, 'logo[]': { name: 'logo.png', mimeType: 'image/png', buffer: image } } });
  if (nested.status() !== 422) throw new Error('Nested multipart file field did not fail with validation.');
  if (errors.length) throw new Error(errors.join('\n'));
  await browser.close();
  console.log(JSON.stringify({ passed: true, browser: 'Chrome', real_login: true, responsive_screenshots: 6, persisted_themes: 3, multipart_logo: 'accepted_png_rejected_svg', evidence: out }));
})().catch(async error => { console.error(error.message); if(activeBrowser) await activeBrowser.close(); process.exitCode = 1; });
