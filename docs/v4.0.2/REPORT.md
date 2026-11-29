# Corevia v4.0.2 implementation and testing report

Implementation scope: the locked master specification, followed in P0 → P1 → P2 order.
Specification SHA256: 90bf0eeb827c7412b8bbdb60e1600b7c76dd9161ad0d40c7fe78d05e1e2433fc.

Baseline: fetched main / 86a0ef916ca817771ecc8f34df66e43c042d64a7 (v4.0.1).
Implementation branch: feature/v4.0.2-completion.
Worktree: storage/v402-workspace beneath the original checkout.
Existing untracked application/auth-starter files in the original checkout were preserved.

The features below are implemented and have executed local tests. External acceptance is
listed separately. Dated checkpoints below describe their state when recorded. Final
push/CI/tag status must be checked against GitHub; local evidence alone does not certify
publication or every deployment environment.

## Feature-by-feature result

All paths below are relative to the implementation worktree. The full changed-file
inventory is [CHANGED_FILES.md](CHANGED_FILES.md).

| Requirement | Status | Implementation | Executed evidence |
| --- | --- | --- | --- |
| P0-1 module generation and deterministic registration | DONE | cli/ScaffoldGenerator; core/ApplicationFiles, GeneratedModules, GeneratedModule, ModuleRegistry and CompositionPlan under packages/ | tests/v402/p0.py: real boot, enabled/disabled modules, profiles, dependency order, invalid/cyclic isolation and collisions |
| P0-2 module-owned actions and flows | DONE | ScaffoldGenerator; ModuleContext; GeneratedModule | p0.py: generated action and flow execute; owning/dependency scope and duplicate registration checks |
| P0-3 scoped migration generation and execution | DONE | cli/MigrationPaths; persistence-pdo/SchemaDefinition and existing MigrationRunner | p0.py; data-views.php; upgrades.py: create, status, rollback, checksums and retained history |
| P0-4 CLI discovery/help/extensions | DONE | cli/CommandCatalog, CommandInput, ApplicationCommand and Console | p0.py: list/help/--help/aliases/options/unknown inputs, scoped extension execution and no discovery-time application execution |
| P0-5 historical compatibility and upgrades | DONE | cli/ApplicationUpgrade; tools/v4-package.py source baselines | Actual V3, v4.0.0 and v4.0.1 fixtures; saved state, operation keys, migrations, edited app data, original rollback and customized-framework refusal |
| P1-0 shared individual scaffolding | DONE | cli/MvcGenerator, ScaffoldGenerator and ScaffoldPlan | All generators below; no-overwrite, collision, path safety, previews and generated runtime execution |
| P1-1 one-command complete CRUD | DONE | MvcGenerator plus auth/ResourceController, ResourcePolicy, FormRequest; persistence-pdo/DataModel | mvc.py: actual generated web forms and REST create/list/show/update/delete, errors, pagination and generated tests |
| P1-2 validation and resource responses | DONE | core/Validator; persistence-pdo/DataValidation; http/ResourceSerializer | data-views.php and mvc.py: nested validation, nullable/enum/date/number constraints, typed booleans/decimal strings, bounded pagination, 400/404/409/422 and output allowlists |
| P1-3 flow definition validation | DONE | core/FlowValidator, Corevia, ModuleRegistry and FlowEngine | flow-validation.php: invalid policies and missing/undeclared actions fail before effects; changed definitions cannot bypass retry validation |
| P1-4 explicit transactions and tenant authority | DONE | persistence-pdo/SqlConnection, DataModel and GeneratedData | data-views.php and mvc.py: nested savepoints, original exception preservation, shared service transaction rollback, tenant scoping and live revocation |
| P1-5 route generation and inspection | DONE | cli/GeneratedRoutes; http/RouteProvider, Router and Route | p0.py and mvc.py: methods, groups, middleware, resources, structural collisions, names and owner/handler filtering |
| P1-6 one-command working admin | DONE | cli/AdminInstaller; auth/AdminPanel, AdminRepository and AdminConnections; generated app-owned admin module | admin.py: exactly one fresh install, real login/dashboard/users/roles/settings/audit, secure bootstrap, rerun/recovery/customization refusal and denial matrix |
| P1-7 views/layout inheritance | DONE | http/View, ViewFrame and TrustedHtml; MvcGenerator | data-views.php and mvc.py: nested inheritance, sections/partials, missing/cyclic layouts, escaping, module paths and traversal/symlink protection |
| P1-8 frontend compatibility | DONE within documented stack matrix | Existing StarterInstaller/assets; new PHP/JSX generators | phase-b.py all three auth/AI stacks; existing auth browser suites for Bootstrap/Tailwind/React; new Bootstrap/Tailwind admin browser suites; assets reproducibility check |
| P2-1 durable conditional branches | DONE | core/Flow, FlowGraph and FlowEngine | branching.php: true/false/nested graphs, persisted pause/resume/retry, one saved decision, predicate-state isolation, explicit end, invalid graphs and unchanged legacy linear hashes |
| P2-2 existing SQL queue supervision | DONE | core/SupervisedQueue, JobControl, JobWorker; persistence-pdo/SqlCoordinator; cli/GeneratedJobs and operator commands | queue.php and queue.py: competing workers, killed-process recovery after lease expiry, 11-second heartbeat beyond initial 10-second lease, stale fencing, cancellation races, retry/dead inspection, stable effect key and scoped cleanup |

