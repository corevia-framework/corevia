# Corevia v4.0.4 implementation and verification report

This is the **initial local-freeze report**. The subsequent [server acceptance and FastCGI-fix
report](SERVER_TESTS.md) records the additional verified defect/fix, real Linux/database/HTTPS
acceptance and the new 51/51 post-fix local run. It supersedes this report's historical server
deferrals and pre-staging source fingerprint; original measurements/evidence remain retained.
Its historical NOT READY verdict predates the later publication authorization. Current
release scope and the unresolved passkey assessment are in [RELEASE_NOTES.md](RELEASE_NOTES.md).

## A. Executive summary

**Local implementation is complete; release verdict: NOT READY FOR RELEASE.**
The candidate preserves the existing V4 architecture, modular packages, CVP protocols,
SDK contracts, themes and generated applications. It fixes confirmed logging, error-boundary,
diagnostic privacy, optional dependency, build-integrity and Windows process-launch defects.
It adds targeted regressions, typed-data/application acceptance, focused static analysis,
upgrade coverage and prepared CI checks. It does not introduce a mandatory runtime dependency,
schema migration, replacement ORM or framework rewrite.

The maintainer explicitly postponed server acceptance. Required GitHub CI has not run on
this unpublished candidate. MySQL, MariaDB, PostgreSQL and MongoDB were not newly accepted
on v4.0.4. The historical intermittent passkey enrollment 401 has no confirmed root cause;
new diagnostics and passing virtual-authenticator fixtures do not resolve that uncertainty.
These are retained as release blockers/decisions, not silently marked successful.

The initial audit is [AUDIT.md](AUDIT.md), deployment limits are in
[DEPLOYMENT.md](DEPLOYMENT.md), and upgrade/rollback instructions are in
[UPGRADE.md](UPGRADE.md). Proposed, unpublished release notes are in
[RELEASE_NOTES.md](RELEASE_NOTES.md).

## B. Implementation matrix

Original classifications below are the initial source-audit classifications, not claims that
an old implementation was newly built. All paths are relative to the repository root.
PASS means the stated local fixture passed; it does not certify unavailable environments.
The matrix includes all 38 requested workstreams in P0, P1, P2, P3 order.

