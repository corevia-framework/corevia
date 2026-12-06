import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { spawn, spawnSync } from 'node:child_process';
import { mkdtemp, mkdir, cp, copyFile, rm, writeFile, readFile, unlink } from 'node:fs/promises';
import { createServer } from 'node:net';
import { join, resolve, delimiter } from 'node:path';
import { streamAi } from '../../sdk/js/ai.js';
import { inspectAiPresentation } from '../v4/ai-accessibility.mjs';
import { scanAuth } from '../v4/auth-accessibility.mjs';
const require = createRequire(import.meta.url),
  { chromium } = require('../../tools/node_modules/playwright-core');
const root = resolve('.'),
  directory = await mkdtemp(join(root, 'storage', 'ai-browser-')),
  php = process.env.PHP_BINARY ?? 'php',
  python = process.env.PYTHON ?? 'python',
  children = [];
const stack = process.env.COREVIA_AI_STACK ?? 'bootstrap';
assert.ok(['bootstrap', 'tailwind', 'react'].includes(stack));
const a11yOutput =
  process.env.COREVIA_AI_A11Y === '1'
    ? await mkdtemp(join(root, 'storage', 'v4-ai-accessibility-'))
    : null;
const browser = await chromium.launch({
  headless: true,
  ...(process.env.COREVIA_BROWSER ? { executablePath: process.env.COREVIA_BROWSER } : {}),
});
function run(args, env = process.env) {
  const result = spawnSync(php, ['-n', ...args], {
    cwd: directory,
    env,
    windowsHide: true,
    encoding: 'utf8',
  });
  assert.equal(result.status, 0, result.stderr);
  return JSON.parse(result.stdout);
}
async function port() {
  const s = createServer();
  await new Promise((r) => s.listen(0, '127.0.0.1', r));
  const p = s.address().port;
  await new Promise((r) => s.close(r));
  return p;
}
try {
  const indexed = spawnSync(
    'git',
    [
      '-c',
      `safe.directory=${root.replaceAll('\\', '/')}`,
      'ls-files',
      '-z',
      '--',
      'packages',
      'config',
      'routes',
      'resources',
      'public',
      'starters',
      'sdk',
      'autoload.php',
      'corevia',
    ],
    { cwd: root, windowsHide: true, encoding: 'utf8' },
  );
  assert.equal(indexed.status, 0, indexed.stderr);
  for (const name of indexed.stdout.split('\0').filter(Boolean)) {
    const target = join(directory, name);
    await mkdir(resolve(target, '..'), { recursive: true });
    await copyFile(join(root, name), target);
  }
  await mkdir(join(directory, 'tools'), { recursive: true });
  await copyFile(join(root, 'tools/model-host.py'), join(directory, 'tools/model-host.py'));
  assert.equal(run(['corevia', 'starter:auth', `--stack=${stack}`]).installed, true);
  assert.equal(run(['corevia', 'starter:ai', '--dry-run']).dry_run, true);
  assert.equal(run(['corevia', 'starter:ai']).installed, true);
  const routeFile = join(directory, 'routes/ai.php');
  let routeSource = await readFile(routeFile, 'utf8');
  const instrument = (pattern, replacement) => {
    assert.equal(
      [...routeSource.matchAll(new RegExp(pattern.source, 'g'))].length,
      1,
      'Fixture instrumentation target must match exactly once.',
    );
    routeSource = routeSource.replace(pattern, () => replacement);
  };
  instrument(
    /\$provider\s*=\s*new CompatibleProvider/,
    String.raw`
    $app->scopes->current()->onClose(static fn() => file_put_contents($app->basePath . '/storage/stream-cleanup', 'closed'));
    $provider = new CompatibleProvider`,
  );
  instrument(/\$client->stream\(/, 'try { $client->stream(');
  instrument(
    /connection_aborted\(\)\s*!==\s*0\s*\);\s*}\);\s*}\);/,
    String.raw`
    connection_aborted() !== 0);
    } catch (\Throwable $error) {
        file_put_contents($app->basePath . '/storage/stream-error', $error->getMessage());
        throw $error;
    }
    });
    });`,
  );
  await writeFile(routeFile, routeSource);
  const repeated = spawnSync(php, ['-n', 'corevia', 'starter:ai'], {
    cwd: directory,
    encoding: 'utf8',
    windowsHide: true,
  });
  assert.equal(repeated.status, 1);
  assert.match(repeated.stderr, /Refusing to overwrite/);
  const token = 'fixture-token-' + 'a'.repeat(64);
  await writeFile(
    join(directory, 'fixture_model.py'),
    'import time\nfrom corevia.model_server import ModelHandler\nclass SlowTerminal:\n def __init__(self,raw):\n  self.raw=raw\n def __getattr__(self,name):\n  return getattr(self.raw,name)\n def write(self,value):\n  result=self.raw.write(value)\n  if value==b"data: [DONE]\\n\\n":\n   time.sleep(1.0)\n  return result\noriginal_setup=ModelHandler.setup\ndef setup(self):\n original_setup(self)\n self.wfile=SlowTerminal(self.wfile)\nModelHandler.setup=setup\nclass Model:\n def stream(self,messages,maximum):\n  yield "First: "\n  time.sleep(0.6)\n  yield messages[-1]["content"]\n def embed(self,texts):\n  return [[1.0,2.0] for t in texts]\ndef create():\n return Model()\n',
  );
  const model = spawn(
    python,
    ['tools/model-host.py', '--factory=fixture_model:create', '--port=0'],
    {
      cwd: directory,
      windowsHide: true,
      env: {
        ...process.env,
        MODEL_WORKER_TOKEN: token,
        PYTHONPATH: [directory, join(directory, 'sdk/python')].join(delimiter),
      },
      stdio: ['ignore', 'pipe', 'pipe'],
    },
  );
  children.push(model);
  let modelError = '';
  model.stderr.on('data', (d) => (modelError += d));
  const chosen = await new Promise((resolve, reject) => {
    let data = '';
    const timeout = setTimeout(
      () => reject(new Error('Model host startup timed out: ' + modelError)),
      15000,
    );
    model.stdout.on('data', (chunk) => {
      data += chunk;
      if (data.includes('\n')) {
        clearTimeout(timeout);
        try {
          resolve(JSON.parse(data.split('\n')[0]).port);
        } catch (error) {
          reject(error);
        }
      }
    });
    model.once('exit', () => {
      clearTimeout(timeout);
      reject(new Error('Model startup failed: ' + modelError));
    });
  });
  const selected = await port(),
    base = `http://127.0.0.1:${selected}`,
    env = {
      ...process.env,
      APP_ENV: 'development',
      APP_URL: base,
      COREVIA_PROFILE: 'web',
      COREVIA_STORAGE: join(directory, 'storage'),
      COREVIA_BUILD_ARTIFACT: '',
      RUN_STORE: 'json',
      AUTH_STORE: 'json',
      AUTH_DELIVERY: 'preview',
      AI_ENABLED: 'true',
      AI_LOCAL: 'true',
      AI_BASE_URL: `http://127.0.0.1:${chosen}/v1`,
      AI_API_KEY: token,
      AI_MODEL: 'local',
    };
  const server = spawn(
    php,
    ['-n', '-S', `127.0.0.1:${selected}`, '-t', 'public', 'public/index.php'],
    { cwd: directory, env, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] },
  );
  children.push(server);
  let logs = '';
  server.stdout.on('data', (d) => (logs += d));
  server.stderr.on('data', (d) => (logs += d));
  for (let i = 0; i < 100; i++) {
    try {
      if ((await fetch(base + '/login')).ok) break;
    } catch {}
    await new Promise((r) => setTimeout(r, 30));
  }
  const context = await browser.newContext(),
    page = await context.newPage(),
    errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await page.goto(base + '/ai');
  assert.equal(new URL(page.url()).pathname, '/login');
  await page.goto(base + '/register');
  await page.getByLabel('Your name').fill('AI learner');
  await page.getByLabel('Email address').fill('ai@example.test');
  await page.getByLabel('Password', { exact: true }).fill('example-password-123');
  await page.getByLabel('Confirm password').fill('example-password-123');
  await page.getByRole('button', { name: 'Create account', exact: true }).click();
  await page.waitForURL('**/dashboard');
  await page.goto(base + '/ai');
  assert.deepEqual(errors, []);
  assert.match(
    (await context.request.get(base + '/assets/ai.js')).headers()['content-type'],
    /^text\/javascript/,
  );
  assert.match(
    (await context.request.get(base + '/assets/ai.css')).headers()['content-type'],
    /^text\/css/,
  );
  if (a11yOutput) await inspectAiPresentation(page, base, stack, a11yOutput);
  const prompt = '<script>private prompt 🌍</script>';
  await page.getByLabel('Your message').fill(prompt);
  await page.getByRole('button', { name: 'Send', exact: true }).click();
  await page.waitForFunction(
    () => document.querySelector('[data-output]').textContent === 'First: ',
  );
  assert.equal(await page.getByRole('status').innerText(), 'Generating…');
  await page.getByRole('status').filter({ hasText: 'Complete.' }).waitFor();
  assert.equal(await page.locator('[data-output]').innerText(), 'First: ' + prompt);
  assert.equal(await page.locator('[data-output] script').count(), 0);
  if (a11yOutput) await scanAuth(page, `${stack}-ai-complete`, a11yOutput);
  await page.getByLabel('Your message').fill('UI cancellation fixture');
  await page.getByRole('button', { name: 'Send', exact: true }).click();
  await page.waitForFunction(
    () => document.querySelector('[data-output]').textContent === 'First: ',
  );
  await page.getByRole('button', { name: 'Cancel', exact: true }).click();
  await page.getByRole('status').filter({ hasText: 'Cancelled.' }).waitFor();
  assert.equal(await page.locator('[data-response-state]').innerText(), 'Partial response');
  await page.getByRole('button', { name: 'Clear', exact: true }).click();
  assert.equal(await page.locator('[data-empty]').isVisible(), true);
  const session = await (await context.request.get(base + '/auth/session')).json();
  assert.equal(
    (await context.request.post(base + '/ai/chat', { data: { message: 'x' } })).status(),
    419,
  );
  assert.equal(
    (
      await context.request.post(base + '/ai/chat', {
        headers: { 'X-CSRF-Token': session.csrf },
        data: { message: 'x'.repeat(5000) },
      })
    ).status(),
    422,
  );
  assert.equal((await context.request.get(base + '/config/ai.php')).status(), 404);
  assert.equal((await context.request.get(base + '/storage/auth/records.json')).status(), 404);
  assert.equal((await context.request.get(base + '/ai')).headers()['cache-control'], 'no-store');
  await unlink(join(directory, 'storage/stream-cleanup'));
  const cookie = (await context.cookies()).map((c) => `${c.name}=${c.value}`).join('; ');
  let partial = '';
  const iterator = streamAi(base + '/ai/chat', {
    message: 'cancel fixture',
    csrf: session.csrf,
    fetchImpl: (url, options) =>
      fetch(url, { ...options, headers: { ...options.headers, Cookie: cookie } }),
  });
  try {
    partial += (await iterator.next()).value;
  } catch (error) {
    try {
      console.error(
        'Fixture upstream error:',
        await readFile(join(directory, 'storage/stream-error'), 'utf8'),
      );
    } catch {}
    console.error('Model fixture diagnostics:', modelError);
    throw error;
  }
  assert.equal(partial, 'First: ');
  await iterator.return();
  let cleaned = false;
  for (let i = 0; i < 50; i++) {
    try {
      cleaned = (await readFile(join(directory, 'storage/stream-cleanup'), 'utf8')) === 'closed';
      if (cleaned) break;
    } catch {}
    await new Promise((r) => setTimeout(r, 50));
  }
  assert.ok(cleaned, 'Stream scope did not clean up after client cancellation');
  const unauthorized = await fetch(`http://127.0.0.1:${chosen}/health`);
  assert.equal(unauthorized.status, 401);
  assert.equal(logs.includes(token), false);
  assert.equal(logs.includes(prompt), false);
  assert.doesNotMatch(logs, /Fatal error|Uncaught TypeError|bootstrap failed/);
  assert.deepEqual(errors, []);
  await context.close();
  console.log(
    'PASS real PHP → Python streaming before completion, authenticated AI UI, CSRF, XSS/privacy, cancellation and additive installation',
  );
} finally {
  await browser.close();
  for (const child of children) {
    if (child.exitCode === null) child.kill();
    await new Promise((r) => {
      if (child.exitCode !== null || child.signalCode !== null) r();
      else child.once('exit', r);
    });
  }
  if (!directory.startsWith(join(root, 'storage', 'ai-browser-')))
    throw new Error('Unsafe cleanup');
  await rm(directory, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
}
