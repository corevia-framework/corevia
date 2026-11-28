# Corevia v4.0.2 implementation status

Locked specification SHA256: 90bf0eeb827c7412b8bbdb60e1600b7c76dd9161ad0d40c7fe78d05e1e2433fc.
Baseline: main / 86a0ef916ca817771ecc8f34df66e43c042d64a7 (confirmed against fetched origin/main).
Branch: feature/v4.0.2-completion; clean isolated worktree at storage/v402-workspace protects existing untracked application files.
The user-authorized locked specification supersedes the local CODEX.md historical V2 branch suggestion. No push, tag, release or remote credential change is authorized.
Packagist checked: corevia-framework/corevia is registered as project; previous v4.0.1 preparation wording is outdated.

Current checkpoint: P0, P1 and P2 are implemented with local cross-version, installation, upgrade and browser acceptance. See [REPORT.md](REPORT.md) for the final feature matrix, exact commands, test counts and deferred environments. The audit below preserves the original before-implementation findings. No publication is authorized.

## Initial audit (before implementation)

| Item | Existing implementation evidence | Real gap | Planned modification | Test / status |
| --- | --- | --- | --- | --- |
| P0-1 | Corevia; ModuleRegistry; CompositionPlan; Console::generate | Explicit modules and deterministic plans exist; generated module is not registered. | Manifest-backed app modules; preserve explicit registration/disabled state. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P0-2 | Console::generate; ModuleContext | Unqualified action/flow generators exist; module-aware ownership/registration absent. | Extend generators with safe JSON-owned registrations, without rewriting user PHP. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P0-3 | MigrationRunner; SqlConnection | Checksums/locks/driver-specific DDL exist; migration generator/module directories absent. | Reuse runner; add scoped paths and ordered reversible SQL generation. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P0-4 | Console | Help exists; list/per-command help/extension dispatcher absent. | Validated command catalog, option parsing and suggestions. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P0-5 | tests/v4/compatibility.py; persistence.py; phase-b.py; tests/v2/upgrade.php | V3 and edited-app fixtures exist; V4.0.1 generated-app acceptance missing. | Extend existing historical and staged-upgrade fixtures. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-0 | Router; View; RecordRepository; RequestValidator; Gate; Factory | Existing runtime primitives do not provide the required individual generators. | Shared safe generator plan and actual runtime adapters. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-1 | Router::resource; RecordRepository; MigrationRunner; ApiResponse | No one-command functional CRUD. | Compose individual generators with real SQL/forms/API and full HTTP tests. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-2 | Validator; RequestValidator; ApiResponse; ApiBoundary | Nested rules/envelopes exist; nullable/date/enum and generated pagination missing. | Extend rules and opt-in resource responses, preserve legacy wire contracts. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-3 | ModuleRegistry::bootOne; Flow; FlowEngine | Action ownership validation exists; mutable definition revalidation/CLI diagnostics incomplete. | Pre-side-effect diagnostics and runtime revalidation. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-4 | SqlConnection::transaction; SqlOutbox; TenantRecords | Savepoints exist; explicit methods and exception preservation need strengthening. | Reuse SQL connection with transaction/tenant tests. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-5 | Router::add/resource/group/url/routes; Route | DSL exists; generator/structural collisions/owner-handler listing absent. | Structured route fragments and optional metadata. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-6 | AuthService; SqlAuthStore; Gate; AuditTrail; StarterInstaller | Auth exists; fully working admin installer/panel absent. | App-owned admin module using existing auth/session/identity, persisted RBAC/settings/audit. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-7 | View::render | Rendering/escaping exist; layout sections/inheritance and generators absent. | Compatible render context, layouts/partials and scoped generators. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P1-8 | StarterInstaller; starters/auth/assets; tests/v3/auth-browser.mjs | Three auth stacks already built; new scaffolds/admin not integrated. | PHP-first support and explicit tested frontend matrix. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P2-1 | Flow::when/pause; FlowEngine::advance/resume | Skip/checkpoint behavior exists; durable if/else decisions missing. | Opt-in branching with unchanged legacy definition hashes. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |
| P2-2 | SqlCoordinator; WorkQueue; JobWorker; tests/v4/workers.php | Claims/leases/fencing/retries/inspection exist; cancellation and CLI surface incomplete. | Extend existing queue and worker with optional supervision contract. | tests/v402 focused feature/HTTP/security fixtures; PARTIAL |

## Individual generator baseline

| Command | Evidence | Actual missing behavior | Status |
| --- | --- | --- | --- |
| make:controller | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:model | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:migration | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:view | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:layout | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:request | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:middleware | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:route | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:service | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:job | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:command | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:test | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:seeder | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:factory | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:policy | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:resource | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:component | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |
| make:crud | Console has only module/action/flow/event generators; corresponding primitives audited above | Native scoped generation, registration and executable feature coverage | MISSING |

## Requirement-by-requirement coverage ledger

Every locked requirement below was audited before implementation. Subrequirements inherit the evidence row above. No capability is complete merely because a primitive exists.