| ID / priority / task | Original status | Changes and relevant files | Added or repeated verification | Final status |
| --- | --- | --- | --- | --- |
| 3.1 / P0 / passkey enrollment | Investigation required | Optional privacy-safe ceremony diagnostics in `packages/auth/src/Passkeys.php`; patched verifier floor in `WebAuthnVerifier.php`; starter route wiring | New `tests/v404/passkey-lifecycle.php`: state/expiry/overlap, session rotation/revocation, JSON/SQLite; existing real-verifier browser/minimum tests | **IMPROVED**; historical intermittent 401 unresolved; physical authenticator acceptance **DEFERRED** |
| 3.2 / P0 / authentication and authorization | Implemented; improvement required | Preserve AuthService/Gate/MFA/recovery requirements; suppress arbitrary configuration/bootstrap exception details from doctor | Existing auth browser, admin negative-authority and origin suites; new doctor privacy fixtures | **PASS** locally; independent security assessment deferred |
| 3.3 / P0 / API security | Implemented; improvement required | `packages/http/src/ApiBoundary.php` retains generic 500 if logging fails; no weakened token/role checks | New logging regression and generated API integration; existing token/admin CRUD regressions | **FIXED** confirmed exception-boundary defect |
| 3.4 / P0 / sessions and cookies | Already implemented | Preserve secure origin/cookie/session policies; extend passkey lifecycle tests | JSON/SQLite expiry, rotation, revocation; existing auth/origin negative tests | **PASS** locally |
| 3.5 / P0 / input and injection | Already implemented | Preserve prepared SQL and escaped views; add typed-value and mass-assignment acceptance | `tests/v404/data.php`, `application.py`, existing MVC/admin/error tests | **PASS** locally; no arbitrary new input sanitizer |
| 3.6 / P0 / production errors | Confirmed defect | Router/API/Kernel contain diagnostic failures; generic response/original failure and cleanup survive | `tests/v404/logging.php`; existing v402 error pages, v2 kernel and privacy fixtures | **FIXED** |
| 3.7 / P0 / sensitive files | Already implemented | Retain exclusions; exclude new analyzer project from Composer and Git distribution archives | Fresh Composer/archive/HTTP private-path denial; generated app tests | **PASS** locally; actual hosting configuration remains separate |
| 3.8 / P0 / proxy and HTTPS | Already implemented | Preserve trusted proxy/origin boundaries; document root-mounted URL contract | Existing v403 origin and HTTP security regressions | **PASS** locally; real proxy/CDN topology **DEFERRED** |
| 3.9 / P0 / dependencies | Confirmed advisory findings | Patch four optional WebAuthn dependency versions; add `tools/security-audit.py`, pinned optional Python auditor | Seven lockfile audit entries, Python requirements audit, six fail-closed gate tests | **FIXED** locked advisory findings; freshness depends on future audits |
| 4.1 / P1 / doctor | Implemented; improvement required | New `DoctorDiagnostics.php`; AuthDiagnostics/Console privacy; valid disabled modules healthy; key path/driver/remediation checks | New `tests/v404/doctor.php`, PHP normal/minimal configurations and 8.2/8.4 | **IMPROVED**; connectivity/OS ACLs not claimed |
| 4.2 / P1 / CRUD reliability | Implemented; improvement required | New all-field typed/constraint/transaction/CAS tests; no forced schema/write-semantics change | `tests/v404/data.php` SQLite; `application.py` real generated HTTP CRUD; existing admin CRUD | **IMPROVED**; generic CRUD remains last-write-wins; application revision policy required for conflicting editors |
| 4.3 / P1 / database engines | Investigation required | Reuse disposable service harness; add candidate typed-data tests and prepared MariaDB CI job | SQLite executed; external service suites prepared, not executed | SQLite **PASS**; MySQL/MariaDB/PostgreSQL/MongoDB **DEFERRED** by maintainer |
| 4.4 / P1 / migrations | Already implemented | New `tests/v404/migrations.py` and worker exercise two simultaneous public migration runners | SQLite: one migration/history row, second runner no-op, retained data; existing upgrade/rollback/checksum tests | **PASS** SQLite; real service acceptance **DEFERRED** |
| 4.5 / P1 / shared hosting | Investigation required | Clarify optional runtimes, document root/permissions/hosting boundaries; retain PHP-only distribution | Existing shared-layout package/HTTP acceptance and fresh install | **IMPROVED** local evidence; commercial Apache/LiteSpeed/subdirectory targets **DEFERRED** |
| 4.6 / P1 / environment | Implemented; improvement required | `DEPLOYMENT.md` documents explicit config precedence and that `.env` is not automatically parsed | Existing config/composition/origin tests; doctor misconfiguration fixtures | **IMPROVED** without changing existing environment behavior |
| 4.7 / P1 / queues | Already implemented | Preserve leases/fencing/retry/cancel; record paired throughput and endurance | Existing queue tests; 60-second soak and actual terminated-worker lease recovery | **PASS** bounded local workload; multi-day/provider SLO **DEFERRED** |
| 4.8 / P1 / workflows | Already implemented | Preserve graph/state/contracts; extend actual v403 upgrade retention | Existing framework/flow/queue/persistence and upgrade regressions | **ALREADY IMPLEMENTED**, repeated local tests pass |
| 4.9 / P1 / PHP/Python/processes | Already implemented | Console uses argv-based `nativePhp()` for dev server/test commands; preserve output/exit codes | New `tests/v404/process.php`, special-character generated app path; existing cancellation/cross-runtime/deadline tests | **FIXED** Windows shell-corruption defect; Linux execution **DEFERRED** |
| 4.10 / P1 / memory/resources | Investigation required | Bound logger depth/entries/strings, avoid object execution/reference recursion; fixture process-tree cleanup | Logging pathological contexts; worker allocated-growth measurements; application cleanup | **IMPROVED**; Windows allocated memory measured, Linux RSS/long workloads **DEFERRED** |
| 4.11 / P1 / performance | Implemented; improvement required | New same-harness `tools/v404-benchmark.php`; paired old/current worker trials | Three boot/router/SQLite trials per version; two queue trials per version | **PASS** small local comparison; no production performance certification |
| 4.12 / P1 / modules | Already implemented | `ModuleRegistry.php` contains failed logging during registration/lifecycle/shutdown; health still records failure | New logging module regression; composition/architecture and generated module compile/runtime tests | **FIXED** independent activation/cleanup interruption |
| 4.13 / P1 / diagnostics/logging | Confirmed defect | JsonLogger redaction/bounds; module health sanitized for doctor; auth config/bootstrap exceptions generic; error paths preserve behavior | `tests/v404/logging.php` and `doctor.php`, normal/minimal PHP | **FIXED** reproduced leaks and diagnostic failure propagation |
| 4.14 / P1 / build integrity | Already implemented | `ApplicationArtifact.php` default sources now include resources, public and corevia entry point | `application.py` compile/verify and changed module/view/public rejection; before/after source-root probe | **FIXED** missing default signed source roots; explicit source scope, not OS/vendor integrity |
| 4.15 / P1 / installs/upgrades | Implemented; improvement required | `tools/v4-package.py`, `tests/v402/upgrades.py` recognize actual v403 source baseline | Fresh root/split Composer install; v400/v401/v402/v403 upgrades retain custom code, views, state, identities and rollback copy | **IMPROVED** |
| 5.1 / P2 / CLI consistency | Global version flags missing | CommandCatalog/Console add `--version` and `-V`, not a reserved named `version` command; non-Git release applicability explicit | `tests/v404/cli.php`: custom application version command, global flags, non-Git installation | **IMPROVED**, old app command preserved |
| 5.2 / P2 / generator safety | Already implemented | No user PHP overwritten; retain ownership/collision/rollback; add dynamic typed generated application | Existing MVC/admin CRUD tests plus `application.py` collision/hash checks | **PASS** |
| 5.3 / P2 / admin accessibility | Already implemented | Preserve professional admin UI/themes; no unrelated redesign | Browser/keyboard/Axe and admin CRUD tests, Bootstrap and Tailwind, legacy install coverage | **PASS** automated fixtures; manual assistive technology audit **DEFERRED** |
| 5.4 / P2 / SDKs | Already implemented | SDK/protocol public versions and contracts preserved | JS tests, Python unittest, Dart analyze/offline queue, JS/Dart/PHP native HTTP sync | **PASS** local SDK fixtures; physical iOS/RN/provider targets **DEFERRED** |
| 5.5 / P2 / documentation | Implemented; improvement required | Root README/CHANGELOG; candidate guides; current identity guide verifier floor; historical docs preserved | Link/path and final diff review, format/metadata checks | **IMPROVED** |
| 5.6 / P2 / deployment docs | Implemented; improvement required | New `DEPLOYMENT.md`: shared/VPS/cloud boundaries, explicit env/proxy/process/retention/CAS responsibilities | Reviewed against actual implementation/local fixtures | **IMPROVED**; recipes are not provider acceptance |
| 5.7 / P2 / upgrade guide | Missing | New `UPGRADE.md`: backups, custom-file retention, verifier update, artifact regeneration, rollback | Actual historical upgrade and source-preservation tests | **IMPROVED** |
| 6.1 / P3 / CI | Implemented; improvement required | `.github/workflows/ci.yml`: Windows PHP82/83/84, security/static analysis, MariaDB/data and new Linux application checks; retain old jobs | YAML parsed; equivalent available local checks run; no candidate GitHub Actions execution | **IMPROVED** configuration; actual required CI **BLOCKED** until authorized push |
| 6.2 / P3 / static analysis | Investigation required | Isolated development-only PHPStan 2.4.1, level 5, seven targeted files, no ignored baseline findings | `phpstan analyse` clean | **PASS** focused scope, not whole-repository static analysis |
| 6.3 / P3 / coverage | Implemented; improvement required | New `tests/v404` logging/lifecycle/doctor/CLI/data/process/application/migration/advisory regressions | Final acceptance and runtime matrix; meaningful before/after failures retained privately | **IMPROVED**; no invented line-coverage percentage |
| 6.4 / P3 / release checks | Implemented; improvement required | Non-Git applicability `ready=false`; full runner fingerprints index and records timeout/environment interruption; add required gates | Existing release negative tests; CLI non-Git regression; frozen-source acceptance | **IMPROVED**; missing CI remains fail-closed |
| 6.5 / P3 / backwards compatibility | Already implemented | Additive diagnostic API; preserve named app commands, schema and modules | Actual v403 public API shape comparison; v3 gate; historical application upgrades and fixture suites | **PASS** checked shapes/fixtures; optional security version floor documented |
| 6.6 / P3 / staging apps | Investigation required | Six local scenarios mapped in section D, all disposable/isolated | Fresh install, v403 upgrade, module CRUD, REST API, admin CRM-style, shared-layout fixture | **PASS** local scenarios; live/staging target acceptance **DEFERRED** |
| 6.7 / P3 / release documentation | Missing | This report, audit, candidate README, CHANGELOG, upgrade/deployment/proposed release notes | Evidence cross-review and final metadata validation | **IMPROVED**, unpublished candidate |

