'use strict';
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(
  process.env.COREVIA_PLAYWRIGHT || '../../tools/node_modules/playwright-core',
);
let activeBrowser;
(async () => {
  const browser = await chromium.launch({
    channel:
      process.env.COREVIA_BROWSER_CHANNEL || (process.platform === 'win32' ? 'chrome' : undefined),
    headless: true,
    timeout: 20000,
  });
  activeBrowser = browser;

  const page = await browser.newPage({ viewport: { width: 1365, height: 900 } });
  page.setDefaultTimeout(12000);
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  page.on('console', (message) => {
    if (
      message.type() === 'error' &&
      /content security policy|refused to|uncaught/i.test(message.text())
    )
      errors.push(message.text());
  });
  const url = process.env.APP_URL;
  const out = process.env.ADMIN_EVIDENCE_DIR;
  fs.mkdirSync(out, { recursive: true });
  await page.goto(url + '/admin/login');
  await page.getByRole('heading', { name: 'Welcome back', exact: true }).waitFor();
  if (
    (await page.locator('body.auth-page').count()) !== 1 ||
    (await page.getByRole('navigation', { name: 'Breadcrumb' }).count())
  )
    throw new Error('Login is using the dashboard shell.');
  const card = await page.locator('.auth-card').boundingBox();
  if (!card || card.width > 462 || Math.abs(card.x + card.width / 2 - 1365 / 2) > 3)
    throw new Error('Desktop sign-in card is not centered.');
  if (await page.getByLabel('Authenticator or recovery code', { exact: true }).isVisible())
    throw new Error('Optional MFA field should initially be collapsed.');
  await page.locator('.auth-mfa summary').click();
  if (!(await page.getByLabel('Authenticator or recovery code', { exact: true }).isVisible()))
    throw new Error('MFA input cannot be opened.');
  await page.locator('.auth-mfa summary').click();
  await page.screenshot({ path: path.join(out, 'admin-login.png'), fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
    throw new Error('Login overflows a mobile viewport.');
  await page.screenshot({ path: path.join(out, 'admin-login-mobile.png'), fullPage: true });
  await page.setViewportSize({ width: 1365, height: 900 });
  await page.getByLabel('Email', { exact: true }).fill('admin@example.test');
  await page.getByLabel('Password', { exact: true }).fill('Wrong-local-password');
  const rejected = await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Sign in', exact: true }).click(),
  ]);
  if (rejected[0].status() !== 401 || !(await page.locator('[role=alert]').count()))
    throw new Error('Invalid login feedback is missing.');
  if ((await page.getByLabel('Password', { exact: true }).inputValue()) !== '')
    throw new Error('Password was repopulated after rejection.');
  if ((await page.locator('body.auth-page').count()) !== 1)
    throw new Error('Login error returned to the dashboard shell.');

  await page.getByLabel('Email', { exact: true }).fill('admin@example.test');
  await page.getByLabel('Password', { exact: true }).fill(process.env.ADMIN_TEST_SECRET);
  await Promise.all([
    page.waitForURL(url + '/admin'),
    page.getByRole('button', { name: 'Sign in', exact: true }).click(),
  ]);
  if ((await page.getByRole('heading', { name: 'Dashboard', exact: true }).count()) !== 1)
    throw new Error('Real dashboard is missing.');
  await page.screenshot({ path: path.join(out, 'admin-dashboard-desktop.png'), fullPage: true });
  for (const [route, title] of [
    ['/admin', 'Dashboard'],
    ['/admin/users', 'Users'],
    ['/admin/roles', 'Roles'],
    ['/admin/permissions', 'Known permissions'],
    ['/admin/settings', 'Settings'],
    ['/admin/audit', 'Audit log'],
    ['/admin/profile', 'My profile'],
  ]) {
    for (const [device, width, height] of [
      ['desktop', 1365, 900],
      ['mobile', 390, 844],
    ]) {
      await page.setViewportSize({ width, height });
      await page.goto(url + route);
      await page.getByRole('heading', { name: title, exact: true }).waitFor();
      if ((await page.locator('body.admin-shell').count()) !== 1)
        throw new Error('Workspace shell missing: ' + route);
      if (
        (await page
          .getByRole('navigation', { name: 'Administration', exact: true })
          .locator('a[aria-current=page]')
          .count()) !== 1
      )
        throw new Error('Active navigation missing: ' + route);
      if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
        throw new Error('Workspace overflows ' + device + ': ' + route);
      if (route === '/admin/users' || route === '/admin/audit') {
        if ((await page.locator('.table-wrap table').count()) !== 1)
          throw new Error('Scrollable data table missing: ' + route);
      }
      if (route === '/admin/profile') {
        const input = await page.getByLabel('Name', { exact: true }).boundingBox();
        if (!input || input.width < (device === 'desktop' ? 500 : 200))
          throw new Error('Profile fields are not full width.');
      }
      await page.screenshot({
        path: path.join(out, 'workspace-' + route.split('/').pop() + '-' + device + '.png'),
        fullPage: true,
      });
    }
  }

  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(url + '/admin/users');
  if ((await page.getByRole('link', { name: 'Create user', exact: true }).count()) !== 1)
    throw new Error('User management is missing.');
  await page.screenshot({ path: path.join(out, 'admin-users-mobile.png'), fullPage: true });
  await page.goto(url + '/admin/settings');
  const palettes = {
    teal: ['#0f766e', '#263238', '#f0fdfa'],
    blue: ['#1d4ed8', '#1e3a8a', '#eff6ff'],
    dark: ['#0f766e', '#263238', '#0f172a'],
    emerald: ['#047857', '#064e3b', '#ecfdf5'],
    violet: ['#6d28d9', '#4c1d95', '#f5f3ff'],
    rose: ['#be123c', '#881337', '#fff1f2'],
    amber: ['#b45309', '#78350f', '#fffbeb'],
    slate: ['#475569', '#0f172a', '#f1f5f9'],
    ocean: ['#0e7490', '#155e75', '#ecfeff'],
    midnight: ['#2563eb', '#334155', '#020617'],
  };
  function luminance(hex) {
    const rgb = hex
      .match(/[a-f0-9]{2}/gi)
      .map((v) => parseInt(v, 16) / 255)
      .map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return rgb[0] * 0.2126 + rgb[1] * 0.7152 + rgb[2] * 0.0722;
  }
  function contrast(a, b) {
    const x = luminance(a),
      y = luminance(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  }
  let index = 0;
  for (const [theme, colors] of Object.entries(palettes)) {
    await page.setViewportSize(
      index % 2 ? { width: 1365, height: 900 } : { width: 390, height: 844 },
    );
    await page.getByLabel('Theme', { exact: true }).selectOption(theme);
    const layout = index++ % 2 ? 'topnav' : 'sidebar';
    await page.getByLabel('Navigation', { exact: true }).selectOption(layout);
    await Promise.all([
      page.waitForNavigation(),
      page.getByRole('button', { name: 'Apply preset', exact: true }).click(),
    ]);
    await page.reload();
    if ((await page.getByLabel('Theme', { exact: true }).inputValue()) !== theme)
      throw new Error('Theme did not persist after reload.');
    if ((await page.getByLabel('Navigation', { exact: true }).inputValue()) !== layout)
      throw new Error('Navigation did not persist.');
    if (
      (await page.getByLabel('Primary color', { exact: true }).inputValue()) !== colors[0] ||
      (await page.getByLabel('Secondary color', { exact: true }).inputValue()) !== colors[1]
    )
      throw new Error('Preset colors did not apply.');
    const css = await page.evaluate(() => {
      const s = getComputedStyle(document.documentElement);
      return Object.fromEntries(
        ['primary', 'bg', 'text', 'surface', 'on-primary', 'link'].map((k) => [
          k,
          s.getPropertyValue('--' + k).trim(),
        ]),
      );
    });
    if (css.primary !== colors[0] || css.bg !== colors[2])
      throw new Error('Preset CSS was not rendered.');
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth))
      throw new Error('Theme/layout overflows: ' + theme);
    const surfaces = await page.evaluate(() => {
      const sidebar = document.querySelector('.admin-sidebar');
      return {
        nav: getComputedStyle(sidebar).backgroundColor,
        card: getComputedStyle(document.querySelector('.admin-content>form')).backgroundColor,
        body: getComputedStyle(document.body).color,
      };
    });
    if (surfaces.nav !== surfaces.card)
      throw new Error('Navigation should use the neutral surface: ' + theme);

    if (
      contrast(css.primary, css['on-primary']) < 4.5 ||
      contrast(css.text, css.surface) < 4.5 ||
      contrast(css.text, css.bg) < 4.5 ||
      contrast(css.link, css.surface) < 4.5
    )
      throw new Error('Theme text contrast failed: ' + theme);
    await page.screenshot({
      path: path.join(out, 'admin-theme-' + theme + '.png'),
      fullPage: true,
    });
  }
  await page.getByLabel('Primary color', { exact: true }).fill('#8b5cf6');
  await page.getByLabel('Secondary color', { exact: true }).fill('#4c1d95');
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Save settings', exact: true }).click(),
  ]);
  await page.reload();
  if ((await page.getByLabel('Primary color', { exact: true }).inputValue()) !== '#8b5cf6')
    throw new Error('Saving custom colors did not persist.');
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Apply preset', exact: true }).click(),
  ]);
  if ((await page.getByLabel('Primary color', { exact: true }).inputValue()) !== '#2563eb')
    throw new Error('Applying the same preset did not reset custom colors.');
  const settingsToken = await page.locator('input[name=_token]').first().inputValue();
  const invalidTheme = await page.request.patch(url + '/admin/api/settings', {
    headers: { 'X-CSRF-Token': settingsToken },
    data: { theme: 'unknown;@import url(https://example.invalid)' },
  });
  if (invalidTheme.status() !== 422) throw new Error('Unknown theme was not rejected.');
  // Exercise the real PHP multipart upload path, not a synthetic UploadedFile object.
  const image = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=',
    'base64',
  );
  await page
    .locator('input[type=file][name=logo]')
    .setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: image });
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Upload logo', exact: true }).click(),
  ]);
  const logo = await page.request.get(url + '/admin/branding/logo');
  if (
    !logo.ok() ||
    !String(logo.headers()['content-type']).startsWith('image/png') ||
    !(await logo.body()).equals(image)
  )
    throw new Error('Validated logo round trip failed.');
  await page.locator('input[type=file][name=logo]').setInputFiles({
    name: 'evil.svg',
    mimeType: 'image/svg+xml',
    buffer: Buffer.from('<svg onload="alert(1)"/>'),
  });
  await Promise.all([
    page.waitForNavigation(),
    page.getByRole('button', { name: 'Upload logo', exact: true }).click(),
  ]);
  if (
    !(await page.locator('[role=alert]').innerText()).includes('PNG, JPEG or WebP') ||
    (await page.locator('[data-error-code=use_png_jpeg_webp_max_32kib_1024px]').count()) !== 1
  )
    throw new Error('Active-content upload was not rejected.');
  const csrf = await page.locator('input[name=_token]').first().inputValue();
  const nested = await page.request.post(url + '/admin/settings/logo', {
    multipart: {
      _token: csrf,
      'logo[]': { name: 'logo.png', mimeType: 'image/png', buffer: image },
    },
  });
  if (nested.status() !== 422)
    throw new Error('Nested multipart file field did not fail with validation.');
  if (errors.length) throw new Error(errors.join('\n'));
  await browser.close();
  console.log(
    JSON.stringify({
      passed: true,
      browser: 'Chrome',
      real_login: true,
      responsive_screenshots: 28,
      workspace_pages: 7,
      persisted_themes: 10,
      preset_contrast: true,
      custom_colors_preserved: true,
      multipart_logo: 'accepted_png_rejected_svg',
      evidence: out,
    }),
  );
})().catch(async (error) => {
  console.error(error.message);
  if (activeBrowser) await activeBrowser.close();
  process.exitCode = 1;
});