| Requirement | Locked requirement | Baseline status | Acceptance evidence |
| --- | --- | --- | --- |
| P0-1.1 | - Inventory current explicit module registration and bootstrap configuration. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-1.2 | - When `make:module` generates a module, add it to the appropriate manifest/bootstrap exactly once and make it discoverable on subsequent application boot; support app-owned module locations and framework conventions. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-1.3 | - Introduce deterministic, safe discovery only where necessary; do not automatically execute arbitrary/untrusted PHP from arbitrary directories or allow duplicate registration. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-1.4 | - Preserve manually registered existing V3/V4 modules and support explicit opt-out/disable rules. Make auto-discovery/module priorities and dependency order predictable. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-1.5 | - Detect missing module dependencies, cycles, duplicate IDs/aliases, disabled dependencies, invalid classes or ownership violations with actionable diagnostics; unrelated healthy modules should continue as currently documented. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-1.6 | - Ensure idempotent generation and repeated bootstrap do not create duplicate records. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-1.7 | - Tests: generated module boots and appears in `modules`; explicit legacy module still boots; duplicate/cycle/disabled/invalid module handling; no execution of unrelated untrusted files; preserve flow ownership and isolation. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-2.1 | - Extend existing `make:action` and `make:flow` rather than duplicating commands. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-2.2 | - Support `--module=ModuleName`; choose consistent naming and location from existing conventions; discover or resolve the module manifest safely. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-2.3 | - Generate usable namespaced classes and update the owning module registry/manifest exactly once, preserving user edits, imports, dependencies and stable ordering. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-2.4 | - Create flow templates that resolve actual registered actions, and ensure `flow:list`, `flow:run` and status/diagnostics work immediately. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-2.5 | - Define clear behavior for missing modules, name collisions, invalid identifiers, duplicate action/flow public names and conflicts with existing app-level generation. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-2.6 | - Keep legacy unqualified generation working; do not destructively overwrite any file. Show created paths and next steps. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-2.7 | - Tests: new module + action + flow executes; existing explicit registration unaffected; collisions and invalid module errors; repeated generation safe. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-3.1 | - Inspect existing V4 migration runner, tracking/checksum/state, locking and rollback behavior. Reuse it. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-3.2 | - Add `make:migration <Name> [--module=ModuleName]` (or preserve/add an alias if repository has an established `migrate:make` naming convention). Generate timestamped or otherwise deterministic ordered migration classes/files in app-owned `database/migrations/` and `app/Modules/<Module>/database/migrations/` (adapt paths to real project conventions). | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-3.3 | - Generated migrations expose forward and reverse operations or explicit documented irreversible migration semantics, use the existing connection/schema APIs, and are discoverable by existing migration commands. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-3.4 | - Support migration status, execution and rollback with checksum/state checks; run schema operations safely and only inside transactions on drivers/DDL where transactional DDL is truly supported. Avoid claiming automatic schema/data rollback where the driver cannot guarantee it. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-3.5 | - Enforce uniqueness, deterministic ordering, path safety, safe module scoping and no silent overwrites. Document manual/data-migration backup obligations. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-3.6 | - Tests: fresh SQLite create/add/drop migration and rollback; repeated migration is a no-op; tampered checksum, duplicate ID, partial failure, module isolation and a baseline upgrade fixture. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-4.1 | - Ensure built-in and registered extension commands are discoverable; avoid loading arbitrary code without validation. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-4.2 | - Implement/complete `php corevia list`, `php corevia help`, `php corevia help <command>` or the established equivalent, while retaining all old aliases/commands. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-4.3 | - Clearly document option syntax and generate useful invalid-command suggestions; validate required arguments and flags, avoid stack traces for expected user mistakes and return nonzero exit codes on failures. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-4.4 | - Integrate commands into `doctor`, `modules`, `route:list`, workflow diagnostics and generator help consistently. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-4.5 | - Verify help and errors on Windows PowerShell and Linux CLI; no assumptions about shell expansion/path separators. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-4.6 | - Tests: command discovery, help, invalid name/options, exit codes, stdout/stderr and backward-compatible aliases. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-5.1 | - Extend existing release fixture suite rather than inventing another incompatible runner. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-5.2 | - Include baseline V3 and v4.0.0/v4.0.1 fixture compatibility where existing fixtures/assets are available: module registration, flow state, retry/idempotency, DB migration state, routes, generated code, authentication and installed app customizations. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-5.3 | - Test clean install, upgrading an edited application, backup/restore and bounded rollback procedures. Never overwrite application-owned files silently. | PARTIAL / MISSING as audited above | Pending focused tests |
| P0-5.4 | - Ensure tests are hermetic, use temporary isolated storage, clean up artifacts and run in CI. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.1 | /  `make:controller ProductController [--module=Inventory] [--resource] [--api] [--model=Product]`  /  Usable namespaced controller extending/implementing current HTTP handler conventions; real index/show/create/store/edit/update/destroy methods for web resource, appropriate API counterparts, typed parameter/request binding, dependency injection/service resolution where supported; not empty methods that pretend to work  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.2 | /  `make:model Product [--module=Inventory] [--table=products] [--migration] [--fields=...]`  /  Real app-owned data model integrated with current PDO/repository/data-mapper persistence abstraction (no assumption of Eloquent ORM), safe table/column mappings, typed data, validated writable fields, timestamps if configured, basic find/list/create/update/delete integration and clear relationship strategy only where supported  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.3 | /  `make:migration CreateProductsTable [--module=Inventory] [--create=products]`  /  Discoverable ordered database migration, correct up/down or documented reversal semantics, SQLite compatible; reuse P0-3 migration system  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.4 | /  `make:view products/index [--module=Inventory] [--layout=Dashboard] [--stack=bootstrap]`  /  Renderable template with safe escaping, coherent layout usage, proper module lookup and optional component/partial placeholders  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.5 | /  `make:layout Dashboard [--module=Inventory] [--stack=bootstrap] [--preset=sidebar]`  /  Working shared page shell, title/content sections, yield/inheritance, asset inclusion, responsive navigation scaffolding, no extra rendering engine  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.6 | /  `make:request StoreProductRequest [--module=Inventory]`  /  Reusable request validation class/schema hooked into existing validation, messages and 422/redirect error handling; generated example rules actually execute  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.7 | /  `make:middleware CheckPermission [--module=Inventory]`  /  Valid middleware skeleton registered/discoverable where intended; executes before controller, has an example of correct deny/next behavior  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.8 | /  `make:route products [--resource=Product] [--module=Inventory]`  /  Named resource routes, module registration, verb/method and controller binding; reuse P1-5  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.9 | /  `make:service ProductService [--module=Inventory]`  /  Namespaced injectable application/service class, DI registration if required, integration path from controller to service/repository, without redundant business logic layers  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.10 | /  `make:job SyncProducts [--module=Inventory]`  /  If the existing queue API is available, generate an executable registered job with retry/idempotency hooks; must not bypass P2 ownership guarantees  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.11 | /  `make:command ImportProducts [--module=Inventory]`  /  Discoverable CLI command using the existing command dispatcher and actual argument/options parsing  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.12 | /  `make:test ProductControllerTest [--module=Inventory]`  /  Runnable first-party test file matching the test runner, with a working fixture/assertion example  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.13 | /  `make:seeder ProductSeeder [--module=Inventory]`  /  Discoverable opt-in seeder with no automatic destructive or privileged production data  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.14 | /  `make:factory ProductFactory [--module=Inventory]`  /  If testing/factory infrastructure exists, a factory matching model/schema and integrated into test tooling; otherwise implement a minimal first-party deterministic factory or clearly document a safe equivalent  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.15 | /  `make:policy ProductPolicy [--module=Inventory]`  /  If existing authorization policy abstraction exists, generate executable policy/permission checks and route integration; otherwise implement an equivalent consistent guard without introducing a competing authorization system  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.16 | /  `make:resource ProductResource [--module=Inventory]`  /  If current API response/serializer layer supports resources, generate a usable JSON transformation class; otherwise provide compatible validated transformer instead of an inert stub  / | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.17 | - `--module=Name` and app-level defaults; PSR-4 namespaces, correct imports and discoverability; integrate existing module auto-registration rather than inventing a second module registry. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.18 | - Create files only under validated application/module-owned paths, respecting the actual repository layout. Refuse path traversal, invalid class names, generated-name collisions and overwrite of edited files. `--force`, if implemented, requires explicit confirmation and backup; default must never overwrite. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.19 | - Expose `--help`, relevant `--dry-run`/preview and created file paths. Generation must be repeatable without duplicate registrations/routes/imports, and cleanly error on duplicate resources. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.20 | - Derive generator templates from genuine Corevia routing/rendering/DI/persistence interfacesâ€”not Laravel code that fails at runtime. Do not ship empty placeholder controllers/models as "complete". | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.21 | - Support schema field declarations for fast scaffolding (e.g. quoted `--fields="name:string,price:decimal(10,2),active:boolean"`), with field identifier/type validation and SQLite-safe mappings; handle complicated parsing without splitting inside parentheses. Provide an interactive mode if appropriate, but never require interaction in CI. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.22 | - Generated controller must invoke generated model/repository/service and validation; web form views must display validation errors, persist safe old input where supported, include CSRF, escape output and correctly distinguish create/edit forms. Explicitly reject unsupported combinations of flags. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.23 | - `--api` generates JSON endpoints/transformers and skips HTML views unless `--web` also requested; `--web` generates full HTML index/create/edit/show pages and POST/PUT/PATCH/DELETE handling with safe method override if required. Both options together create both functional surfaces on non-colliding route prefixes. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-0.24 | - Tests: smoke and feature tests for each individual generator (including service/job/command/test), generated PHP syntax/autoload, namespace, class resolution, generated runtime behavior, CLI help, collision safety, module isolation, escaping/CSRF/authorization, and generated app running after clean install. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-1.1 | - Implement a **single-command full resource generator**: `make:crud Product --module=Inventory --web --api --fields="name:string,price:decimal(10,2),active:boolean"` (or a compatible alias). It MUST delegate to/reuse the individual generators in P1-0; no separate inconsistent code path. Allow `--web`, `--api`, `--migration`, `--model`, `--controller`, `--requests`, `--views`, `--routes`, `--tests` as sensible opt-in/out controls, with safe documented defaults. Do not force an ORM or introduce major dependencies. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-1.2 | - From one command generate a FULL runnable resource: model/data layer, migration/schema, resource controller, validation requests/rules, named routes, index/show/create/edit web templates + layout integration when `--web`, API transformer when `--api`, and seeded test examples. Automatically and safely register the generated module-owned artifacts exactly once. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-1.3 | - Generated SQLite CRUD must execute real create/list/show/update/delete database operations immediately after migrations. Use PDO prepared statements and bound parameters; allowlist dynamic table/column names. No TODO-only methods, hardcoded demonstration records, fake metrics, or UI-only tables. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-1.4 | - CRUD must support create, list, show, update, delete; expected 201/200/204/404/422/409 statuses for API; correct validation and database constraint handling; filtering/sorting only on safe allowlisted fields; maximum pagination limit, stable resource URL generation and HTML redirect/flash/validation semantics for web. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-1.5 | - Include a Product or Task test with full HTTP lifecycle and safe deletion, using no services beyond PHP plus SQLite extension. Test both --web and --api on a freshly generated application. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-1.6 | - No automatic generation on production without an explicit command. Avoid changing app code that is already edited. Provide a file-by-file output manifest and safe failure handling for partial generation. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-2.1 | - Build on V4 nested validation/OpenAPI/envelope primitives (do not make a rival validator). | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-2.2 | - Ensure required/nullable/string/integer/boolean/email/array/length/range/date/enum, nested field errors, standardized 422 payload and safe message redaction. Apply 400 for malformed JSON with stable error format. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-2.3 | - Consistent success/error envelopes and useful metadata (page, per_page, total where count is available, next/previous links if supported). Default/max pagination values should be configurable and bounded. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-2.4 | - Include correct HTTP headers, content types, method semantics, 404/405, authorization failures, and pagination edge cases. Preserve API contract compatibility; use opt-in versioning if an existing envelope cannot safely change. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-3.1 | - Before execution, validate flow definitions: unique names, unresolved actions, ownership/dependencies, invalid step config, impossible branch targets, cycles where prohibited, illegal retries, and missing runtime capabilities. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-3.2 | - Extend `flow:list`, `flow:show` and/or `flow:validate` / `flow:doctor` according to CLI conventions. Print source/step/reason and remediation without leaking secrets. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-3.3 | - Reject invalid definitions before side effects, avoid boot-breaking unrelated flows if established isolation rules permit. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-3.4 | - Add tests for valid and malformed definitions, error codes and compatibility with persisted workflows. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-4.1 | - Provide a clear DB transaction API, supporting `begin`, `commit`, `rollback` and preferably `transaction(callable)` around existing PDO connections; support nesting only with verified savepoints or explicitly reject it. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-4.2 | - Correctly rollback after exceptions and preserve original exception; prevent connection/tenant context leakage; document handling of transactions across modules and outbox use. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-4.3 | - Do not pretend a DB transaction can make external HTTP/email/Python side effects atomic. Integrate with existing outbox where relevant. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-4.4 | - Tests: success, exception rollback, nesting behavior, deadlocks/driver exceptions where feasible, migration interactions and tenant authority boundaries. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-5.1 | - Implement a native, module-aware `make:route` generator, grounded in Corevia's existing route registration DSL and middleware/group semantics. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-5.2 | - Support GET/POST/PUT/PATCH/DELETE; path, name, controller/action binding; optional middleware, route groups/prefixes/name prefixes, module ownership; REST resource generation (suggested `--resource=Product`), and `--module=Name`. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-5.3 | - Allow generation of controller/action skeleton only when explicitly requested and absent; validate route parameter bindings and supported handlers. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-5.4 | - Detect exact and meaningful dynamic-parameter collisions within method/domain/prefix/group context (e.g. `/users/{id}` vs `/users/{slug}`), duplicate names and invalid methods, without false conflicts across distinct HTTP methods. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-5.5 | - Preserve existing `route:list` if already present; improve output with method, URI, route name, owner/module, handler and middleware; optionally filter by name/method/module. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-5.6 | - Never overwrite edited route files; use safe insertion/structured registration or generated route fragments with deterministic inclusion. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-5.7 | - Tests: every method, group, middleware, named routes, resource routes, controller binding, collisions, legacy route files and CLI output. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.1 | 1. **Preflight**: detect PHP version/extensions, writable paths, selected stack, existing auth/admin install state, database connectivity, application key/session/CSRF dependencies, migrations pending and available assets; show clear actionable failures. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.2 | 2. **Application and database**: generate/enable admin module, controllers, models/repositories, migrations, routes, views/layouts, middleware, policies/permission checks, templates, assets and settings; automatically run ONLY required safe migrations in explicit installation context. Do not run schema changes during `composer install`. If database is unconfigured for a new local app, offer/configure the documented SQLite default safely; never overwrite an existing DB URL/credentials. Backup guidance for existing production DBs. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.3 | 3. **First administrator**: require secure, interactive TTY password setup (email/name and strong password) or secure non-interactive secret input; hash with `password_hash` and verify with `password_verify` or reuse existing secure auth implementation. Do not hardcode credentials, print secrets, check credentials into Git, accept a secret in command history, or leave public first-admin registration enabled. If interactive setup is required, it happens within `admin:install`, not a separate compulsory step. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.4 | 4. **Immediately ready**: after successful install the CLI prints the verified login URL (default `/admin/login` if route is free), app URL and relevant next steps. A user should be able to start the app, log in, and manage real DB-backed records immediately, without editing routes, wiring forms, manually running migrations, or inventing credentials. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.5 | 5. **Idempotency and safety**: rerun `admin:install` without duplicating tables, seeds, routes, assets or admin users. Detect existing app customization and refuse destructive overwrite. If an installation stage fails, report the exact stage and safely resume/repair or rollback only changes it owns; no deleting user data. Provide `admin:status` or equivalent diagnostics. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.6 | 6. **Stack/layout support**: default to zero-Node PHP + Bootstrap/prebuilt assets; support supported Tailwind or React modes only after actually building/testing those assets and auth/API integration. If React build tools are required, run the explicit supported build during installation or clearly fail with actionable prerequisites; never declare installation complete with broken assets. Layout variants: responsive `sidebar`, `topnav`, and optional `compact` if fully implemented. `--theme=teal / blue / dark` plus user-supplied validated CSS color values (e.g., `--primary-color`, `--secondary-color`); color changes must work in the running UI and be persistable from settings. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.7 | - **Login / logout / profile**: protected session login/logout, edit profile, change password, session regeneration, CSRF; account creation only through authorized admin or protected CLI. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.8 | - **Dashboard homepage**: responsive layout, navbar/sidebar, breadcrumbs, user menu and real DB-derived summary widgets (user count, role count, recent activity where audit records exist). No fake/random analytics or placeholder counters. A useful empty state for a brand-new app. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.9 | - **User management**: paginated list/search, create, view, edit, disable/reactivate, password reset via authorized safe mechanism, soft deletion or hard deletion with documented safety, user role assignments; never allow unsafe mass assignment. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.10 | - **Role management**: create, edit, list, remove roles safely, assign permissions, prevent deleting required final super-admin role/access. Default role definitions can include Super Admin, Admin, Editor and Viewer as appropriate, with *explicit* permissions and least privilege. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.11 | - **Permissions and policies**: list/manage known permissions, role-permission assignment, enforce authorization SERVER SIDE at every controller, action, policy, API and data access boundary. Policy checks must run even if user manually calls URL/API rather than clicking UI. Reject unauthorized operations with correct 403 behavior. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.12 | - **Application settings**: real persistent site/application name, branding/logo (safe upload/type/size/path handling), timezone, site contact details, basic SEO metadata where relevant, admin layout, preset/custom theme colors, and non-secret mail sender settings. Keep SMTP credentials/secret settings in secure secret storage or environment (never render them back in plaintext); validate and audit changes. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.13 | - **Activity/audit**: record at least security-relevant admin changes (users/roles/permissions/settings) with actor, action and timestamp, without recording passwords, tokens or secrets; admin audit view with access control and pagination when implemented. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.14 | - **UI quality**: working forms, tables, validation feedback, notices, correct POST redirect GET handling, 404/403/422 states, responsive navigation, semantic markup/keyboard access, XSS escaping and CSRF protection. Prevent open redirects, IDOR and unauthorized data access. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-6.15 | - **Security**: secure password hashing, login rate limiting, session cookie security, CSRF, non-enumerating login errors, last-superadmin/self-lockout protection, least privilege, server-side authorization. Ensure all admin controllers, API endpoints and settings actions are tested for unauthenticated/unauthorized access. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-7.1 | - Add module-aware `make:view <Name> [--module=] [--layout=] [--stack=]` and `make:layout <Name> [--module=] [--stack=]` using existing views/template facilities. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-7.2 | - Generate usable layouts, named sections, overridable content/yields, partials/includes and predictable inheritance. View rendering must escape untrusted data by default, with clearly controlled trusted HTML handling. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-7.3 | - Prevent traversal/absolute paths, view name collisions and arbitrary file writes. Refuse overwrites; show path/usage after generation. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-7.4 | - Ensure works on the supported PHP-rendered stacks and does not make Node mandatory for basic site. For React, generate a compatible frontend entry/component instead of pretending PHP inheritance applies to JSX. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-7.5 | - Tests: nested layout inheritance, sections, missing layout errors, escaping/XSS regression, module resolution, path safety, generated render output. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-8.1 | - Verify `app:new --features=web / api / auth` and current `starter:auth --stack=bootstrap / tailwind / react` behavior, preserving existing flags and actual supported names. Ensure new route/view/layout/admin generators integrate with selected stack. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-8.2 | - Test responsive templates/assets, theme settings, CSS inclusion, form CSRF, accessibility basics, and no-Node bootstrap for PHP-only stacks. Do not introduce mandatory npm installs, remote CDNs or external frontend pipelines. | PARTIAL / MISSING as audited above | Pending focused tests |
| P1-8.3 | - Update documentation with a complete stack matrix and commands for PHP views and React-specific generation. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-1.1 | - Extend existing flow definition/runtime with validated if/else or condition-based branching and explicit merge/end semantics, maintaining old `when`/skip behavior. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-1.2 | - Ensure deterministic checkpointing of branch decisions so resumed/retried flows do not accidentally choose a different branch after state changes; document replay/versioning semantics. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-1.3 | - Preserve retry, critical/noncritical failure, idempotency, action ownership and state snapshots. Reject invalid targets/unreachable unsafe branches. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-1.4 | - Tests: true/false, nesting where supported, no branch executed twice on retry, persisted resume, invalid branch definitions. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-2.1 | - Build on existing SQL queues/jobs and at-least-once semantics, not a new queue framework. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-2.2 | - Define job owner/worker identity, lease claim and expiry, heartbeat/lease renewal, fencing tokens or equivalent to stop stale workers committing, safe retries/backoff, max-attempts and failed-job inspection. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-2.3 | - Provide useful CLI commands consistent with existing naming: e.g. `queue:failed`, `queue:show`, `queue:retry`, `queue:cancel`, `queue:work`, plus status/metrics only when appropriate and not redundant. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-2.4 | - Cancellation must be cooperative with clear terminal states and race semantics; do not claim forced cancellation of blocking native code or durable cross-replica cancellation unless actually implemented. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-2.5 | - Crash recovery: simulate worker process failure, lease expiry and reclaim without losing jobs; ensure duplicate delivery cannot bypass app-level idempotency and ownership protections; retain bounded dead-letter/failed records. | PARTIAL / MISSING as audited above | Pending focused tests |
| P2-2.6 | - Tests: two competing workers, stale lease/heartbeat, kill/crash and restart, cancellation before/during execution, retry limits and failed-job observability. Document operator supervision requirements. | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.1 | 1. `composer validate --strict`, `composer lint`, `composer test`, `php corevia doctor`, `php corevia route:list`, and existing `php corevia release:check` must run where supported. Inspect scripts before calling them; retain original tests and add focused tests. | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.2 | 2. Run PHP 8.2/8.3/8.4 CI compatibility if configured. Run JS/Python SDK protocol tests when affected; explicitly record unavailable runtimes instead of inventing passes. Keep CVP/1 + CVP/2 unchanged. | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.3 | 3. Run functional smoke tests on isolated temp apps: | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.4 | 4. Security gates: no credential leakage, no arbitrary file write, no mass-assignment privilege escalation, no unguarded admin endpoints, no SQL injection or raw untrusted HTML, no cross-tenant data access, no unsafe automatic execution of application code, no destructive file overwrites. | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.5 | 5. Packaging: current public Packagist project `corevia-framework/corevia` is already registered as `type: project`; verify clean app install via local release candidate, Composer autoload/bin/config/archive, public-only webroot and private app/config/storage. After maintainer publishes tag `v4.0.2`, separately verify `composer create-project corevia-framework/corevia myapp "^4.0"` resolves the new tag; do NOT claim to have tested a not-yet-published tag. | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.6 | 6. Documentation: user-facing v4.0.2 upgrade guide, CLI reference including EVERY MVC generator and options, model/controller/request/migration/view/layout tutorials, full one-command CRUD tutorial, route/CRUD tutorial, module/action/flow guide, detailed `admin:install` and admin/security guide with first-admin bootstrap and theme/layout screenshots or documented HTML, template/frontend guide, jobs/workflow guide, changelog and migration-breaking-change notes; update README install examples and version strings accurately. Remove obsolete "not on Packagist" wording where outdated. | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.7 | 7. Build a simple complete demo app using only first-party facilities; ensure installation + first useful authenticated CRUD operation is quick and repeatable; document measured steps rather than promising a hard 1-2-minute SLA. | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.8 | 8. Review all diffs for formatting, package boundaries, generated scaffolds and backward compatibility; keep documentation and tests in sync. | PARTIAL / MISSING as audited above | Pending focused tests |
| release,-quality-and-security-gates.9 | 9. Do not implement large CMS, CRM, ERP ecosystems, sweeping ORM rewrite, unrelated AI additions or multi-language SDK feature expansions in v4.0.2. Do not bump protocol versions. | PARTIAL / MISSING as audited above | Pending focused tests |
| required-handoff.1 | - baseline branch/commit and changed files; | PARTIAL / MISSING as audited above | Pending focused tests |
| required-handoff.2 | - feature-by-feature matrix with DONE / PARTIAL / DEFERRED, implementation file references and tests; show separate rows for each generator (model, controller, migration, view, layout, request, middleware, seeder, factory, policy, resource) plus single-command CRUD and single-command working admin installer; | PARTIAL / MISSING as audited above | Pending focused tests |
| required-handoff.3 | - exact tested commands to try EVERY MVC generator, one-command full CRUD, and `admin:install` with actual resulting paths, URLs and screenshots or request/response evidence; | PARTIAL / MISSING as audited above | Pending focused tests |
| required-handoff.4 | - actual executed tests with pass/fail/skipped counts; | PARTIAL / MISSING as audited above | Pending focused tests |
| required-handoff.5 | - upgrade risks and unresolved issues; | PARTIAL / MISSING as audited above | Pending focused tests |
| required-handoff.6 | - release readiness checklist; | PARTIAL / MISSING as audited above | Pending focused tests |
| required-handoff.7 | - commit hashes, but no remote push or Git tag without maintainer approval. | PARTIAL / MISSING as audited above | Pending focused tests |