## C. Security report

### Confirmed findings and fixes

1. **Structured logging disclosed sensitive context.** Key matching did not consistently cover
   cookies, sessions, recovery/OTP codes, signing keys or request bodies. New redaction covers
   those fields while retaining useful request IDs/error codes/counts. Context depth, aggregate
   entries and string/message size are bounded. Arrays are copied without reference recursion;
   objects are opaque without invoking arbitrary serialization methods; open/closed resources,
   nonfinite floats and malformed UTF-8 are handled safely. This is structured-key redaction:
   applications must still avoid embedding secrets directly in free-form log messages.
2. **Failed diagnostic sinks escaped application error boundaries.** Router/API, Kernel,
   LocalEventBus and ModuleRegistry now retain the intended response/failure bookkeeping and
   independent cleanup. Logger write failures themselves still throw to explicit logger callers;
   error boundaries contain them and use fixed safe fallbacks where appropriate.
3. **Doctor could print arbitrary application exception details.** Auth config loading is inside
   its boundary, bootstrap failures use generic structured errors and module health error text is
   sanitized. RuntimeException and InvalidArgumentException fixtures contain synthetic secrets
   and verify those values never appear. Trusted built-in validation messages remain actionable.
4. **Default signed-source discovery omitted views/public/CLI entry files.** Expanded owned source
   roots reject changed views, assets and entry points. Applications must review and rebuild
   artifacts, retain keys, and configure their intended source set. This is not a claim to sign
   the entire filesystem, third-party vendor tree or deployment infrastructure.
