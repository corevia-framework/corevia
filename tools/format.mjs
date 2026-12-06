import { readFile, writeFile } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import { dirname, extname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import * as prettier from 'prettier';
import * as phpPlugin from '@prettier/plugin-php';
import PhpParser from 'php-parser';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const config = JSON.parse(await readFile(resolve(root, '.prettierrc.json'), 'utf8'));
const options = { ...config, plugins: [phpPlugin] };
delete options.overrides;

function phpStructure(source) {
  const engine = new PhpParser();
  const ignored = new Set([
    'loc',
    'raw',
    'leadingComments',
    'trailingComments',
    'comments',
    'isDoubleQuote',
    'unicode',
    'parenthesizedExpression',
    'shortForm',
  ]);
  function normalize(value) {
    if (Array.isArray(value)) return value.filter((item) => item?.kind !== 'inline').map(normalize);
    if (!value || typeof value !== 'object') return value;
    const result = {};
    for (const [key, item] of Object.entries(value)) {
      if (ignored.has(key)) continue;
      let normalized = normalize(item);
      if (key === 'value' && value.kind === 'number') normalized = Number(item);
      if (
        key === 'body' &&
        ['if', 'foreach', 'for', 'while', 'do'].includes(value.kind) &&
        item &&
        item.kind !== 'block'
      )
        normalized = { kind: 'block', children: [normalized] };
      result[key] = normalized;
    }
    return result;
  }
  return JSON.stringify(normalize(engine.parseCode(source.replaceAll('\r\n', '\n'))));
}

function verifyPhp(before, after) {
  if (phpStructure(before) !== phpStructure(after))
    throw new Error('Formatting changed executable PHP; the original file was retained.');
  return after;
}

function htmlTags(source) {
  const tags = [];
  const pattern =
    /<!--[\s\S]*?-->|<(script|style)\b(?:"[^"]*"|'[^']*'|[^>])*?>[\s\S]*?<\/\1\s*>|<\/?([A-Za-z][\w:-]*)\b(?:"[^"]*"|'[^']*'|[^>])*?>/gi;
  for (const match of source.matchAll(pattern)) {
    if (match[0].startsWith('<!--')) continue;
    if (match[1]) {
      const tag = match[1].toLowerCase();
      tags.push({
        tag,
        close: false,
        start: match.index,
        end: match.index + match[0].indexOf('>') + 1,
      });
      const close = match[0].lastIndexOf('</');
      tags.push({
        tag,
        close: true,
        start: match.index + close,
        end: match.index + match[0].length,
      });
    } else
      tags.push({
        tag: match[2].toLowerCase(),
        close: match[0].startsWith('</'),
        start: match.index,
        end: match.index + match[0].length,
      });
  }
  return tags;
}

function preserveHtmlBoundaries(before, after) {
  const count = (tags) => {
    const result = new Map();
    for (const token of tags)
      if (token.close) result.set(token.tag, (result.get(token.tag) || 0) + 1);
    return result;
  };
  const original = htmlTags(before);
  const formatted = htmlTags(after);
  const expected = count(original);
  const actual = count(formatted);
  for (const token of formatted.toReversed()) {
    if (!token.close || (actual.get(token.tag) || 0) <= (expected.get(token.tag) || 0)) continue;
    after = after.slice(0, token.start) + after.slice(token.end);
    actual.set(token.tag, actual.get(token.tag) - 1);
  }
  const shape = (tokens) => tokens.map(({ tag, close }) => [tag, close]);
  if (JSON.stringify(shape(original)) !== JSON.stringify(shape(htmlTags(after))))
    throw new Error('Formatting changed HTML tag boundaries; the original file was retained.');
  return after;
}

function php82(source) {
  // The PHP printer drops required parentheses around dynamic ::class names.
  // Keep this expression valid on every supported PHP version, including 8.2.
  const engine = new PhpParser({ lexer: { all_tokens: true } });
  engine.lexer.setInput(source);
  const positions = [];
  let token;
  while ((token = engine.lexer.lex()) !== engine.lexer.EOF) {
    if (token !== engine.tokens.names.T_NEW) continue;
    const offset = engine.lexer.offset;
    const match = /^(\s+)(\$[A-Za-z_]\w*::class)(\s*\()/.exec(source.slice(offset));
    if (match)
      positions.push({
        start: offset + match[1].length,
        end: offset + match[1].length + match[2].length,
      });
  }
  for (const { start, end } of positions.reverse())
    source = source.slice(0, start) + '(' + source.slice(start, end) + ')' + source.slice(end);
  return source;
}

export async function formatTemplate(source) {
  const before = source;
  const original = spawnSync(
    process.env.COREVIA_PHP || 'php',
    [resolve(root, 'tools/php-template-tokens.php')],
    {
      input: source,
      encoding: 'utf8',
      windowsHide: true,
    },
  );
  if (original.status !== 0)
    throw new Error(original.stderr || 'PHP template tokenization failed.');
  const ranges = [];
  let position = 0;
  for (const segment of JSON.parse(original.stdout)) {
    if (!segment.php) ranges.push([position, position + segment.text.length]);
    position += segment.text.length;
  }
  const verbatim = [];
  source = source.replace(/<(pre|textarea)\b[^>]*>[\s\S]*?<\/\1>/gi, (text, tag, offset) => {
    if (!ranges.some(([start, end]) => offset >= start && offset < end)) return text;
    const marker = `<!--COREVIA_VERBATIM_${verbatim.length}_END-->`;
    if (source.includes(marker)) throw new Error('Template contains a reserved formatter marker.');
    verbatim.push({ marker, text });
    return marker;
  });
  // Keep adjacent PHP blocks separate: the PHP printer can otherwise lose <?= output.
  const boundary = 'COREVIA_PHP_BOUNDARY_END';
  if (source.includes(boundary)) throw new Error('Template contains a reserved formatter marker.');
  const guarded = spawnSync(
    process.env.COREVIA_PHP || 'php',
    [resolve(root, 'tools/php-template-tokens.php')],
    { input: source, encoding: 'utf8', windowsHide: true },
  );
  if (guarded.status !== 0) throw new Error('PHP template tokenization failed.');
  let previousPhp = false;
  source = JSON.parse(guarded.stdout)
    .map((segment) => {
      const prefix = previousPhp && segment.php ? boundary : '';
      if (segment.php || segment.text.trim() !== '') previousPhp = segment.php;
      return prefix + segment.text;
    })
    .join('');
  const formatted = php82(
    await prettier.format(source, { ...options, parser: 'php', tabWidth: 4, printWidth: 1000 }),
  );
  const result = spawnSync(
    process.env.COREVIA_PHP || 'php',
    [resolve(root, 'tools/php-template-tokens.php')],
    {
      input: formatted,
      encoding: 'utf8',
      windowsHide: true,
    },
  );
  if (result.status !== 0) throw new Error(result.stderr || 'PHP template tokenization failed.');
  const segments = JSON.parse(result.stdout);
  const blocks = [];
  let html = '';
  for (const segment of segments) {
    if (!segment.php) {
      html += segment.text;
      continue;
    }
    const key = `COREVIA_PHP_BLOCK_${blocks.length}_END`;
    if (source.includes(key)) throw new Error('Template contains a reserved formatter marker.');
    const inTag = html.lastIndexOf('<') > html.lastIndexOf('>');
    const inline = segment.text.startsWith('<?=') || inTag;
    const marker = inline ? key : `<!--${key}-->`;
    const baseIndent = /^ */.exec(html.slice(html.lastIndexOf('\n') + 1))[0].length;
    let text = segment.text.trimEnd();
    if (baseIndent) text = text.replace(new RegExp(`\\n {${baseIndent}}`, 'g'), '\n');
    try {
      text = php82(
        await prettier.format(text, { ...options, parser: 'php', tabWidth: 4 }),
      ).trimEnd();
    } catch {
      // Alternative PHP syntax can span HTML; format the complete source above.
    }
    blocks.push({ marker, text });
    html += marker;
  }
  const originalHtml = html;
  try {
    html = await prettier.format(html, {
      ...options,
      parser: 'html',
      tabWidth: 4,
      htmlWhitespaceSensitivity: 'ignore',
    });
  } catch (error) {
    // Header/footer includes intentionally contain unmatched HTML boundaries.
    if (!error.message.includes('closing tag "main"')) throw error;
    const boundary = '<!--COREVIA_FRAGMENT_START-->';
    const wrapped = await prettier.format('<html><body><main>' + boundary + html, {
      ...options,
      parser: 'html',
      tabWidth: 4,
      htmlWhitespaceSensitivity: 'ignore',
    });
    html = wrapped.slice(wrapped.indexOf(boundary) + boundary.length).trimStart();
  }
  html = preserveHtmlBoundaries(originalHtml, html);
  html =
    html
      .replace(/^[\t ]*COREVIA_PHP_BOUNDARY_END\r?\n/gm, '')
      .replaceAll(boundary, '')
      .replace(/[\t ]+\n/g, '\n')
      .trimEnd() + '\n';
  for (const { marker, text } of blocks) {
    if (!html.includes(marker)) throw new Error('HTML formatter changed a PHP marker.');
    const offset = html.indexOf(marker);
    const line = html.slice(html.lastIndexOf('\n', offset) + 1, offset);
    const indent = /^\s*/.exec(line)[0];
    html = html.replace(marker, () => text.replace(/\n(?=[^\n])/g, '\n' + indent));
  }
  for (const { marker, text } of verbatim) html = html.replace(marker, () => text);
  return verifyPhp(before, html);
}

export async function formatSource(path, source) {
  const extension = extname(path);
  if (extension === '.php' || path.endsWith('.php.stub') || path === 'corevia') {
    // Mixed views need both PHP token formatting and HTML indentation.
    if (
      /<(?:!doctype|html|article|section|div|form|main|header|footer|p|nav)\b/i.test(source) &&
      /\?>/.test(source)
    ) {
      return formatTemplate(source);
    }
    return verifyPhp(
      source,
      php82(await prettier.format(source, { ...options, parser: 'php', tabWidth: 4 })).replace(
        /\n+$/,
        '\n',
      ),
    );
  }
  return prettier.format(source, { ...options, filepath: resolve(root, path) });
}

async function main() {
  const write = process.argv.includes('--write');
  const result = spawnSync(
    'git',
    ['-c', `safe.directory=${root.replaceAll('\\', '/')}`, 'ls-files', '-z', '--cached'],
    { cwd: root, encoding: 'utf8', windowsHide: true },
  );
  if (result.status !== 0) throw new Error(result.stderr);
  const files = [...new Set(result.stdout.split('\0').filter(Boolean))];
  let changed = 0;
  let checked = 0;
  for (const path of files) {
    if (!(path === 'corevia' || /\.(?:php(?:\.stub)?|[cm]?js|jsx|tsx?|css|json|html)$/.test(path)))
      continue;
    const info = await prettier.getFileInfo(resolve(root, path), {
      ignorePath: resolve(root, '.prettierignore'),
    });
    if (info.ignored) continue;
    const before = await readFile(resolve(root, path), 'utf8');
    const after = await formatSource(path, before);
    checked++;
    if (after !== before.replaceAll('\r\n', '\n')) {
      changed++;
      if (write) await writeFile(resolve(root, path), after);
      else console.log(`Needs formatting: ${path}`);
    }
  }
  console.log(
    `${checked} source files checked; ${changed} ${write ? 'formatted' : 'need formatting'}.`,
  );
  if (!write && changed) process.exitCode = 1;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  main().catch((error) => {
    console.error(error);
    process.exitCode = 1;
  });
}