## Execution record

Audit was committed before feature changes (0e28e0f).

### P0 implementation and acceptance

| Item | Status | Implementation | Executed evidence |
| --- | --- | --- | --- |
| P0-1 | DONE | ApplicationFiles, GeneratedModules, GeneratedModule, ModuleRegistry, CompositionPlan | tests/v402/p0.py: generated and explicit modules, profiles, priority, disabled/missing/cyclic/invalid modules, unrelated PHP isolation |
| P0-2 | DONE | ScaffoldGenerator + unchanged legacy paths; module.json action/flow registrations | Executable generated action/flow, persisted idempotency, duplicate/collision/preview safety |
| P0-3 | DONE | SchemaDefinition, MigrationPaths, existing MigrationRunner | SQLite create/add/drop/rollback, checksums, duplicate IDs, scope isolation; existing tests/v4/data.php transactional partial-failure contract passed |
| P0-4 | DONE | CommandCatalog, CommandInput, ApplicationCommand, Console | 61 CLI check groups including per-command help, explicit extension invocation without autoload during list, flags/arguments/errors |
| P0-5 | DONE for available local fixtures | Existing package/upgrade runners extended with V4 source baseline fingerprints | tests/v4/compatibility.py, persistence.py, phase-b.py and tests/v402/upgrades.py passed; actual V4.0.0/V4.0.1 edited-app/state/migration/rollback and fork-refusal cases |

