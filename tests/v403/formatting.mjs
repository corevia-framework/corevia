import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { formatSource, formatTemplate } from '../../tools/format.mjs';

const php = process.env.COREVIA_PHP || 'php';
process.chdir(fileURLToPath(new URL('../../', import.meta.url)));

test('PHP formatting expands methods, preserves strings and supports dynamic classes on PHP 8.2', async () => {
  const source = `<?php
class Example { public function run(object $state): object { $example = 'new $state::class('; return new ($state::class)([]); } }
`;
  const formatted = await formatSource('example.php', source);
  assert.match(formatted, /new \(\$state::class\)\(/);
  assert.ok(formatted.includes("'new $state::class('"));
  assert.match(formatted, /\n    public function/);
  assert.equal(await formatSource('example.php', formatted), formatted);
  const lint = spawnSync(php, ['-l'], { input: formatted, encoding: 'utf8', windowsHide: true });
  assert.equal(lint.status, 0, lint.stdout + lint.stderr);
});

test('mixed views preserve PHP tokens, escaping, control flow and literal close tags', async () => {
  const source = `<?php $value = '?>'; $e = static fn($v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); ?><article><?php if ($value): ?><h1><?= $e('<script>') ?></h1><?php endif; ?><pre>  preserve\n    this</pre></article>`;
  const formatted = await formatTemplate(source);
  assert.match(formatted, /\n    <h1>/);
  assert.equal(await formatTemplate(formatted), formatted);
  const render = (input) => {
    const result = spawnSync(php, [], { input, encoding: 'utf8', windowsHide: true });
    assert.equal(result.status, 0, result.stderr);
    return result.stdout;
  };
  assert.match(render(formatted), /&lt;script&gt;/);
  assert.equal(
    render(formatted).match(/<pre>([\s\S]*?)<\/pre>/)[1],
    render(source).match(/<pre>([\s\S]*?)<\/pre>/)[1],
  );
});

test('invalid PHP cannot be formatted into a silently accepted template', async () => {
  await assert.rejects(formatTemplate('<?php function broken( ?><main>Invalid</main>'));
});

test('adjacent PHP and short echo blocks retain output and branch semantics', async () => {
  const source =
    '<?php $e = static fn($value) => $value; ?><p><?php if (true): ?><?= $e("Visible") ?><?php else: ?><?= $e("Hidden") ?><?php endif; ?></p>';
  const formatted = await formatTemplate(source);
  const result = spawnSync(php, [], { input: formatted, encoding: 'utf8', windowsHide: true });
  assert.equal(result.status, 0, result.stderr);
  assert.match(result.stdout, /Visible/);
  assert.doesNotMatch(result.stdout, /Hidden/);
  assert.equal(await formatTemplate(formatted), formatted);
});

test('formatting header/footer includes preserves their open HTML boundaries', async () => {
  const header = await formatTemplate('<html><body><header>Brand</header><main id="content">');
  assert.match(header, /<main id="content">/);
  assert.doesNotMatch(header, /<\/(?:main|body|html)>/);
  assert.equal(await formatTemplate(header), header);
  const footer = await formatTemplate('</main><footer>Footer</footer></body></html>');
  assert.doesNotMatch(footer, /<(?:main|body|html)(?:\s|>)/);
  assert.match(footer, /<\/main>/);
  assert.equal(await formatTemplate(footer), footer);
});

test('all shipped admin and auth views have stable formatting', async () => {
  const paths = [
    'packages/auth/resources/views/admin/login.php',
    'packages/auth/resources/views/admin/page.php',
    'packages/auth/resources/views/admin/resource.php',
    ...['account', 'challenge', 'footer', 'header', 'page', 'settings', 'shell'].map(
      (name) => `starters/auth/common/resources/views/auth/${name}.php.stub`,
    ),
  ];
  for (const path of paths) {
    const source = (await readFile(path, 'utf8')).replaceAll('\r\n', '\n');
    assert.equal(await formatSource(path, source), source, path);
  }
});
