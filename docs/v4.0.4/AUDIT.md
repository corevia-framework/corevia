# V4.0.4 stabilization audit and implementation checklist

Status: initial audit retained for history. Local implementation/verification results and
all 38 final classifications are in [REPORT.md](REPORT.md): **51/51 local acceptance gates
passed; NOT READY FOR RELEASE** pending the documented release gates.
Subsequent real server acceptance and the additional FastCGI fix are recorded in
[SERVER_TESTS.md](SERVER_TESTS.md); its results supersede the initial server deferrals below.

Baseline: released `v4.0.3`, commit `2ae6701a7728ea0560c560ab5fb4e0ae3860c7a6`.
Development branch: `release/v4.0.4`, isolated from the existing application checkout.
The original checkout contains application-owned untracked auth files and is not modified.
No production application, database, remote branch, release or tag is changed.

This checklist covers every numbered workstream in the maintainer's specification.
Existing implementation is not equivalent to complete new acceptance. Initial classifications
below describe the source audit; targeted verification and the final acceptance report remain
separate. Existing suites are retained. No runtime dependency, public interface or schema
rewrite is planned. Security-required minimum dependency changes are documented explicitly.

## Baseline evidence

The unchanged release source passed all **26** gates in `tools/v4-acceptance.py` with
`source_unchanged=true`. Private logs and the source fingerprint are under
`storage/v404-baseline/report.json`. This includes PHP lint (477 files), the framework
regressions, archive/Composer installation, upgrade fixtures, concurrency, process/HTTP
budgets, architecture, JS/Python SDKs, 454 admin CRUD checks without a browser, errors,
generators, queue supervision and Bootstrap/Tailwind installation.

Additional baseline: the real WebAuthn verifier passed with a Chrome virtual authenticator
on JSON and SQLite. This does not reproduce or explain the historical intermittent 401.
The default Playwright browser was unavailable; the installed Chrome executable was used.

PHP 8.3.35 on Windows: 180 in-process boot/dispatch/shutdown samples, p50 0.2109 ms,
p95 0.2641 ms, p99 0.2901 ms, peak allocated memory 4,194,304 bytes. This is not HTTP
throughput. A separate ten-second SQLite worker lifecycle baseline completed 8,175 jobs
with 8,175 cleanups and zero allocated growth after warmup; Linux RSS was not measured.
Private measurement files: `storage/v404-audit/v403-*-baseline.json`.

