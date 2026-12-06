# Corevia v4.0.3 audit and implementation checklist

Baseline: origin/main and v4.0.2, commit 078e2fb0b435e1c5ef6f8c11922c3a605dd25f03.
Request SHA256: d2bd0d405391bacb48bad540eb1d2fe899ca94cf30f3e6937c2dac2874ece296.
Work is isolated on release/v4.0.3. The original checkout contains unrelated untracked
auth application files and remains untouched. No remote mutation/publication is authorized.

## Repository findings

776 tracked files; nine PHP packages (core, HTTP, CLI, auth, persistence, protocol,
realtime, AI, testing), explicit module manifests and composition, application-owned
generators, SQL/JSON identity stores, supervised SQL jobs, PHP/Python/JS/Dart contracts,
Bootstrap/Tailwind admin and Bootstrap/Tailwind/React auth starters.

Existing architecture already provides duplicate module/route/name rejection, owned
installer receipts, interrupted-install stages, no-overwrite scaffolds, path/symlink
guards, checksummed migrations, transactional SQLite/PostgreSQL DDL and explicit MySQL
repair markers, scoped authorization, tenant-aware records, cancellation/lease fencing,
opaque idempotency keys, escaped nested layouts and SDK contract fixtures. These need
regression verification rather than replacement. No automatic directory scanning will
be introduced under the label of module auto-discovery.

## Confirmed findings / reproduction

- CV-402-001: AuthService defaults to http://localhost:8081; serve accepts another host
  and port but does not establish APP_URL for the child. A valid CSRF token from a
  127.0.0.1:8097 origin is rejected with 419 against that default. Existing auth starters
  also use a different 127.0.0.1 fallback. Never fix this by disabling CSRF or reflecting Host.
- Admin SessionMiddleware 419 fallback points at /login even for /admin/login.
- APP_URL accepts port 0 and an invalid bracketed IP host. Validation lacks actionable
  doctor integration and explicit trusted-proxy request context.
- The five requested admin user/recovery CLI operations are absent; only admin install,
  status and auth:roles currently exist. Reuse existing IdentityStore/Gate/AdminRepository.
- Router::add wraps handlers but leaves handlerName empty. Generated routes manually fill
  it; ordinary controller/function routes do not. Router::url also does not load lazy
  generated declarations before looking up named routes.
- ScaffoldPlan::json uses null-coalescing assignment for the original snapshot; calling
  it again after an external file creation adopts that user file and overwrites it.
  Reproduced with a planned JSON manifest and a user write between planning calls.
- MemoryRunStore concatenates flow and idempotency key with a colon. Flow a:b/key c
  collides with flow a/key b:c. JSON/SQL stores already separate the tuple.
- Flow predicate/control and some module exception logging use raw anonymous exception
  class names, which can contain absolute paths. Reuse the existing ExceptionIdentity.
- Failed job inspection has lifecycle metadata but no persisted safe failure reason.
  Add optional diagnostics without changing WorkQueue or requiring schema replacement.
- A direct JobCancelled exception reports cancelled while the SQL job remains running. Reproduced against SQLite; only acknowledged queue cancellations should report terminal cancellation.
- Current upgrade package baselines include V3, 4.0.0 and 4.0.1 but omit released 4.0.2.
  Add the immutable v4.0.2 baseline and verify preservation/rollback.
- Admin presentation is already substantially implemented. Refine validation copy,
  empty states, destructive confirmations, mobile navigation and keyboard behavior;
  retain ten presets, both layouts and app-owned custom views.

Private reproduction evidence: storage/audit-reproductions.json.
Full untouched baseline run: storage/v403-baseline-20261205 (41/41 gates passed, source unchanged).

## Phase checklist

| Phase | Existing state | Required work / verification |
| --- | --- | --- |
| 1 Audit | Reviewed structure, public contracts, key implementation boundaries and test plan | Record untouched baseline and confirmed reproductions before implementation |
| 2 Auth/419 | CSRF/session protections exist; serve/origin mismatch reproduced | Safe explicit origin configuration, serve inheritance, strict validation, trusted proxies, doctor and correct error links; negative origin/cookie tests |
| 3 Admin CLI | Missing requested management/recovery commands | Secure interactive/private input, safe CRUD/recovery services, redacted output and exit codes |
| 4 Admin UI | Ten themes, sidebar/topnav, responsive tables and forms exist | Refine existing UI and run actual browser/keyboard/confirmation tests |
| 5 CLI | Explicit catalog, strict parser and ownership checks exist | Handler metadata, actionable help/doctor/serve and negative/repeated/interrupted install cases |
| 6 Install/DB/modules | Most safety controls already implemented | Snapshot race fix; migration failure/transaction/module/route collision tests; v4.0.2 upgrades |
| 7 Workflows/jobs | Branches, leases, retries, cancellation and crash tests exist | Isolate memory key tuples; safe failed-job reasons; rerun concurrency/recovery fixtures |
| 8 Security | Password/session/CSRF/Gate/tenant/path protections exist | Fix confirmed leaks; preserve server-side gates, proxy trust and fail-closed defaults |
| 9 SDK/frontend | Existing contracts and nested layouts supported | Verify nested/section behavior, JS/Python/Dart/PHP integration without SDK rewrites |
| 10 Docs/version | Current release metadata is 4.0.2 | Consistent 4.0.3 central version, actual command/config/upgrade/troubleshooting docs |
| 11 Regression | Existing 41-gate acceptance plan and PHP/browser/SDK suites | Add v403 regressions and execute complete updated local suite; report unavailable targets |
| 12 Release prep | Publication requires separate approval | Review diff, dependencies, lint/Composer, fresh/upgrade installs and release notes; stop before push/tag/deploy |

Real provider/device/cloud checks require their actual disposable targets. CI database
services can run only after a separately approved push; local fixtures must never be
reported as live MySQL/PostgreSQL/MongoDB acceptance. Independent security certification
and exactly-once external side effects are not claimed.

## Additional confirmed privacy findings

Final diff review reproduced path-bearing anonymous exception identities in Kernel and
LocalEventBus logs and raw module registration exception messages in the sample public
/health response. Lifecycle/event logging now uses existing safe identity helpers.
ModuleRegistry::publicHealth preserves status/phase/error shape with generic public
error text; health() retains trusted operator diagnostics. The actual sample route uses
the safe projection. tests/v403/privacy.php adds ten checks, and the real HTTP fixture
also verifies a deliberately failing disposable module cannot expose its message.