5. **Optional verifier lock contained dependency advisories.** Four patches, no added/removed
   packages in that optional project: web-auth/webauthn-lib 5.3.17 → 5.3.20;
   spomky-labs/cbor-php 3.4.2 → 3.4.3; spomky-labs/pki-framework 1.6.3 → 1.6.5;
   symfony/serializer 7.4.25 → 7.4.27. Stable minimum is now 5.3.18 in the tested 5.3 branch.
   Applications must update their own optional lock; framework core still has no mandatory
   WebAuthn dependency. Advisory discovery does not prove exploitability through Corevia.

Before/after probes and synthetic-only logs are retained under ignored
`storage/v404-audit/`; no real credentials are published. Real credentials, private keys,
runtime databases, fixture logs, vendors and node_modules remain outside the distribution.

### Remaining security concerns

The historical intermittent enrollment 401 remains unresolved. New diagnostics identify
ceremony/stage without recording challenge, credential, identity, session or exception text.
Expected rejection for expired/overlapping ceremonies is tested and is not presented as the
root cause of that historical report. **Do not claim this patch resolves or certifies that
failure.** A release advertising resolved passkey enrollment is blocked pending reproduction
and physical-device acceptance; maintainer review must explicitly assess any narrower release.
Authentication, CSRF, origin/RP and verifier requirements were not relaxed.

Real providers, target proxies, commercial hosting, physical authenticators and an independent
security audit remain unverified. Windows ACL enforcement is reported as an OS responsibility;
doctor's file/path checks are not ACL certification. No authorization or policy is bypassed
to make tests pass.

## D. Test report

The frozen-source final acceptance completed **51/51 gates passed,
0 failed, 0 skipped within the selected run**. Cumulative measured gate duration:
**1528.786 seconds (25.48 minutes)**. No raw assertion-count total is invented:
these gates contain heterogeneous suites, browser checks, assertions and install scenarios.
External checks not selected are explicitly deferred, not counted as skipped successful tests.

Private canonical evidence: `storage/v404-complete-acceptance/report.json`;
`source_unchanged=true`, `local_passed=true`, `release_ready=false`.
Frozen source fingerprint: `965f2f91672853345d006f20a5d2f02f3b62f02bc9b5c2b625286de2b158d66e`
across 840 indexed files. Runtimes: PHP 8.3.35,
Python 3.13.14, Node v22.14.0.