Fresh online dependency audit: tools and the three frontend lockfiles reported zero
advisories. The optional WebAuthn lock had 22 advisories across four packages; the root
Composer lock contains no third-party packages (Composer's empty audit exits nonzero).
These are dependency findings, not claims that each advisory is exploitable through Corevia.
The lock is being patched without disabling advisory blocking.

## Workstream matrix

| ID | Priority / workstream | Initial classification | Existing evidence / next acceptance |
| --- | --- | --- | --- |
| 3.1 | P0 passkey enrollment | Requires additional investigation | `Passkeys`, `WebAuthnVerifier`, browser/storage tests; add state/expiry/overlap diagnostics. Historical intermittent 401 remains unexplained. |
| 3.2 | P0 authentication/authorization | Implemented but requires improvement | `AuthService`, `Gate`, `MfaService`, recovery/admin tests; repeat negative authority checks on final source. |
| 3.3 | P0 API security | Implemented but requires improvement | `ApiTokens`, `ApiBoundary`, `ResourceController`, API/admin CRUD tests; failed logging sink reproduced. |
| 3.4 | P0 sessions/cookies | Already implemented and verified | Existing auth/origin tests; new lifecycle tests cover rotation, expiry, revocation and origin denial. Reverify final matrix. |
| 3.5 | P0 input/injection | Already implemented and verified | Prepared `SqlConnection`, `DataModel`, `FormRequest`, resource/error tests; retain parameterization and escaped views. |
| 3.6 | P0 production errors | Bug identified | Existing private error pages; Router/API logging failure can replace the expected 500 response. Targeted regression/fix in progress. |
| 3.7 | P0 sensitive files | Already implemented and verified | Archive exclusions, public front controller allowlist, root/split package HTTP denial tests. Hosting-specific acceptance remains separate. |
| 3.8 | P0 proxy/HTTPS | Already implemented and verified | `TrustedProxy`, `WebOrigin`, v403 origin regressions. Actual Cloudflare topology remains unverified. |
| 3.9 | P0 dependencies | Bug identified | Four advisory-affected optional dependencies. Patch lock/minimum and add repeatable lockfile audit gates. |
| 4.1 | P1 doctor | Implemented but requires improvement | `AuthDiagnostics`, hosting/deploy inspectors and Console; evaluate actionable severity output without breaking existing JSON. |
| 4.2 | P1 CRUD reliability | Implemented but requires improvement | `DataModel`, typed validation, transactions, admin CRUD; evaluate generated-resource stale writes and duplicate constraints. |
| 4.3 | P1 database engines | Requires additional investigation | SQLite baseline passed. Existing MySQL/PostgreSQL service harness; new candidate and separate MariaDB acceptance pending disposable services. |
| 4.4 | P1 migrations | Already implemented and verified | `MigrationRunner` checksums, advisory locks, failed MySQL DDL repair markers; SQLite rollback tests passed. Real service reruns pending. |
| 4.5 | P1 shared hosting | Requires additional investigation | `HostingPreset`, PHP-only shared bundle passed local HTTP fixture. Real Apache/LiteSpeed, restricted hosting and subdirectories require additional checks. |
| 4.6 | P1 environment | Implemented but requires improvement | `ConfigRepository`, explicit environment overlays, validated APP_URL; `.env` is deliberately not loaded automatically. Document precedence precisely. |
| 4.7 | P1 queues | Already implemented and verified | `JobWorker`, `SqlCoordinator`, leases/fencing/retry/cancel, queue regressions; baseline soak recorded. Final crash/endurance rerun pending. |
| 4.8 | P1 workflows | Already implemented and verified | Existing flow validation, branching, persistent state/compatibility tests; final stress/recovery comparison pending. |
| 4.9 | P1 PHP/Python | Already implemented and verified | `ProcessTransport`, cross-runtime budgets, outbound deadline tests passed. Restricted process execution and Linux rerun pending. |
| 4.10 | P1 memory/resources | Requires additional investigation | Bounded worker baseline has zero retained allocated growth; broader request/process/connection workloads still require measurement. |
| 4.11 | P1 performance | Implemented but requires improvement | Existing benchmark harness and boot/worker baselines; final comparable results and broader workload limits pending. |
| 4.12 | P1 modules | Already implemented and verified | `GeneratedModules`, explicit manifest, composition/architecture tests; generated module compile/runtime parity needs dedicated acceptance. |
| 4.13 | P1 diagnostics/logging | Bug identified | `JsonLogger` does not redact cookie/session/recovery context consistently; recursive contexts and sink failure regressions added. |
| 4.14 | P1 build integrity | Already implemented and verified | `ApplicationArtifact`, source/manifest/signature/path verification and artifact boot tests; new generated-app parity checks pending. |
| 4.15 | P1 install/upgrades | Implemented but requires improvement | Fresh Composer/archive and old upgrade suites passed; add v4.0.3 source baseline and test customized v402/v403 candidates. |
| 5.1 | P2 CLI consistency | Missing | `--help` exists; conventional `--version` is missing. Other commands already registered in `CommandCatalog`. |
| 5.2 | P2 generator safety | Already implemented and verified | `ScaffoldPlan`, MVC/admin generators, ownership/collision/rollback tests; final source formatting and regression runs pending. |
| 5.3 | P2 admin accessibility | Already implemented and verified | Existing mobile keyboard/focus/forms/confirmations/themes; final browser/a11y checks pending, no redesign. |
| 5.4 | P2 SDKs | Already implemented and verified | JS/Python baseline gates passed; Dart is retained but not part of the initial 26-gate run. Final Dart validation pending. |
| 5.5 | P2 documentation | Implemented but requires improvement | Existing guides preserved; current passkey dependency instructions need the patched minimum and new testing limits. |
| 5.6 | P2 deployment docs | Implemented but requires improvement | Existing shared/VPS/cloud recipes; clarify LiteSpeed/proxy/environment and verified versus unverified configurations. |
| 5.7 | P2 upgrade guide | Missing | Prepare v404-specific backups, patch minimum, custom-file preservation, build/cache regeneration and rollback guidance. |
| 6.1 | P3 CI | Implemented but requires improvement | Existing PHP82/83/84 Linux, auth, DB and Dart jobs retained; add Windows/advisory/new regression gates and MariaDB where practical. |
| 6.2 | P3 static analysis | Requires additional investigation | Existing lint, architecture checks and AST-safe formatter; evaluate focused development-only PHPStan without mass rewrites. |
| 6.3 | P3 coverage | Implemented but requires improvement | Existing behavioral suites retained; new logging and passkey lifecycle regressions added, additional confirmed-defect tests pending. |
| 6.4 | P3 release checks | Implemented but requires improvement | `V4ReleaseReadiness` enforces exact source/CI evidence; non-Git distribution diagnostics need explicit applicability handling. |
| 6.5 | P3 backwards compatibility | Already implemented and verified | Baseline public interfaces/state/custom files preserved; repeat against final candidate, document the security version floor exception. |
| 6.6 | P3 staging apps | Requires additional investigation | Existing generated app fixtures cover several profiles; assemble six explicit candidate acceptance scenarios. Live sites are excluded. |
| 6.7 | P3 release documentation | Missing | Prepare final changelog, release/upgrade/security/compatibility/performance/test reports after measured verification. |

## Confirmed defects and verification

- Synthetic context fields for cookies, session IDs and recovery codes are logged in plaintext
  by the original release. The new logging regression fails against that behavior.
- A logger throwing inside Router/API exception handling escapes instead of preserving the
  original generic 500. A correctly booted original-release fixture reproduces this.
- The optional locked verifier/dependencies have current advisory findings. Four exact patch
  upgrades are selected: WebAuthn 5.3.17 to 5.3.20; CBOR 3.4.2 to 3.4.3; PKI 1.6.3 to
  1.6.5; Symfony Serializer 7.4.25 to 7.4.27. No package is added or removed.

Private before/after evidence is retained under `storage/v404-audit/`. Public source tests
use synthetic values, not user credentials. No cryptographic primitive is reimplemented.

## Passkey investigation limits

Expected expiry/replay/overlapping-ceremony denials are distinct from the unexplained
historical sequential browser failure. One active ceremony per session is retained; a
new start supersedes the previous challenge and attempted verification consumes it.
No bypass, alternate origin, weakened verification or automatic retry is introduced.
New optional diagnostics record fixed ceremony/stage labels and sanitized exception type
only. They exclude challenges, credentials, user/session IDs, tokens, input and exception
messages. Existing applications opt in by supplying their logger; new starter routes wire
the application logger. Previously generated application files are not overwritten.

The intermittent historical 401 remains an open investigation and explicit release-risk
assessment. Passing a rerun alone is not a root-cause fix.

## Release boundaries

Final required CI cannot be claimed before an approved push. No existing release evidence
is copied to mark new candidate sources as verified. Third-party providers, physical
passkeys, commercial hosting/cloud platforms and unavailable databases remain unverified
until tested in disposable environments. Bestigious and Fire Infinity Solutions require
authorized isolated source/staging copies; their live sites are never upgraded or tested.
The remaining implementation/acceptance work is tracked above and must not be described
as a completed v4.0.4 release.