The architecture policy was kept intact. HTTP depends on an explicit RouteProvider port;
MVC authorization adapters live in Auth, and CLI composition uses the existing audited
configuration/bootstrap loaders. The architecture checker and all six negative regression
fixtures pass. No core-to-HTTP/database/application dependency exception was introduced.

### Every individual generator

The generator implementation is packages/cli/src/MvcGenerator.php, sharing ScaffoldPlan
with aggregate CRUD. Module/action/flow/migration scaffolding also uses ScaffoldGenerator.
These are functioning application classes/templates/registrations, not empty CRUD bodies.

| Generator | Status | Actual output / execution | Tests |
| --- | --- | --- | --- |
| make:controller | DONE | app/Controllers; invokable handler or full resource/API adapter | mvc.py plus fresh Composer walkthrough |
| make:model | DONE | app/Models; declared fields, prepared data mapper and optional migration | data-views.php; mvc.py; walkthrough |
| make:migration | DONE | ordered database/migrations JSON, or module-scoped migration | p0.py; mvc.py; real migrate/status/rollback |
| make:view | DONE | resources/views; escaped PHP template or JSX component | mvc.py; data-views.php |
| make:layout | DONE | layouts with sidebar/topnav and sections; supported stack assets or JSX layout | mvc.py; inheritance tests; admin browser |
| make:request | DONE | app/Requests; executable model-aware validation | generated-runtime check in mvc.py |
| make:middleware | DONE | app/Middleware; real resource permission guard | mvc.py: remote caller denied |
| make:route | DONE | explicit routes/generated declaration with owner and handlers | p0.py; mvc.py: real /probe and module resources |
| make:service | DONE | app/Services; real model data operations through DI | mvc.py: create/find/update/delete and transaction rollback |
| make:job | DONE | app/Jobs; explicit deterministic queue handler | mvc.py; queue.py: actual CLI dispatch and scoped dependencies disposed |
| make:command | DONE | app/Commands; explicit command metadata and validated argument handling | p0.py; mvc.py; actual import:articles invocation |
| make:test | DONE | app/Tests; real isolated SQLite model lifecycle/mass-assignment test | test:app in mvc.py, walkthrough and installed demo |
| make:seeder | DONE | app/Seeders; development-only model persistence | actual seed:run in mvc.py and walkthrough |
| make:factory | DONE | app/Factories; deterministic schema-matching values and overrides | generated seeder/test execution |
| make:policy | DONE | app/Policies; existing Gate/resource authority | mvc.py plus authenticated demo and data-scope tests |
| make:resource | DONE | app/Resources; explicit safe response fields | mvc.py verifies credential redaction |
| make:component | DONE | resources/views/components; escaped reusable partial | mvc.py executes malicious-input escaping |
| make:crud | DONE | All resource components, forms, routes, migration, factory/seeder and runnable test | 76-check MVC acceptance plus fresh installed authenticated demo |

Module selection places classes under app/<Module>/<kind>/ and views beneath
resources/views/modules/<module>/. Common options include --module and --dry-run where
applicable; each command's help lists its exact options. React view/layout output is actual
JSX. React admin/CRUD generation is explicitly rejected with supported alternatives, as
allowed by the specification; no unfinished React dashboard is installed.