Online lock audit: 7 entries,
6 clean nonempty locks,
1 explicitly empty root lock;
zero reported advisories/abandoned packages. Audit timestamp: 2026-12-25T20:22:53.187668+00:00.
Python development audit resolved 31 dependencies with zero reported vulnerabilities.
These are time-dependent registry results, not a permanent guarantee.

This report and its navigation links were written **after** the frozen run. The original
JSON evidence is retained unchanged. A follow-up hash comparison verifies that only the
listed report/navigation Markdown changed; runtime, tests, locks, CI and runner code remain
identical to the passing snapshot. Follow-up format, metadata and whitespace checks are
recorded separately. This does not relabel post-run documentation as part of the earlier
source fingerprint or claim candidate CI has run.

| Executed gate | Result | Seconds |
| --- | --- | ---: |
| `source-format` | PASS | 15.104 |
| `formatter-regressions` | PASS | 10.405 |
| `advisory-gate-regressions` | PASS | 0.158 |
| `v404-concurrent-migrations` | PASS | 1.220 |
| `v404-application` | PASS | 11.016 |
| `v404-static-analysis` | PASS | 3.502 |
| `composer-validate` | PASS | 1.356 |
| `php-lint` | PASS | 68.606 |
| `php-regression` | PASS | 53.060 |
| `root-composer-project` | PASS | 58.292 |
| `v4-release-gates` | PASS | 4.649 |
| `sqlite-concurrency` | PASS | 18.287 |
| `live-remote-cancellation` | PASS | 1.366 |
| `cross-runtime-budgets` | PASS | 1.273 |
| `outbound-http-budgets` | PASS | 1.051 |
| `architecture` | PASS | 1.013 |
| `v3-api-compatibility` | PASS | 3.208 |
| `v3-backup-restoration` | PASS | 0.790 |
| `distribution-upgrades` | PASS | 74.538 |
| `javascript-sdk` | PASS | 0.350 |
| `python-sdk` | PASS | 2.989 |
| `v403-admin-crud` | PASS | 194.300 |
| `v403-regressions` | PASS | 72.917 |
| `v402-errors` | PASS | 7.491 |
| `v402-p0` | PASS | 9.217 |
| `v402-mvc` | PASS | 16.872 |
| `v402-admin` | PASS | 44.279 |
| `v402-admin-tailwind` | PASS | 30.339 |
| `v402-queue` | PASS | 29.948 |
| `v402-upgrades` | PASS | 134.331 |
| `python-dev-advisories` | PASS | 38.877 |
| `security-advisories` | PASS | 15.849 |
| `worker-endurance` | PASS | 73.936 |
| `dart-analysis` | PASS | 5.884 |
| `dart-offline-queue` | PASS | 2.690 |
| `native-sync-http` | PASS | 4.895 |
| `workspace-package` | PASS | 1.494 |
| `workspace-install` | PASS | 8.183 |
| `workspace-browser` | PASS | 2.714 |
| `auth-assets` | PASS | 8.315 |
| `auth-json-accessibility` | PASS | 93.777 |
| `auth-json-identity` | PASS | 81.721 |
| `auth-sql-identity` | PASS | 231.008 |
| `ai-ui-bootstrap` | PASS | 15.230 |
| `ai-ui-tailwind` | PASS | 14.672 |
| `ai-ui-react` | PASS | 14.061 |
| `passkey-dependencies` | PASS | 3.262 |
| `passkey-metadata` | PASS | 1.474 |
| `passkey-advisories` | PASS | 2.746 |
| `passkey-minimum` | PASS | 0.225 |
| `passkey-browser` | PASS | 35.846 |

### Executed commands

Commands run from the isolated worktree; `php` is PHP 8.3.35 and `python` below is the private
`storage/v404-format-env/Scripts/python.exe` (Black/pip-audit development tools only).

```powershell
node tools/format.mjs --check
python tools/format-python.py --check
python tools/v4-acceptance.py --output=storage/v404-complete-acceptance --browser --auth-ui --mobile --ai-ui --passkeys --worker-endurance --soak-seconds=60 --security-audit
php tools/static-analysis/vendor/bin/phpstan analyse --configuration=tools/static-analysis/phpstan.neon --no-progress
python tools/v4-compatibility.py --baseline=2ae6701a7728ea0560c560ab5fb4e0ae3860c7a6
```