P0 local runtime: PHP 8.3.35, Python 3.13.14. Existing kernel suite: 14/14 passed.
Linux/PowerShell interactive terminal coverage and final 8.2/8.4 matrix are not yet claimed; CI execution will remain pending while pushes are prohibited.
P1/P2 remain unimplemented at this phase boundary. No remote push, tag or publication occurred.

## P1 implementation checkpoint

This is a phase checkpoint, not a release-ready declaration. The original audit above
is retained as historical evidence of the missing baseline behavior.

| Feature | Implementation | Measured evidence | State |
| --- | --- | --- | --- |
| make:controller | MvcGenerator; ResourceController; native DI/typed request and ID binding | Manual and aggregate HTTP create/list/show/update/delete | DONE |
| make:model | DataModel over existing RecordRepository/Query; declared schema, typed hydration, decimal normalization, writable allowlist, optional timestamps, live tenant guards | SQLite lifecycle/constraints/savepoints/tenant tests; HTTP fixtures | DONE |
| make:migration | Existing P0 generator/runner; timestamp generation uses one sampled instant; SQLite ADD UNIQUE uses an explicit index and reverse order | P0 61 command checks; data-views test | DONE |
| make:view | Escaped scoped PHP templates; actual JSX for React | Manual workflow round trip, component runtime and layout tests | DONE |
| make:layout | Sidebar/topnav PHP layouts with prebuilt stack assets, licenses and explicit asset routes; JSX layout for React | Native PHP templates, asset requests, legacy web suite | DONE |
| make:request | FormRequest with existing nested validator and model schema | HTTP 400/422, field coercion, mass-assignment and direct generated-request invocation | DONE |
| make:middleware | Existing Middleware interface and resource permission policy | Direct generated middleware/policy denial test | DONE |
| make:route | Explicit JSON fragments, native groups/names/middleware, structural collision detection, rich route:list | Manual and aggregate route boot; reserved legacy paths protected | DONE |
| make:service | Model-backed DI service | Actual create/find/update/delete from generated service | DONE |
| make:job | Registered deterministic pure job handler | Direct invocation; queue supervision integration belongs to P2 | DONE (generator) |
| make:command | ApplicationCommand with explicit metadata and input bounds | Generated command execution/help; no silent discovery | DONE |
| make:test | Registered isolated SQLite model lifecycle and mass-assignment test | test:app runs generated tests | DONE |
| make:seeder | Development-only explicit seeding through model/factory | seed:run writes actual records; no production seeding | DONE |
| make:factory | Shared deterministic schema-matching sample values and overrides | Generated seeder and generated model lifecycle tests | DONE |
| make:policy | Existing Gate/AuthContext/TenantScope boundary | Generated policy denial; admin role/authority tests | DONE |
| make:resource | Explicit output allowlist and recursive credential/authority redaction | Direct serializer invocation and HTTP output | DONE |
| make:component | Escaped PHP partial | Actual View render/XSS assertion | DONE |
| make:crud | Same individual generator methods and whole-plan owned rollback; web/API, optional controls | 76 CLI/HTTP checks, manual workflow and generated runtime helpers | DONE |
| Validation and responses | Nullable/date/enum/range rules; bounded sorting/filtering/pagination; opt-in resource API envelopes | Data/validation tests, 201/200/204/404/409/422 and malformed-input handling | DONE |
| Workflow diagnostics | FlowValidator and flow:validate; registration ownership retained; retry definition fence | Invalid definitions fail before effects; old flow tests pass | DONE; branch targets are P2 |
| Explicit SQL transactions | begin/commit/rollback, existing nested savepoints, original exception preservation | Existing data suite plus data-views tests | DONE |
| Layout inheritance | ViewFrame sections/yields, trusted HTML marker, scoped partials and existing PHP renderer compatibility | Escaped scalar sections, nested layouts, missing/cyclic/path rejection | DONE |
| admin:install | One invocation, explicit migrations, secure first account, app-owned files, owned rollback and resumable receipt | Fresh Bootstrap 76 HTTP/CLI checks; legacy Tailwind 78; no Node installation | DONE |
| Admin identity directory | Optional IdentityDirectory on SQL/JSON/snapshot adapters; safe profiles only | Existing unrelated JSON account appears; auth config and legacy roles preserved | DONE |
| Admin auth/security | Existing AuthService/IdentityStore/Gate; cookie CSRF, account disable, role-write separation, last-admin/self guards, current role maps | API/page denial matrix, invalid escalation, session revocation/password rotation/logout | DONE |
| Admin persistence | Users, roles/known permissions, settings/themes/branding/sender metadata, redacted audit | Real DB counts and mutations; Chrome PNG upload and SVG/nested-upload rejection | DONE |
| Admin UI | Real pages, menus, breadcrumbs, notices, responsive layouts, prebuilt assets | Chrome desktop/mobile and three persisted themes; six screenshots in admin guide | DONE |
| Frontend compatibility | Existing auth starters retained; PHP Bootstrap/Tailwind admin; real JSX generation | Existing auth/AI three-stack fixtures passed in P0; current admin browser matrix passes | DONE for supported combinations |