### Admin functionality

| Capability | Status | Evidence |
| --- | --- | --- |
| Secure first administrator in the same install invocation | DONE | Private stdin bootstrap tested; password hashes, no secret CLI arguments/output/default account, no public first-admin registration |
| Immediate route/assets/schema/login readiness | DONE | Installer verifies runtime and /admin/login; required schema applied explicitly; login and DB-derived counts tested |
| Login/logout/profile/password/session safety | DONE | AuthService reused; CSRF, rotation, stale-session denial and authenticated profile change tests |
| User CRUD/search/pagination/disable/reactivate/reset/roles | DONE | Real HTTP/database operations and protected role assignment |
| Role and known-permission management | DONE | Permission allowlist, live Gate resolution, protected final superadmin and self-lockout checks |
| Persistent branding/theme/layout/timezone/contact/SEO/sender settings | DONE | HTTP persistence, reload/browser checks, validated custom colors and real multipart logo upload |
| Audit records and protected paginated view | DONE | Actor/action/target/time stored; credentials/tokens/request bodies excluded |
| Access-control and invalid-state matrix | DONE | All protected API categories, unauthenticated/limited users, CSRF, mass assignment, last-superadmin and edited installation checks |
| Existing identity configuration and unrelated accounts | DONE | Legacy JSON auth starter fixture and optional IdentityDirectory port; configuration bytes preserved |
| Idempotency and interrupted-install ownership | DONE | Rerun does not duplicate records; stage receipt resumes; edited files and unowned tables refused |
| SQLite execution | DONE | Fresh one-command install and all HTTP/browser suites |
| MySQL/PostgreSQL native DDL and configured selection | DONE implementation; DEFERRED live acceptance | Three-driver DDL/selection tests and private SQLite execution; no claim of a live external SQL admin test |
| Human interactive hidden-password keyboard entry | DEFERRED manual acceptance | Terminal implementation provided; secure non-interactive path actually executed |

Actual screenshots: [login](images/admin-login.png),
[desktop dashboard](images/admin-dashboard-desktop.png),
[mobile users](images/admin-users-mobile.png),
[teal](images/admin-theme-teal.png), [blue](images/admin-theme-blue.png),
[dark](images/admin-theme-dark.png). These were captured from the real test application.

## Commands and resulting application

The complete, actually executed 22-command individual sequence is in
[generator-walkthrough.md](generator-walkthrough.md). The model/controller/request/
migration/layout tutorial is in [application-development.md](application-development.md);
[templates-and-frontends.md](templates-and-frontends.md) covers inheritance and the stack matrix.

The full resource/admin sequence, executed against a fresh Composer-installed project:

~~~sh
php corevia make:crud Product --module=Inventory --web --api --fields="name:string:unique,price:decimal(10,2),active:boolean"
php corevia migrate --module=Inventory
php corevia admin:install --credentials-stdin
php corevia test:app
php corevia admin:status
php corevia serve
~~~

The secure stdin JSON comes from a private source, not a password in shell history.
Interactive users run admin:install without the stdin flag.

Resulting paths include app/Inventory/Models/Product.php,
Controllers/ProductController.php, Requests/StoreProductRequest.php,
Policies/ProductPolicy.php, Resources/ProductResource.php, Factories/ProductFactory.php,
Seeders/ProductSeeder.php, Tests/ProductTest.php and a checksummed module migration.
The module-relative directories are beneath app/Inventory. Views are under
resources/views/modules/inventory/products; the layout is layouts/Dashboard.php.
Admin creates its separate app/Admin module, controller/repository, owned views/assets/
routes and private installation receipt. See [admin.md](admin.md) for exact storage semantics.

URLs: /admin/login, /admin, /inventory/products and /api/inventory/products.
Executed evidence: unauthenticated API 403; login page 200; login followed by dashboard
200; authenticated create 201; show 200; update 200; HTML list 200; delete 204;
missing record 404; logout followed by API denial 403.

The reusable first-party acceptance command is:

~~~sh
python tests/v402/composer-demo.py
~~~

It leaves a complete private demo beneath storage/composer-project-<random>/composer-project.
Its random test administrator credential is kept only in that installed application's
ignored storage/demo-admin-private.json. The HTTP test server is stopped automatically.
See [demo.md](demo.md) for the exact measurement and safe local launch instructions.

