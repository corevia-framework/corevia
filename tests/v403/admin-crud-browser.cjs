'use strict';
const fs = require('node:fs'),
  path = require('node:path');
const { chromium } = require(process.env.COREVIA_PLAYWRIGHT);
let browser;
(async () => {
  browser = await chromium.launch({
    headless: true,
    channel: process.platform === 'win32' ? 'chrome' : undefined,
  });
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
  page.setDefaultTimeout(15000);
  const origin = process.env.APP_URL,
    dir = process.env.ADMIN_CRUD_SCREENSHOTS;
  fs.mkdirSync(dir, { recursive: true });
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
  await page
    .getByRole('navigation', { name: 'Administration', exact: true })
    .getByRole('link', { name: 'Invoices & billing', exact: true })
    .click();
  await page.waitForURL(origin + '/admin/invoices');
  if ((await page.locator('[data-admin-resource-menu]').count()) !== 1)
    throw Error('Menu missing or duplicated.');
  if ((await page.locator('body.admin-layout-topnav').count()) !== 1)
    throw Error('Installed topnav layout missing.');
  if (!(await page.title().then((t) => t.includes('Acme Operations'))))
    throw Error('Branding not inherited.');
  await page.getByRole('link', { name: 'Create record', exact: true }).click();
  await page.getByLabel('Title', { exact: true }).fill('Browser acceptance');
  await page.getByLabel('Amount', { exact: true }).fill('42.50');
  await page.getByLabel('Active', { exact: true }).check();
  await Promise.all([
    page.waitForURL(/\/admin\/invoices\/[0-9]+$/),
    page.getByRole('button', { name: 'Save record', exact: true }).click(),
  ]);
  await page.getByRole('link', { name: 'Edit', exact: true }).click();
  await page.getByLabel('Amount', { exact: true }).fill('43.75');
  await Promise.all([
    page.waitForURL(/\/admin\/invoices\/[0-9]+$/),
    page.getByRole('button', { name: 'Save record', exact: true }).click(),
  ]);
  await page.getByRole('button', { name: 'Delete record', exact: true }).click();
  await page.getByRole('dialog', { name: 'Confirm deletion', exact: true }).waitFor();
  await page.getByRole('button', { name: 'Cancel', exact: true }).click();
  await page.getByRole('button', { name: 'Delete record', exact: true }).click();
  await Promise.all([
    page.waitForURL(origin + '/admin/invoices'),
    page.getByRole('dialog').getByRole('button', { name: 'Delete', exact: true }).click(),
  ]);
  await page.getByLabel('Search Invoices & billing', { exact: true }).fill('not-found-browser');
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Search', exact: true }).click(),
  ]);
  await page.getByText('No records match your search.', { exact: true }).waitFor();
  await page.screenshot({ path: path.join(dir, 'desktop-admin-resource.png'), fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  const menu = page.getByRole('button', { name: 'Menu', exact: true });
  await menu.click();
  await page
    .getByRole('navigation', { name: 'Administration', exact: true })
    .getByRole('link', { name: 'Asset Tags', exact: true })
    .click();
  await page.waitForURL(origin + '/admin/asset_tags');
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
    throw Error('Mobile resource page overflows.');
  await page.screenshot({ path: path.join(dir, 'mobile-admin-resource.png'), fullPage: true });
  if (errors.length) throw Error(errors.join('\n'));
  await browser.close();
  console.log(
    JSON.stringify({
      passed: true,
      real_web_crud: true,
      menu: true,
      installed_theme: true,
      branding: true,
      mobile: true,
      csp_errors: 0,
    }),
  );
})().catch(async (e) => {
  console.error(
    String(e.message).replaceAll(process.env.ADMIN_TEST_SECRET || '__none__', '[redacted]'),
  );
  if (browser) await browser.close();
  process.exitCode = 1;
});