The full runner executes Composer strict validation/lint/tests, fresh isolated Composer
installation, architecture/API/backup gates, distribution/upgrade tests, JavaScript and
Python SDK tests, generated applications, browser tests, Dart and advisory checks. Individual
commands are in `tools/v4-acceptance.py`; each has its own private log. Required browser/runtime
configuration used installed Chrome, Playwright from `tools/node_modules`, installed Dart
and a private PUB_CACHE. Test runner strips application/database/mail environment variables
and explicitly disables real database services for this local run.

Latest privacy/lifecycle tests also ran with both installed PHP 8.2.12 and 8.4.28:
`tests/v404/doctor.php`, `tests/v404/logging.php`, `tests/v2/kernel.php`,
`tests/v403/origin.php` — **8/8 runtime/test combinations passed**. Earlier retained matrices
contain 18/18 and 22/22 lint/targeted combinations; those predate the final diagnostic-only
fixes and are not misrepresented as complete final suites on those runtimes. After those
fixes, the **complete PHP regression suite** (`php corevia test`) also passed separately on
PHP **8.2.12 and 8.4.28**, with logs and timings in
`storage/v404-audit/php-full-final-matrix.json`. Normal and `php -n` logging/doctor/process
tests also passed. The complete cross-language/browser acceptance run is on PHP 8.3.35.

### Scope and prior failures

- OS actually executed: **Windows**. Prepared Linux/GitHub jobs were not executed locally.
- Database actually accepted for this candidate: **SQLite**. SQL service/MongoDB checks were
  deliberately not selected; this is not a successful MySQL/PostgreSQL/MariaDB/MongoDB result.
- Browser: installed Google Chrome through Playwright, Bootstrap/Tailwind/React auth and AI,
  Bootstrap/Tailwind admin, JSON/SQLite identity, mobile viewport/keyboard/Axe fixtures and
  real verifier with a virtual WebAuthn authenticator. No new physical-phone/provider test.
- Formatter: 557 source files and 65 Python files checked at source freeze.
- Selected internal suite counts (not additive gate totals): JavaScript SDK 17 tests,
  Python SDK 22 tests, logging 57 assertions, passkey lifecycle 44 assertions, typed SQLite
  data 31 assertions, generated signed application 30 checks, admin CRUD 456 checks,
  v403 regressions 1,261 checks and production/debug error pages 96 checks.
- Unchanged v403 baseline: 26/26 gates passed, source unchanged.
- First expanded candidate run: 48/49 gates passed. SQL auth password-reset navigation timed
  out; that gate recorded 73,170.311 seconds despite a 600-second budget across an overnight
  interruption. A resumed/paused environment is plausible, not a proven root cause. An isolated
  unchanged-assertion rerun passed all three SQL auth stacks. The failed run is retained.
- An intermediate rerun was intentionally stopped before making subsequently confirmed doctor
  privacy fixes; it has an interruption record and is not counted as a successful full run.
- No assertions, authentication requirements or timeouts were weakened to hide those results.

### Six disposable application acceptance scenarios

| Scenario | Actual fixture/gate | What it establishes |
| --- | --- | --- |
| Fresh Composer project | `root-composer-project`, `tests/v402/composer-demo.py` | Isolated create-project/archive, bootstrap, CLI, HTTP and writable storage |
| Existing v403 application | `v402-upgrades`, `tests/v402/upgrades.py` | Actual released source baseline, custom code/views/state/identities retained, rollback copy |
| Module-based CRUD app | `v404-application`, `tests/v404/application.py` | Dynamic typed resource, generated module, repeat migration, collision safety, compile/verify |
| REST API app | Same disposable app, separate HTTP acceptance scenario | Typed create/update/delete, invalid and unknown fields, constraints, API routes/private path denial |
| Admin CRM-style app | `v403-admin-crud`, Bootstrap SQL and Tailwind JSON | Installed admin layout/menu, roles/auth/CSRF, resource operations and browser interactions |
| Shared-hosting-compatible app | `distribution-upgrades`, `tests/v4/phase-b.py` | PHP-only bundle/layout and isolated HTTP behavior, not a commercial host certification |