Measured first authenticated create: 141.711 seconds, including two archive/install
validations, application generation, migrations, admin install, generated tests, HTTP
startup and login. No claim is made about human typing, network download speed or a
universal setup-time SLA.

## Executed tests

These are reported harness checks/groups, not an invented combined assertion total.
The final source-bound acceptance supplement and individual command logs are private
under storage/v402-final-evidence-security/ and storage/final-validation/. They are intentionally
excluded from distribution. Run release:check to query the final consolidated evidence;
GitHub CI evidence on the exact final commit is a separate mandatory gate.

| Check | PHP 8.2.12 | PHP 8.3.35 | PHP 8.4.28 |
| --- | --- | --- | --- |
| Full php corevia test | PASS: 109 PASS groups | PASS: 109 PASS groups | PASS: 109 PASS groups |
| PHP lint | PASS: 456 files | PASS: 456 files | PASS: 456 files |
| Composer validate --strict | PASS | PASS | PASS |
| P0 acceptance | PASS: 61 checks | PASS: 61 checks | PASS: 61 checks |
| MVC acceptance | PASS: 76 checks | PASS: 76 checks | PASS: 76 checks |
| Admin acceptance, sequential | PASS: 75 checks | PASS: 75 checks | PASS: 75 checks |
| Patched WebAuthn minimum/parser | PASS: 9 checks | PASS: 9 checks | PASS: 9 checks |
| Queue/process acceptance | PASS: 17 groups | PASS: 17 groups | PASS: 17 groups |

The native suite reported no SKIP lines in these runs. External service suites were
not selected; absence of a SKIP line does not mean external environments were tested.

Three initial concurrent admin runs timed out during HTTP operations. Each was rerun
sequentially and passed with the existing timeout. Those initial failures are retained
in private logs and are not counted as passes or treated as a throughput benchmark.

Additional executed results:

- Bootstrap admin: 76 HTTP/CLI checks with browser coverage; Tailwind with legacy auth:
  78 checks. Each browser run captured six screens, verified persisted themes and
  performed real accepted PNG / rejected SVG upload requests.
- JavaScript SDK: 17 tests passed, zero failed/skipped.
- Python SDK: 22 tests passed, zero failed.
- PHP/Python/JavaScript CVP contracts, full cross-language integration, architecture
  and its six negative fixtures passed.
- Existing Bootstrap/Tailwind/React browser auth ran against JSON and SQLite, including
  account recovery/deletion, role gating, token privacy and SQL-mode MFA/provider-neutral
  OAuth fixtures. Live identity-provider sign-in is not implied.
- Existing phase-b composition and upgrades, actual v4.0.0/v4.0.1 upgrades, V3 compatibility/
  persisted-data restoration, SQL concurrency, remote cancellation, cross-runtime budgets,
  outbound HTTP bounds and auth asset verification passed.
- Dart analysis, contract/offline queue tests and native JS/Dart/PHP sync HTTP passed.
- Virtual WebAuthn browser enrollment/login/removal and replay/origin/signature negatives passed for JSON and SQLite. This is not physical-authenticator acceptance.
- A 30.025-second worker lifecycle run completed 23,225 jobs/cleanups with 929 injected failures, zero post-warmup allocated-memory growth and real killed-worker/lease-expiry recovery with one effect. This is a bounded local fixture, not a production throughput claim.
- Both Composer and Git project ZIPs passed offline create-project ^4.0, strict PSR-4
  autoload, CLI/config/storage, database-free HTTP, private-webroot and synthetic-secret
  exclusion tests. The installed project identifies itself as 4.0.2.

Reproduce the final consolidated, source-bound local bundle after staging intended sources:

~~~sh
python tools/v4-acceptance.py --output=storage/new-v402-evidence --browser --auth-ui --mobile --ai-ui --passkeys --worker-endurance --soak-seconds=30
~~~

Use a new output directory and configure installed browser/Dart development paths when
needed. The optional passkey tests use locked development dependencies; they do not add
a framework runtime dependency. The runner records actual failures and does not certify
GitHub CI or external services. Keep its evidence private.

## Packaging and compatibility

The root Composer package remains corevia-framework/corevia, type project, requiring
PHP >=8.2 and ext-json. No third-party runtime dependency was introduced. All modular
packages, CVP/1, CVP/2, SDKs and integrations are retained. Framework/split artifact
metadata is 4.0.2; unchanged SDKs retain their independent versions.

