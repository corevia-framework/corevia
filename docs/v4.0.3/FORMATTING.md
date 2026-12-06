# Readable framework and application source

Corevia 4.0.3 expands compressed first-party code into readable declarations, methods,
conditions, arrays and templates. PHP and Python use four spaces; JavaScript/React,
CSS, JSON and Dart use two. `.editorconfig` provides UTF-8, LF, indentation and final
newline defaults for editors. Views use four-space HTML nesting and readable PHP
expressions. Long literal data, SVG paths and URLs can exceed the usual line width.

## PHP, views, JavaScript, CSS and JSON

From a Git checkout:

```sh
npm --prefix tools ci --ignore-scripts
npm --prefix tools run format
npm --prefix tools run format:check
node --test tests/v403/formatting.mjs
```

The pinned Prettier/PHP plugin and PHP parser are development dependencies only.
Node.js 22+ and PHP 8.2+ are required to run this formatter; neither Node nor these
dependencies are required to boot PHP applications, install admin or generate CRUD.
The formatter selects tracked files only. Add new application source to Git before
including it. It does not recursively format ignored storage or credentials.

Mixed templates are tokenized without execution, formatted as PHP and HTML, and
restored without replacing their executable PHP with text. Complete `pre`/`textarea`
regions preserve their literal contents. Header/footer includes remain separate.
The formatter retains parentheses needed for dynamic `new ($state::class)` on PHP
8.2 and protects adjacent short echo blocks from printer elision. It preserves open
HTML boundaries in header/footer includes instead of inserting closing elements.
PHP AST comparison rejects changes to executable structure before writing a file;
HTML tag-boundary checks reject structural markup changes. Regression tests cover
these printer edge cases, escaped output, literal PHP close tags in strings,
verbatim text, invalid PHP rejection and repeatability.

## Python

```sh
python -m pip install -r tools/requirements-format.txt
python tools/format-python.py
python tools/format-python.py --check
```

Black is pinned and checks Python AST equivalence during formatting. Its settings
live in `pyproject.toml`. The helper selects tracked Python source and excludes
generated contract/runtime templates and private runtime directories. Python SDK
and adapter runtime dependencies are unchanged.

## Dart

```sh
cd sdk/dart
dart pub get
cd ../..
dart format sdk/dart examples/mobile tests/v3/contracts.dart
dart format --output=none --set-exit-if-changed sdk/dart examples/mobile tests/v3/contracts.dart
dart analyze sdk/dart
```

Resolve package metadata before formatting so Dart uses the language version declared
by `sdk/dart/pubspec.yaml`, including in a fresh checkout. CI performs the same setup.
Use the supported Dart SDK. Generated cross-runtime contract files are intentionally
excluded from source formatting so contract compiler `--check` remains deterministic.

## Generated source and upgrades

New MVC views, layouts, components and PHP scaffolds use readable multiline source.
The generator templates are readable in the framework source as well. There is no
runtime formatter and no new mandatory Composer dependency.

Existing application-owned PHP, views, controllers, policies and migrations are not
rewritten by `make:crud --admin`, regeneration or the staged upgrade flow. Apply any
desired formatting to your own tracked source explicitly after committing/backing it
up. Formatting application files changes their bytes; review owned-file receipts,
migration checksums and signed build artifacts under their existing policies.

Bundled third-party/minified starter assets, lockfiles, generated contracts, protocol
runtime templates, vendor directories and private storage are excluded. Do not
manually reformat those artifacts; use their existing build/compiler commands.
The auth assets in this release were regenerated with `node tools/build-auth-starters.mjs`
after formatting their first-party sources; their dependency versions are unchanged.
See `.prettierignore` and `pyproject.toml` for exact exclusions.

PHP formatting checks run on the PHP 8.2/8.3/8.4 CI matrix. Functional release checks
still cover real generated applications, HTTP/browser behavior, authorization and
upgrade preservation; formatting checks alone do not establish release readiness.