These are fixture scenarios, not six production deployments. No live user website was read,
upgraded or modified. Optional external environments and deferred checks are listed in
`docs/v4/acceptance.json` and `DEPLOYMENT.md`.

## E. Performance report

Same `tools/v404-benchmark.php` harness, separate PHP 8.3 Windows processes, three interleaved
trials per version; 200 measured samples per trial after 20 warmup iterations. Values below
are the **median of three trial p50s**, not aggregate percentiles or requests per second.

| Fixture | Released v403 | Candidate v404 | Interpretation |
| --- | --- | --- | --- |
| In-process bootstrap/dispatch/shutdown | 0.1963 ms | 0.2008 ms | +0.0045 ms in this small fixture |
| Fifty routes, one middleware | 0.0352 ms | 0.0354 ms | +0.0002 ms |
| SQLite create/update/paginate/delete | 0.1592 ms | 0.1550 ms | -0.0042 ms |
| Peak allocated memory in paired harness | 6,291,456 bytes | 6,291,456 bytes | Same measured allocation |

Raw outliers are retained: one old SQLite trial p50 was 0.5514 ms; one candidate boot trial
was 0.4028 ms. Do not discard those files or present the best trial as typical performance.
Earlier legacy bootstrap harness (180 samples) recorded v403 p50 0.2109 ms, p95 0.2641 ms,
p99 0.2901 ms and peak 4,194,304 bytes; its different scope is not paired with the new harness.

Same unmodified worker harness, two quiet ten-second trials per version:
v403 5,725/10.0019093 s and 5,450/10.0015816 s;
v404 5,425/10.0180938 s and 6,500/10.0005815 s. All had zero retained allocated growth after
warmup. Variability precludes a throughput improvement claim. Earlier unpaired/concurrent
runs (8,175 and 5,700 jobs) are retained but not treated as comparable measurements.

These bounded local measurements show no unexplained large normal-path regression in the
tested fixtures. They do not establish network throughput, long-lived production memory,
Linux RSS, multi-host database behavior, cloud/provider latency, a production SLO, or a
comparison with another framework. Final endurance evidence includes actual worker death
and lease recovery, not only a mocked exception; larger target workloads remain deferred.

## F. Backward compatibility report

- The actual v403 public API shape comparison uses released commit
  `2ae6701a7728ea0560c560ab5fb4e0ae3860c7a6`; its checked scope and findings are recorded
  in `storage/v404-audit/v403-api-compatibility-final.json`: **298 baseline symbols,
  299 candidate symbols, zero breaking findings**. The separate existing v3 compatibility
  gate remains enabled.
- Passkeys gains an optional fifth logger constructor argument; the fourth clock argument
  retains its meaning. Diagnostics and global flags are additive. An existing application
  command named `version` remains callable. Framework modules, SDKs and CVP are retained.
- No framework database schema or migration is added. Generic CRUD writes retain old
  semantics; explicit Query CAS is tested for apps choosing a revision policy.
- No automatic `.env` parsing, mandatory PDO, Python, Node, Dart, WebAuthn, or third-party
  runtime PHP package is introduced. Optional native dev commands require proc_open; they
  fail clearly if that function is disabled, without changing normal HTTP bootstrap.
- Optional passkey dependency minimum is a documented security tightening. Users who enable
  it must update/audit their own lock. Existing generated user PHP is not silently rewritten;
  add optional logger wiring manually if desired, following the upgrade guide.
- Default signed-source expansion requires reviewed artifact regeneration. Keep old signing/
  encryption keys, backups, persisted data and rollback copy; never resign unexplained drift.
- API shape checks do not prove all side effects/default values or every custom app/plugin.
  Doctor intentionally no longer discloses arbitrary module/config exception messages.
  Target environments and application upgrades still need their own acceptance.

## G. Git and release report

Development branch: **`release/v4.0.4`**, isolated worktree under ignored storage.
Release candidate version: **4.0.4**; no new Git tag or published release.
HEAD remains the released v403 base commit; implementation is prepared locally in the index/
working tree. No new commits were created, no remote refs changed, and main was not merged.
The original checkout's application-owned untracked auth files remain untouched.