The public Packagist project is registered. Local Composer tests supply an isolated
candidate package map; they do not claim that public ^4.0 already resolves v4.0.2.
Verify that resolution only after an approved tag and Packagist refresh. Existing
archive exclusions were verified against synthetic credentials/runtime files while
retaining every tracked package/protocol/SDK/starter resource. No Composer install
hook migrates a database, creates an account or sends a message.

No public API was removed. The optional WebAuthn bridge now rejects known-vulnerable
versions below stable 5.3.13; this verified security exception requires an application
choosing passkeys to update its optional dependency. WorkQueue remains unchanged; supervision is an optional port.
Legacy templates, routes, explicit modules and linear flow hashes retain regression
coverage. Invalid flow declarations and structurally ambiguous generated routes now
fail explicitly, with diagnostics, before effects.

## Upgrade risks and deferred acceptance

- Follow [upgrade.md](upgrade.md). Back up matching code, keys, configuration, private
  state and external databases; use a staged copy and verify application-specific behavior.
- SQL transactions cover one connection. Admin identity/metadata stores are not a
  distributed transaction. MySQL DDL is not a backup or a transactional rollback guarantee.
- Fresh admin-only identity configuration is protected from later silent auth-starter
  replacement. Install auth first if public account screens are needed. Custom identity
  adapters implement IdentityDirectory only when opting into the admin directory.
- Generated CRUD uses a declared SQL data mapper; document databases are not silently
  converted to SQL. Admin can use separate private SQLite when an app defaults to NoSQL.
- Branch predicate/configuration changes require deliberate versioning. Queue cancellation
  remains cooperative; external effects need application idempotency and operator supervision.
- Live MySQL/PostgreSQL admin acceptance, real OAuth/OIDC/SMTP, Docker, shared hosting,
  AWS/Azure, physical authenticators/mobile devices, production collector backends,
  human assistive-technology review, long workload certification and an independent
  security audit remain DEFERRED for this candidate. Historical acceptance is not
  represented as a fresh run.
- Manual hidden-password terminal entry remains unverified; secure stdin installation
  was exercised. React admin/CRUD is explicitly unsupported, not advertised as completed.
- GitHub CI on the final candidate commit and subsequent public Packagist tag resolution
  remain release gates. No CI result or public publication has been fabricated.

## Release readiness checklist

- [x] Locked-spec audit before implementation and P0/P1/P2 local phase commits.
- [x] Every individual generator plus full CRUD and one-command working admin.
- [x] Real SQL/HTTP/browser/security/branch/job/recovery tests and PHP compatibility.
- [x] Fresh offline Composer installation and a measured authenticated demo.
- [x] User guides, screenshots, upgrade guidance, changelog and proposed release notes.
- [x] Preserve package name/type, protocols, optional integrations and existing app files.
- [x] Keep credentials, test state and generated artifacts ignored/excluded.
- [ ] Complete the combined publication gate: matching source-bound local evidence and GitHub CI; query release:check.
- [ ] Obtain approval to push; require GitHub CI on the exact final release commit.
- [ ] Resolve/accept documented environment-specific deferrals.
- [ ] Obtain explicit approval before any tag/release/Packagist operation.
- [ ] Verify public v4.0.2 Composer resolution after approved publication.

The final source-bound JSON supplement is generated after this report so tracked sources
remain immutable during acceptance. Its actual result and release:check are authoritative;
local success cannot substitute for GitHub CI on the exact final commit.

Local source commits before the final handoff documentation:
0e28e0f (audit), 3bc264e (P0), 649213e (P1), bc51a74 (P2),
35a8aea (Composer demo/version/upgrade documentation), e37a3c9 (complete handoff report).
Use git log and git rev-parse HEAD in this worktree for the final documentation commit.

Proposed GitHub notes: [release-notes.md](release-notes.md).

## Advisory gate correction during final acceptance

The first frozen-source run completed 38 of 39 checks successfully. Its live Composer
audit reported eight advisories affecting the optional web-auth/webauthn-lib 5.3.12
and symfony/serializer 7.4.23 acceptance dependencies. This was a real release blocker,
not waived as an unavailable environment.

