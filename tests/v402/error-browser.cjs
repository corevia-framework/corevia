'use strict';
const fs = require('node:fs'),
  path = require('node:path');
const { chromium } = require(
  process.env.COREVIA_PLAYWRIGHT || '../../tools/node_modules/playwright-core',
);
(async () => {
  const browser = await chromium.launch({
    channel: process.platform === 'win32' ? 'chrome' : undefined,
    headless: true,
  });
  try {
    const page = await browser.newPage({ viewport: { width: 1365, height: 900 } });
    const violations = [];
    page.on('pageerror', (error) => violations.push(error.message));
    page.on('console', (msg) => {
      if (
        msg.type() === 'error' &&
        /content.security.policy|refused to apply|uncaught/i.test(msg.text())
      )
        violations.push(msg.text());
    });
    const stage = process.env.STAGE_URL,
      debug = process.env.DEBUG_URL,
      out = process.env.STAGE_EVIDENCE;
    fs.mkdirSync(out, { recursive: true });
    await page.goto(stage + '/admin/login');
    await page.getByRole('heading', { name: 'Welcome back', exact: true }).waitFor();
    if (await page.getByRole('navigation', { name: 'Breadcrumb' }).count())
      throw new Error('Dashboard breadcrumb leaked into login.');
    await page.screenshot({ path: path.join(out, 'admin-login-desktop.png'), fullPage: true });
    await page.setViewportSize({ width: 1365, height: 710 });
    const signIn = await page.getByRole('button', { name: 'Sign in', exact: true }).boundingBox();
    if (!signIn || signIn.y + signIn.height > 700)
      throw new Error('Login submit is below the short desktop viewport.');
    await page.screenshot({
      path: path.join(out, 'admin-login-short-desktop.png'),
      fullPage: true,
    });
    await page.setViewportSize({ width: 390, height: 844 });
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
      throw new Error('Mobile sign-in overflow.');
    await page.screenshot({ path: path.join(out, 'admin-login-mobile.png'), fullPage: true });
    await page.setViewportSize({ width: 1365, height: 900 });
    await page.getByLabel('Email', { exact: true }).fill('admin@corevia.test');
    await page.getByLabel('Password', { exact: true }).fill(process.env.STAGE_SECRET);
    await Promise.all([
      page.waitForURL(stage + '/admin'),
      page.getByRole('button', { name: 'Sign in', exact: true }).click(),
    ]);
    await page.getByRole('heading', { name: 'Dashboard', exact: true }).waitFor();
    await page.screenshot({ path: path.join(out, 'stage-dashboard.png'), fullPage: true });
    await page.goto(stage + '/inventory/products');
    if (!(await page.locator('body').innerText()).includes('Sample coffee'))
      throw new Error('Stage CRUD records are missing.');
    await page.goto(stage + '/admin/settings');
    if ((await page.getByLabel('Theme', { exact: true }).locator('option').count()) !== 10)
      throw new Error('Stage themes are incomplete.');
    const production = await page.goto(stage + '/stage/error');
    if (
      production.status() !== 500 ||
      (await page.getByRole('heading', { name: 'Development diagnostics', exact: true }).count())
    )
      throw new Error('Staging error exposed diagnostics.');
    await page.getByRole('heading', { name: 'Something went wrong', exact: true }).waitFor();
    await page.screenshot({ path: path.join(out, 'production-error-desktop.png'), fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.screenshot({ path: path.join(out, 'production-error-mobile.png'), fullPage: true });
    await page.setViewportSize({ width: 1365, height: 900 });
    await page.emulateMedia({ colorScheme: 'dark' });
    const development = await page.goto(debug + '/stage/error');
    if (development.status() !== 500) throw new Error('Debug preview status mismatch.');
    await page.getByRole('heading', { name: 'Development diagnostics', exact: true }).waitFor();
    await page.getByRole('heading', { name: 'Stack trace', exact: true }).waitFor();
    await page.screenshot({ path: path.join(out, 'debug-error-desktop.png'), fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.screenshot({ path: path.join(out, 'debug-error-mobile.png'), fullPage: true });
    await page.goto(debug + '/stage/redacted-error');
    const text = await page.locator('body').innerText();
    if (text.includes('synthetic-private-value') || !text.includes('Message withheld'))
      throw new Error('Diagnostic secret redaction failed.');
    await page.goto(stage + '/stage/not-found');
    await page.getByRole('heading', { name: 'Page not found', exact: true }).waitFor();
    if (violations.length)
      throw new Error('Error page browser/CSP failures: ' + violations.join(';'));
    console.log(
      JSON.stringify({
        passed: true,
        stage_login: true,
        real_crud: true,
        themes: 10,
        error_views: ['production', 'debug', '404'],
        responsive_screenshots: 4,
        secret_redaction: true,
        csp_errors: 0,
      }),
    );
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e.message);
  process.exitCode = 1;
});