Suggested future commit scope: stabilize diagnostic/error boundaries and source integrity;
patch optional verifier dependencies; add doctor/native CLI reliability; add regression,
upgrade, advisory/static-analysis/CI evidence and candidate documentation. These are proposed
summaries, not claims of existing commits.

### Modified files (31)

- `.gitattributes`
- `.github/workflows/ci.yml`
- `CHANGELOG.md`
- `README.md`
- `composer.json`
- `docs/v4/acceptance.json`
- `docs/v4/identity-and-data.md`
- `packages/auth/src/Passkeys.php`
- `packages/auth/src/WebAuthnVerifier.php`
- `packages/cli/src/AuthDiagnostics.php`
- `packages/cli/src/CommandCatalog.php`
- `packages/cli/src/Console.php`
- `packages/cli/src/ReleaseReadiness.php`
- `packages/core/src/ApplicationArtifact.php`
- `packages/core/src/JsonLogger.php`
- `packages/core/src/Kernel.php`
- `packages/core/src/LocalEventBus.php`
- `packages/core/src/ModuleRegistry.php`
- `packages/core/src/Version.php`
- `packages/http/src/ApiBoundary.php`
- `packages/http/src/Router.php`
- `starters/auth/common/routes/auth.php.stub`
- `tests/v3/composition.php`
- `tests/v4/passkey-dependencies/README.md`
- `tests/v4/passkey-dependencies/composer.json`
- `tests/v4/passkey-dependencies/composer.lock`
- `tests/v4/passkey-router.php`
- `tests/v402/passkey-minimum.php`
- `tests/v402/upgrades.py`
- `tools/v4-acceptance.py`
- `tools/v4-package.py`

### Added files (24)

- `docs/v4.0.4/AUDIT.md`
- `docs/v4.0.4/DEPLOYMENT.md`
- `docs/v4.0.4/README.md`
- `docs/v4.0.4/RELEASE_NOTES.md`
- `docs/v4.0.4/REPORT.md`
- `docs/v4.0.4/UPGRADE.md`
- `packages/cli/src/DoctorDiagnostics.php`
- `tests/v404/application.py`
- `tests/v404/cli.php`
- `tests/v404/data.php`
- `tests/v404/doctor.php`
- `tests/v404/logging.php`
- `tests/v404/migration-worker.php`
- `tests/v404/migrations.py`
- `tests/v404/passkey-lifecycle.php`
- `tests/v404/process.php`
- `tests/v404/security-audit.py`
- `tools/requirements-audit.txt`
- `tools/security-audit.py`
- `tools/static-analysis/.gitignore`
- `tools/static-analysis/composer.json`
- `tools/static-analysis/composer.lock`
- `tools/static-analysis/phpstan.neon`
- `tools/v404-benchmark.php`

### Removed files (0)

None.


Dependencies: root runtime requirements remain PHP >=8.2 and ext-json. Four optional verifier
patches are listed in section C. Isolated PHPStan 2.4.1 and pip-audit 2.10.1 are development-only.
Python runtime/SDK remains standard library. Analyzer dependencies, environments, local logs,
credentials and generated state are excluded from shipped archives. No migration changes.

Final source review includes formatter checks, Git whitespace review, Composer validation,
distribution tests and explicit preservation of user-owned files. No publication command was
run. Required GitHub CI and service acceptance remain real gates, not fabricated local proofs.

## H. Final verdict

**NOT READY FOR RELEASE.**

The implemented candidate can proceed to the postponed isolated server tests and, after
explicit approval, a branch push for actual required GitHub CI. Before a release decision:

1. Historical server gate: the subsequent server report now records supported disposable
   service acceptance. Existing live applications remain excluded from testing.
2. Freeze approved source/documentation and refresh source-bound local evidence before release;
   the post-run report/navigation delta is verified separately and must not be relabeled as
   the earlier full-run fingerprint. Obtain passing required GitHub Actions on the exact
   proposed release commit, including new Windows/security/MariaDB jobs.
3. Assess the unresolved historical passkey enrollment failure explicitly; do not claim it
   fixed. Physical-device reproduction/acceptance is needed for such a claim.
4. Review the documented unavailable hosting/cloud/provider/mobile/long-workload limits and
   approve any final release scope separately. Local fixtures are not provider certification.

The maintainer's instruction is to finish locally and postpone server work. Nothing in this
report authorizes a push, merge, tag, GitHub release, Packagist submission or deployment.
