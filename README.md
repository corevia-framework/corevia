<p align="center"><img src="docs/brand/corevia-logo.png" width="180" alt="Corevia logo"></p>

# Corevia 4.0.4 — Security, Stability & Production Reliability

V4.0.4 is a maintenance release for existing V4 applications, with diagnostic privacy,
production HTTP, CLI, dependency and build-integrity improvements. Read the
[release notes](docs/v4.0.4/RELEASE_NOTES.md), [upgrade guide](docs/v4.0.4/UPGRADE.md),
[operator guide](docs/v4.0.4/README.md) and [server acceptance report](docs/v4.0.4/SERVER_TESTS.md).
Release publication requires passing [GitHub Actions](https://github.com/corevia-framework/corevia/actions)
on the exact release commit. Test reports distinguish executed checks from unavailable targets.

This patch strengthens diagnostic privacy and failure handling, updates optional passkey
security dependencies, adds production doctor severities, conventional `--version` support,
explicit non-Git release-check applicability and a tested v4.0.3 upgrade baseline. Existing
modules, SDKs, protocols, admin layouts and application-owned PHP remain supported.

A modular PHP 8.2+ framework for web applications, APIs, durable workflows, multi-tenant services and optional Python/AI and mobile integrations. Start without a database, Node.js, Python, Redis or Docker; enable only the capabilities your application needs.

V4 adds application composition, staged upgrades, migrations and testing helpers, tenant-aware adapters, account/audit tools, scheduling and outbox delivery, bounded telemetry and AI/offline-client contracts. Bootstrap, Tailwind and React auth starters ship prebuilt assets.

**Supported release scope and test limits:** read the [V4 release notes](docs/v4/release.md), [20-workstream review](docs/v4/final-review.md), [upgrade guide](docs/v4/upgrade.md) and [unverified integrations and self-tests](docs/v4/optional-validation.md). Unavailable environments are explicitly deferred, not reported as passed. AI tool callbacks/processes require trusted code; they are not an OS sandbox.

The PHP core has no third-party runtime dependencies. CVP/1 and CVP/2 remain supported. V3 API compatibility and saved-state upgrade fixtures are retained; older tags remain available.

## What's new in v4.0.4

| Area | Included in 4.0.4 |
| --- | --- |
| Production HTTP | Fix false HTTP 413 responses for body-less Nginx/PHP-FPM requests; retain malformed-length rejection and bounded input reads. |
| Diagnostic privacy | Redact cookies, sessions, recovery codes, credentials, keys and structured payloads; bound recursive contexts and message size. |
| Failure handling | Preserve HTTP/API responses, module activation/cleanup and original failures when logging is unavailable. |
| Doctor | Add runtime/storage/driver/key severities and remediation, keep arbitrary configuration exceptions private and correctly handle disabled modules. |
| CLI | Add `--version`/`-V` without shadowing custom commands; fix Windows PHP child paths containing spaces, `!` and `%`. |
| Signed builds | Cover resources/views, public entry/assets and the CLI entry point by default; rebuild reviewed artifacts with retained keys. |
| Optional passkeys | Patch the optional verifier dependency lock and add private ceremony diagnostics; the historical intermittent enrollment 401 remains unresolved. |
| Data and upgrades | Extend typed CRUD, constraint/rollback/CAS, concurrent migration and v4.0.0–v4.0.3 customized-application upgrade acceptance. |
| Verification | Add focused static analysis, fail-closed advisory checks and Windows/MariaDB CI coverage; execute real Linux, SQL/NoSQL and isolated HTTPS tests. |

No framework schema migration or mandatory third-party runtime package is added. Existing
modules, admin themes, MVC/CRUD generators, APIs, SDK contracts and CVP protocols are retained.
Passkey-dependent deployments need their own authenticator acceptance; see the
[known-issue assessment](docs/v4.0.4/RELEASE_NOTES.md#known-issue-and-release-scope).

## What's new in v4.0.3

This patch combines native admin CRUD integration, readable developer source and
authentication, routing, generator and worker reliability fixes. Existing V4 modules,
public APIs, CVP/1 and CVP/2, CLI commands and language SDKs remain supported. The PHP
runtime gains no third-party dependency; formatting tools are optional development tools.

| Area | Included in 4.0.3 |
| --- | --- |
| Admin CRUD | `make:crud --admin` reuses the installed Bootstrap/Tailwind workspace, theme, branding, CSS and CRUD components for any generated resource. |
| Clean routes | `/admin/<resource>` and `/admin/api/<resource>`; module names do not create duplicated URL prefixes. |
| Resource security | Active admin membership, session authentication, CSRF and independent view/create/update/delete permissions; existing policies and tenant/owner constraints still apply. |
| Sidebar | Authorized, enabled resources only, with configurable labels, safe icons, grouping and ordering. |
| Working screens | Listing/detail, search, pagination, typed validation, create/edit forms, errors and permission-aware action buttons. |
| Existing resources | Declarative integration and safe regeneration retain existing PHP, migrations, controllers, custom middleware and business logic; standalone routes remain supported. |
| Generator safety | Installed-panel/profile checks, actionable errors, dry runs, URL/ownership collision checks, generation locking and rollback. |
| Readable source | Indented PHP/views, JavaScript/React, CSS, JSON, Python and Dart; multiline MVC templates, EditorConfig, pinned optional formatters and repeatable checks. |
| Local login | Validated `serve` origins when `APP_URL` is absent, clearer `doctor` diagnostics and correct admin recovery links; CSRF is preserved. |
| Account operations | Private administrator create/list/status/reset-password/unlock commands; recovery revokes sessions while retaining MFA and role policy. |
| UI refinements | Responsive admin navigation, keyboard handling, destructive confirmations, empty states, validation and pagination. |
| Runtime reliability | Route listings/lazy named routes/group isolation, generator snapshot races, in-memory workflow key collisions, cancellation reporting and fenced SQL failure diagnostics. |
| Diagnostic privacy | Sanitized lifecycle/event/exception logs, sample public health responses and opt-in bounded trusted-proxy context; production debug details remain private. |
| Compatibility | Composer project distribution, existing SDK versions, V3/V4 source/state upgrades and application-owned template preservation. |

Read the [release notes](docs/v4.0.3/RELEASE_NOTES.md),
[operator/configuration guide](docs/v4.0.3/README.md),
[native admin CRUD guide](docs/v4.0.3/admin-crud.md),
[formatting guide](docs/v4.0.3/FORMATTING.md) and
[upgrade instructions](docs/v4.0.3/UPGRADE.md). The
[implementation report](docs/v4.0.3/REPORT.md) records the stabilization work; the
[admin CRUD report](docs/v4.0.3/ADMIN_CRUD_REPORT.md) explains its security boundaries.

## Native admin CRUD integration

~~~sh
php corevia admin:install
php corevia make:crud Invoice --module=Billing --admin --fields="reference:string:unique,amount:decimal(10,2),active:boolean" --menu-label=Invoices --menu-icon=file --menu-order=10 --menu-group=Finance
php corevia migrate --module=Billing
php corevia test:app
php corevia serve
~~~

This mounts /admin/invoices and /admin/api/invoices in the installed workspace, registers
resource-specific permissions and an authorized menu entry, and inherits the existing
theme/layout/branding. Repeat with --admin to integrate an existing generated resource
without overwriting its PHP or migrations. See the [native admin CRUD guide](docs/v4.0.3/admin-crud.md)
for permissions, menu options, dry-run, safe regeneration and custom layouts.

The reserved `superadmin` role sees new resources automatically. Other roles need
explicit `admin.resources.billing.invoices.view`, `.create`, `.update` and `.delete`
grants as appropriate in **Roles**. A view grant controls sidebar visibility; write
permissions independently control each operation. Disabled modules are hidden.

To integrate an existing generated resource while preserving its PHP and migrations:

```sh
php corevia make:crud Invoice --module=Billing --admin --dry-run
php corevia make:crud Invoice --module=Billing --admin --menu-group=Finance
```

Menu icons: `table`, `users`, `briefcase`, `box`, `folder`, `chart`, `file`. Menu order
accepts -1000 through 1000. Choose `--admin-path` during initial integration to resolve
URL collisions. Existing schemas/URLs are not silently changed during regeneration.
Ordinary `make:crud` without `--admin` retains standalone behavior. React auth and API
consumers remain supported; the native PHP admin installer targets Bootstrap/Tailwind.

## Readable code for developers

Framework source and new scaffolds use readable spacing and multiline code, especially
PHP/HTML views. From a Git checkout, optionally install the contributor tools:

```sh
npm --prefix tools ci --ignore-scripts
npm --prefix tools run format
npm --prefix tools run format:check
```

PHP/Python use four spaces; JavaScript, CSS, JSON and Dart use two. No formatting tool
is required to run the framework or generate an application. Existing application-owned
files are preserved during upgrades and admin integration. See the
[formatting guide](docs/v4.0.3/FORMATTING.md) for Python/Dart commands, template handling,
excluded generated/bundled artifacts and tests.
For Dart development, run `dart pub get` inside `sdk/dart` before formatting so fresh
checkouts use the package's declared language version consistently with CI.

## Features introduced in v4.0.2

Build application-owned MVC components individually or generate a complete resource:

~~~sh
php corevia make:crud Product --module=Inventory --web --api --fields="name:string,price:decimal(10,2),active:boolean"
php corevia migrate --module=Inventory
php corevia test:app
php corevia admin:install
php corevia serve
~~~

The admin installer securely prompts for the first administrator and performs its own
required migrations. It needs the selected SQL PDO driver; an unconfigured fresh
application uses private SQLite. It preserves existing connection credentials.
Log in at /admin/login; the resource is at /inventory/products and
/api/inventory/products. No Node build is needed for Bootstrap or Tailwind PHP pages.

Read the [generator and CRUD guide](docs/v4.0.2/application-development.md),
[admin/security guide](docs/v4.0.2/admin.md),
[module/migration guide](docs/v4.0.2/modules-and-migrations.md),
[durable branches and jobs](docs/v4.0.2/workflows-and-jobs.md) and
[v4.0.2 upgrade guide](docs/v4.0.2/upgrade.md) and
[production/debug error pages](docs/v4.0.2/error-pages.md).
React auth remains supported; admin/CRUD React generation is explicitly rejected
with prerequisites rather than producing an incomplete dashboard.

## Setup

**Requirements:** PHP 8.2+ with JSON. The starter needs no database, Node.js, Python, Redis, or Docker.

The project is registered on Packagist. Create an application from the latest published V4 tag with:

```sh
composer create-project corevia-framework/corevia myapp "^4.0"
cd myapp
php corevia doctor
php corevia route:list
php corevia serve
```

Composer infers versions from Git tags. The command above selects the latest compatible
stable version available in Packagist; registry updates can lag behind a new GitHub tag.
No custom repository is needed for public releases. To request this exact patch after
its registry metadata is available, use `composer create-project corevia-framework/corevia myapp "4.0.4"`.

For tagged source, download the [V4.0.4 source ZIP](https://github.com/corevia-framework/corevia/archive/refs/tags/v4.0.4.zip), extract it, and open a terminal in the extracted project directory. Or clone the release:

```sh
git clone --branch v4.0.4 https://github.com/corevia-framework/corevia.git myapp
cd myapp
composer install
php corevia serve
```

Open **http://127.0.0.1:8081**. Composer is recommended; the included loader also lets you start directly with `php corevia serve` when Composer is unavailable. Each fresh installation creates its own private signing key and runtime files on first use.

The development server is for local use. In production, point the document root at `public/` and give the PHP process write access to private `storage/`; do not make the whole application world-writable. Configure settings through process environment variables and `config/settings/`. `.env.example` documents the variables; copying it to `.env` does not load them automatically. No database migration, account creation, email delivery or application hook runs during Composer installation.

Build your application in `app/`, `routes/web.php`, `resources/views/`, `public/assets/`, and `config/settings/`. The `packages/` directory contains the framework and should normally stay unchanged. `.gitignore` excludes local/generated data; it does not prevent people from modifying files in their own copy.

Read [Getting started](docs/getting-started.md), the [web guide](docs/v2/web.md), and the [database guide](docs/v2/databases.md). The root project bundles all modules, SDKs, starter assets, examples and CLI test support. The optional split runtime/application distribution remains available separately; it is not required by the root project's Composer installation.

For a separate task tutorial, use the [database-free learning project](test-project/README.md). Run `php test-project/console.php serve` and open http://127.0.0.1:8091 to create tasks and inspect each flow step. Its [database guide](test-project/DATABASE.md) explains how to switch task storage to PDO/MySQL later.

Requirements: PHP 8.2+ with JSON. PDO SQLite is optional for the checkout sample and persistence adapter. Composer is supported; the included PSR-4 loader also allows immediate local use. Node.js 22+ and Python 3.10+ are needed only for SDKs and cross-language tests.

```sh
composer install
php corevia doctor
php corevia flow:run checkout --input=examples/checkout.json --key=demo-checkout
```

The checkout creates a **simulated** payment and order in SQLite. Notification delivery intentionally fails, so its result is `completed_with_warnings`. Without a realtime process, event delivery also reports a warning. Corevia does not charge money or send email in this sample.

## HTTP and realtime demo

Run these in separate terminals from the project directory:

```sh
php corevia realtime:start
php corevia serve
```

Open **http://127.0.0.1:8081/demo.html**. Click **Run checkout** to view step results and receive `order.updated` over WebSocket. The default listener uses port 8080 and authenticated local IPC on port 8082. Keep the realtime process running independently of PHP-FPM.

```sh
curl -X POST http://127.0.0.1:8081/checkout \
  -H 'Content-Type: application/json' \
  -H 'Idempotency-Key: checkout-example-1' \
  --data-binary @examples/checkout.json
php corevia flow:show <run-id>
```

To recover the notification service in the demo, create `storage/notifications.online`:

```powershell
New-Item -ItemType File -Path storage/notifications.online
php corevia flow:retry <run-id> 5
```

On Unix, use `touch storage/notifications.online`. Indexes are zero-based: notification is step 5, broadcast is step 6. Retry executes only that failed non-critical step, with the same operation key; payment and order creation are preserved. Recover a broadcast warning after starting realtime with `php corevia flow:retry <run-id> 6`. Stop realtime gracefully with `php corevia realtime:stop` or SIGINT/SIGTERM on Unix.

## Python integration

The sample uses a local fraud threshold by default to keep PHP-only setup simple. For the complete PHP → Python → WebSocket demo, set the worker settings in both the Python and PHP terminals **before** starting the servers:

```powershell
$env:COREVIA_WORKER_TOKEN = 'choose-a-development-shared-secret'
$env:COREVIA_FRAUD_URL = 'http://127.0.0.1:8090/cvp'
python examples/python_worker.py
```

In another terminal with the same environment settings:

```powershell
php corevia realtime:start
```

In a third terminal with the same settings:

```powershell
php corevia serve
```

On Unix, export `COREVIA_WORKER_TOKEN` and `COREVIA_FRAUD_URL` instead. Use your installed Python executable if the `python` alias is unavailable. `php examples/remote.php` calls the Python `ai.analyze` action. Remote fraud calls report `fraud_runtime: python` in checkout state and preserve the flow trace ID. The worker's analysis action counts words and characters; it does not call an AI provider.

## Architecture

```text
HTTP / CLI / event / scheduled invocation
                 ↓
Module registry → Flow engine → Action runner → explicit result
                     ↓               ↓
                  RunStore       EventBus contract
                     ↓               ↓
                 PDO SQLite      realtime broadcaster → WebSocket clients

PHP RemoteAction ← JSON CVP/1 over HTTP → Python Worker
JavaScript / React Native ← HTTP + CVP/1 WebSocket → Corevia
```

| Directory | Responsibility |
| --- | --- |
| `packages/core` | Container, module registry, actions, flows, state, events, validation, result/store/logging contracts |
| `packages/http` | Routing, JSON, middleware, CORS, flow adapter, explicitly enabled action gateway |
| `packages/protocol` | CVP/1 validation/serialization and timeout-bounded remote action calls |
| `packages/persistence-pdo` | SQLite PDO run store, step logs, atomic idempotency reservations and retry locks |
| `packages/realtime` | WebSocket frames/server, rooms, private authorization, heartbeat, authenticated local IPC |
| `packages/cli` | Commands, diagnostics and generators |
| `sdk/js`, `sdk/python` | Independent public protocol clients and external worker |
| `app` | Orders, Payments, Notifications demo modules and idempotent demo ledger |
| `protocol` | Shared schema and valid/invalid fixtures |

Core never imports HTTP, PDO or realtime implementations. Modules register explicitly; registration is isolated and transactional in memory. Dependencies are booted first. A flow can only use actions owned by its module or explicitly declared dependencies. Duplicate IDs/public names, missing dependencies, disabled dependencies and cycles are reported per module. Unrelated healthy modules continue booting.

## Runtime API

```php
use Corevia\Core\{Corevia, Action, ExecutionContext, State, Flow, Module, ModuleContext};

final class Increment implements Action
{
    public function handle(State $state, ExecutionContext $context): State
    {
        $state->data['count'] = ($state->data['count'] ?? 0) + 1;
        return $state;
    }
}

final class CounterModule implements Module
{
    public function name(): string { return 'counter'; }
    public function dependencies(): array { return []; }
    public function register(ModuleContext $context): void
    {
        $context->actions(['counter.increment' => Increment::class]);
        $context->flows([
            Flow::define('count')->step('counter.increment')->critical(),
        ]);
    }
}

$app = Corevia::create(basePath: __DIR__);
$app->modules([CounterModule::class]);
$app->boot();
$result = $app->run('count', ['count' => 0], key: 'operation-1');
```

Steps accept a registered action name or registered action class. Class-based actions must still belong to the module/dependencies. `State` stores JSON-compatible data; subclass it for typed domain accessors, as in `CheckoutState`. Actions have a uniform `State` signature and may return the same state subtype or an `ActionResult`. Container bindings supply explicit dependencies; class constructors support recursive object autowiring.

```php
Flow::define('example')
    ->step('cart.validate')->critical()
    ->step('payment.charge')->critical()->retry(2, delayMs: 100, exponential: true)
    ->step('email.send')->nonCritical()->retry(5)
    ->step('audit.write')->when(fn (State $s) => $s->data['audit'] ?? false);
```

`retry(2)` means one initial attempt plus two retries. Only failures explicitly marked `retryable` are retried. Delay doubles when requested, bounded to 30 seconds. Unexpected exceptions become `ACTION_EXCEPTION`, are logged without exception messages, and are not retried automatically. Failed attempts discard state mutations; actions must separately protect side effects with `$context->operationKey('action.name')`. External providers must honor those keys.

Critical failures stop the flow; non-critical failures allow later steps. Every run contains state snapshots, per-step status/timing/attempts, errors, trace/request IDs and timestamps. Final status is `completed`, `completed_with_warnings` or `failed`. Conditions may skip steps; condition exceptions fail the flow. `running` is an intermediate persisted status returned for a concurrent duplicate request.

Idempotency keys are scoped to flow name. Identical input returns the existing run; changed input yields `IDEMPOTENCY_CONFLICT`. The hash uses PHP's JSON representation of the input, including key ordering. Use the same payload representation for repeated calls. Persisted idempotency lasts until explicitly removed from storage. Failed critical runs are not rerun under the same key.

See [API examples](docs/api.md), [protocol](docs/protocol.md), [deployment and limitations](docs/deployment.md), and [contribution guidance](CONTRIBUTING.md).

## SDK examples

JavaScript package is provided locally under `sdk/js` and has not been published to npm:

```js
import { CoreviaClient } from './sdk/js/index.js';
const client = new CoreviaClient({
  baseUrl: 'http://127.0.0.1:8081',
  realtimeUrl: 'ws://127.0.0.1:8080/realtime',
  token: () => yourSessionToken,
});
client.onError(error => console.error(error.code));
const unsubscribeHandler = client.channel('orders').on('order.updated', (data, envelope) => {
  console.log(data, envelope.meta.trace_id);
});
// The demo gateway exposes only orders.get, and only when COREVIA_API_TOKEN is set.
const { data, requestId, traceId } = await client.call('orders.get', { run_id: 'run_...' });
client.disconnect();
```

Reconnect restores subscriptions. Event delivery is live; missed events are not replayed. React is optional: `sdk/js/react.js` exports `CoreviaContext` and `useCoreviaAction`. Standard fetch, AbortController and WebSocket implementations support React Native; no DOM, TextEncoder or Node Buffer is required by the client. Native push/background execution is outside V1.

```python
from corevia import Worker
worker = Worker('http://127.0.0.1:8090', token='development-shared-secret')

@worker.action('ai.analyze')
def analyze(payload):
    return {'characters': len(payload['text'])}

worker.run()
```

Use `PYTHONPATH=sdk/python` or install with `pip install ./sdk/python`. The Python package has no third-party runtime dependencies.

## Tests

```sh
composer validate --strict
composer lint
composer test
node --test sdk/js/test/*.test.js
PYTHONPATH=sdk/python python -m unittest discover -s sdk/python/tests -v
PYTHON=python node tests/integration.mjs
```

PowerShell:

```powershell
$env:PYTHONPATH = "$PWD\sdk\python"
$env:PYTHON = 'python' # Or the absolute path to your installed executable
python -m unittest discover -s sdk/python/tests -v
node tests/integration.mjs
```

Integration tests use dynamic loopback ports and isolated temporary storage. They start and stop actual PHP/Python/realtime processes, check SDK event delivery/reconnect, private channel authorization, persistent HTTP idempotency, critical failures and CLI retry. Shared CVP fixtures run in all three languages. GitHub Actions is configured for PHP 8.2, 8.3 and 8.4.

## CLI

```text
serve                         routes                       modules
flow:list                     flow:run <name> --input=file.json [--key=key]
flow:show <run-id>             flow:retry <run-id> <step-index>
realtime:start                realtime:stop                doctor
make:module <Name>            make:action <Name>           make:flow <Name>
```

Generators refuse existing files and require PascalCase names. Generated actions/flows live under `app/Generated`; register them explicitly. Generated modules are added to the bootstrap module list. Server host/port options use `--host=127.0.0.1 --port=8081` for HTTP and port 8080 for realtime.

MIT licensed. Contributions should preserve package boundaries, restrictive defaults and cross-language tests.

Read the historical [V3 foundation guide](docs/v3/foundations.md), [architecture checks](docs/v3/architecture.md), [production acceptance](docs/v3/production-readiness.md) and [progress record](docs/v3/progress.md). The PHP framework release is 4.0.4; unchanged JS, Python and Dart SDK metadata remains 4.0.0. Protocol versions remain CVP/1 and CVP/2. Package-registry publication is separate from GitHub source publication.