A targeted minimal update changed only those two locked packages to 5.3.17 and 7.4.25:
zero installs and zero removals. The root framework composer.json still adds no runtime
dependency. WebAuthnVerifier rejects versions below stable 5.3.13 and unsupported/prerelease
versions. A new regression test exercises the real bridge with isolated dependency
metadata and rejects an oversized declared CBOR length without allocation.

Primary references: [WebAuthn parser advisory](https://github.com/web-auth/webauthn-framework/security/advisories/GHSA-rxc4-cg58-jrpw),
[Symfony Serializer attribute advisory](https://symfony.com/cve-2026-133752) and
[Symfony Serializer nesting advisory](https://symfony.com/cve-2026-133761).
The updated dependency audit and actual JSON/SQLite virtual-authenticator browser
ceremonies passed. Version-guard checks passed on PHP 8.2/8.3/8.4. The final consolidated
plan now includes the new passkey-minimum gate (40 checks); its immutable source-bound
supplement records the result after this corrective commit. The original failed run
is retained privately at storage/v402-final-evidence/ for traceability.

## Expanded admin theme acceptance

The admin now provides ten presets: teal, blue, dark, emerald, violet, rose, amber,
slate, ocean and midnight. AdminThemes is the shared source for installation validation,
settings choices and runtime palettes. Existing saved colors remain untouched on upgrade.
CLI custom color options override preset defaults; settings explicitly offers Apply preset
and preserves custom values with Save settings. No schema migration or frontend build is needed.

The focused storage checks passed on PHP 8.2/8.3/8.4. Bootstrap and Tailwind browser
acceptance each exercised all ten presets, persisted primary/secondary colors and navigation,
real rendered background colors, body/link/button text contrast >=4.5, custom-color
preservation and same-preset reset, invalid theme rejection and the existing full admin
HTTP/authorization/upload suite. Each captured thirteen real screenshots.
New preset screenshots are included in admin.md.

These changes supersede the earlier three-theme browser checkpoint described above.
The current source-bound acceptance supplement is storage/v402-final-evidence-themes/report.json;
the preceding security-correction bundle is retained for historical traceability.

## Local stage and error-boundary acceptance

A private loopback staging app under storage/local-stage now includes Bootstrap admin,
all ten themes, users/roles/settings/audit and real Inventory CRUD. Its random bootstrap
credential, SQLite data, logs, preview routes and start/stop helpers remain ignored.
It is a staging-mode HTTP preview, not a production HTTPS acceptance claim.

ErrorPage now supplies responsive production HTML and local opt-in debug diagnostics,
with production/staging forced-off behavior, escaped/sanitized messages and relative
stack locations, no argument/request/environment dumps, nonce CSP and no-store headers.
Root and split front controllers protect bootstrap failures and discard partial output
before server-error responses. Existing API/CVP envelopes remain unchanged.

Native tests plus 88 actual HTTP cases passed on PHP 8.2/8.3/8.4, covering both front
controllers and real bootstrap parse errors. The PHP 8.4 closure-path leak found by the
first run was fixed, and all affected suites passed again. The local stage browser
verified login, real CRUD, ten themes, production/debug/404 views, redaction, responsive
screenshots and no CSP errors. See error-pages.md for the guide and actual captures.

The final source-bound plan includes v402-errors (41 gates). Its current supplement is
storage/v402-final-evidence-errors-final/report.json; earlier source-bound bundles are retained.

The HTTP suite also forces PHP output_buffering=4096 and verifies that an SSE first
chunk arrives before a client acknowledgment releases the producer. Streaming responses
bypass the new error capture buffer; ordinary failed-response partial output stays protected.

## Sign-in design iteration

Administrator sign-in now uses a dedicated responsive card rather than the dashboard
shell. Email/password inputs are full width, optional MFA is expandable, branding follows
the chosen palette, short desktop screens remain usable, and failed login returns inline
feedback without repopulating the password. New installs own resources/views/admin/login.php;
existing installs without it use a bundled fallback without altering their credentials.

Focused Bootstrap/Tailwind browser suites passed with desktop/mobile layout checks,
MFA expand/collapse, failed/successful login, all ten themes and the full admin lifecycle.
The real local staging app was updated while preserving its password/data and passed the
same login/CRUD/error-page smoke checks. PHP 8.2/8.3/8.4 regression and lint checks passed.
This is an interactive UI review iteration: the preceding 41-gate frozen-source evidence
belongs to d5b38a5; refresh the full source-bound release bundle after UI review, before
publication. No GitHub push, tag or release is authorized.


## Authenticated workspace UI review checkpoint (2026-11-29)

Replaced the original saturated dashboard shell with neutral surfaces and theme accents,
active SVG navigation, a compact account header, restrained typography, responsive tables,
status/role badges, aligned user/profile forms, permission grids and grouped settings.
Dashboard totals and activity remain store-backed; shortcuts and audit visibility respect
the existing Gate permissions. No invented charts, metrics, accounts or runtime dependency
was added. HTTP routes, form names, CSRF, authorization and identity/session storage remain
unchanged. New installations receive the bundled editable page template. Existing custom
views are not overwritten automatically; the isolated stage's known generated view was
backed up and deliberately updated, preserving its account and data.

Executed checks for this UI checkpoint:

- Bootstrap and Tailwind fresh-install/admin lifecycle suites passed (87 and 89 Python
  checks respectively), including legacy identity preservation, access denials, settings
  persistence and logo validation.
- Each browser suite captured 28 screenshots. All seven admin pages passed desktop/mobile
  layout, active navigation and document-overflow checks. All ten palettes persisted
  through reload, passed contrast checks, supported sidebar/topnav and retained custom colors.
- Native PHP suites, HTTP error-page checks, optional WebAuthn version checks and PHP lint
  passed on PHP 8.2, 8.3 and 8.4. Architecture boundary checks and Git whitespace checks passed.
- Offline Composer and Git archives installed successfully with create-project ^4.0.
  Installed-project bootstrap, CLI, admin installation/status, generated tests and actual
  authenticated create/read/update/delete/logout checks passed.
- The private local stage passed real login, CRUD, theme availability, production/debug/404
  error views, secret redaction and browser CSP checks.

Private evidence: storage/theme-validation/report.json and browser logs,
storage/login-validation/errors-php.json, storage/local-stage/browser-result.log,
and storage/composer-project-84b23a3a253b46a0960504edd05ee069/report.json plus
authenticated-demo-report.json. No private credentials are included in this report.

This is focused verification of the UI review checkpoint. The prior frozen-source 41-gate
bundle belongs to d5b38a5 and is historical after these UI changes. Refresh the final complete
release bundle after design review, before publication; GitHub CI and the previously listed
external checks remain pending. No push, tag or publication occurred.


## Final source-freeze procedure (2026-11-29)

The temporary preview was removed from the ignored local stage using backed-up release
files, retaining the saved theme, credentials and application data. It was never part of
tracked sources. Release notes now describe the actual MVC/CRUD/admin additions, UI and
error handling, installation/upgrade ownership and unverified target checks.

For this freeze, rerun all 41 configured local gates with browser, auth UI, AI UI, mobile,
passkeys and bounded worker endurance enabled. The new evidence directory is
storage/v402-release-final-20261129; source hashes must remain unchanged. Keep this
private bundle and exact-commit GitHub CI evidence outside the distribution. A failed
mandatory local or CI gate blocks tagging. Push the candidate branch only after local
acceptance; review actual GitHub Actions results before requesting a final release action.
Earlier checkpoint evidence remains historical rather than evidence for this source.


## Linux CI compatibility correction

The first pushed c850c71 candidate had 41 passing local gate results after one isolated
Bootstrap browser timeout rerun, with the original failure retained. GitHub's Linux
minimal-PHP jobs then exposed an actual request bootstrap defect: ctype_digit is shared
on that installation and unavailable with php -n / an empty INI. This broke both the
archive HTTP acceptance and database-free auth browser setup. No tag or merge occurred.

Reproduced the undefined-function error locally by disabling ctype_digit, replaced that
dependency with equivalent anchored ASCII digit validation, and added request-globals.php
plus extension-disabled root/split HTTP checks. PHP 8.2/8.3/8.4 pass the focused minimal
request regression. Rejecting malformed/oversized lengths remains required. This adds
no dependency and does not change the public request API.

The corrected candidate requires a new complete frozen-source run in
storage/v402-release-final-minimal-20261129 and new exact-commit GitHub CI. Previous
source-bound reports and CI failures remain historical; they are not reused as passing
evidence for the corrected code.