Local P1 gate results: complete PHP test command passed; 440 PHP files linted;
Composer strict validation passed; P0 61 checks and generated-app 76 checks passed.
The final expanded admin matrix passed 76 checks (fresh Bootstrap) and 78 (existing
JSON auth + Tailwind), plus real Chrome acceptance for each.

The first expanded session fixture attempted to deep-copy a CookieJar lock; this
test-harness defect was corrected by copying cookie values. Final session-revocation
checks pass. Earlier browser label and template encoding defects were corrected and
the browser acceptance rerun. No failed final result is being counted as a pass.

CI includes the new CLI/HTTP suites in the PHP 8.2/8.3/8.4 matrix and browser acceptance
in the existing browser job. These changes have not been pushed, so GitHub CI is pending.
The final local three-version matrix, refreshed archive/install/upgrades and P2 work
are not yet declared complete at this checkpoint.

Interactive terminal password entry is implemented with hidden terminal input; measured
automated bootstrap uses private standard input. Unix terminal behavior and live external
database/provider environments are separate acceptance, not implied by local SQLite fixtures.
Admin metadata explicitly requires pdo_sqlite; unrelated framework use remains PDO-free.
A -n run confirms the actionable admin preflight failure and successful database-free
validation/layout tests. React admin/CRUD are rejected explicitly, not represented by fake UI.

## P2 integration checkpoint

| Feature | Implementation | Executed evidence | State |
| --- | --- | --- | --- |
| Structured branching | Flow labels/branch/jump/end and FlowGraph; only opt-in graphs add fingerprint metadata | True/false, nesting, explicit end, graph rejection, persisted decisions and retry | DONE |
| Legacy workflow compatibility | Step layout and old linear fingerprint algorithm unchanged | Exact legacy hash assertion; all original flow/kernel tests | DONE |
| Runtime ownership validation | ModuleRegistry action closure and per-flow allowed entries | Mutated flow cannot call an undeclared healthy peer module | DONE |
| Shared queue supervision | Optional SupervisedQueue, JobControl and SqlCoordinator terminal states/fencing | SQLite unit interleavings, stale owner, cancellation/complete ordering, backoff and stable retry key | DONE |
| Real process reliability | Existing JobWorker with checkpoints and optional bounded job budget | Competing PHP processes; actual killed worker reclaimed after lease expiry; one deduplicated effect | DONE |
| Lease renewal/cancellation | Fenced heartbeat, bounded parent deadline and cooperative acknowledgment | 11-second live heartbeat beyond initial 10-second lease, then cancellation and cleanup | DONE |
| Queue CLI and generated jobs | failed/show/retry/cancel/work; explicit GeneratedJobs loader and application scope | 17 CLI/process acceptance groups; two scoped resources disposed once | DONE |
| Data transaction integration | Lazy shared GeneratedData connection; explicit caller binding wins | Generated service participates in the same application SQL transaction | DONE |
| Package boundaries | HTTP RouteProvider port; higher composition in CLI, auth/data resource integration in Auth; ConfigRepository/Console audited includes | Architecture checker and six negative-boundary regressions pass; rules were not relaxed | DONE |
| Admin SQL connection selection | Existing MySQL/PostgreSQL defaults or explicit connection; private separate SQLite files otherwise; only required explicit DDL/auth initialization | SQLite end-to-end; three-driver DDL is implemented; external driver execution remains unverified | DONE implementation / DEFERRED live external acceptance |

The architecture gate identified improper direct HTTP-to-auth/persistence references in
the first P1 slice. Integration code was moved to its allowed higher layers and the Router
now consumes an explicit RouteProvider contract declared in the application manifest.
App-class metadata is derived from generator scope, not static framework imports of App
classes. New configuration execution uses the existing audited loaders. No architecture
allowlist was weakened.

Admin source and connection choices are receipt-bound for resumable installs. Existing
unowned database tables are refused. Required SQL auth initialization is part of explicit
installation. Settings apply the saved timezone and contrast-safe custom colors, while
metadata/identity transactions remain honestly separate.

The first real-process test left a Python sqlite3 connection open during fixture removal;
that test-harness handle was explicitly closed and the suite passed with fixture cleanup.
No cancellation test claims that native I/O can be forcibly interrupted or that an already
performed effect was rolled back.

See [workflow/job guide](workflows-and-jobs.md), [application development](application-development.md)
and [admin guide](admin.md). Final release matrices and archive/upgrade acceptance are
recorded separately after the release version is prepared.
