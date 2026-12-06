# Corevia v4.0.3 implementation report

This report records the initial stabilization implementation and its historical local
evidence. Native admin CRUD and source formatting were added afterward; see
[admin CRUD](ADMIN_CRUD_REPORT.md), [formatting](FORMATTING.md) and the final
[release notes](RELEASE_NOTES.md). Final publication is gated on source-bound local
acceptance and successful GitHub CI for the actual release commit. Earlier candidate
measurements below do not substitute for that final verification.

## 1. Audit and scope

The complete locked request was read before implementation; its SHA256 and the baseline
commit are in [AUDIT.md](AUDIT.md). The untouched v4.0.2 baseline passed 41/41 local
acceptance gates with an unchanged source fingerprint. The original checkout's unrelated
untracked application files and existing v4.0.2 stage were preserved. Work is on the
isolated release/v4.0.3 worktree.

Nine PHP packages, explicit modules/actions/flows, generators/installers, routing/views,
auth/admin, migrations/adapters, workers and JS/Python/Dart SDKs were reviewed. Existing
architecture and safety controls were retained wherever verified. This is a focused
stabilization patch, not a complete independent penetration test or line-by-line formal
proof of the repository.

## 2. Confirmed defects and root causes

| Finding | Root cause | Resolution |
| --- | --- | --- |
| CV-402-001 local admin 419 | Auth default and serve/browser host/port differ; child did not inherit an appropriate unset APP_URL | Derive from trusted bind input when unset, export to child, preserve explicit origins and require their exact browser use |
| Incorrect CSRF recovery link | Shared middleware always linked /login | Admin paths link /admin/login |
| Invalid origin configuration | URL parser did not reject port zero and invalid bracketed IP | Shared strict canonical origin validation and doctor checks |
| Missing admin operator commands | Only installer/status and auth role tools existed | Five account commands on existing storage/Gate contracts |
| Empty route handlers / missing lazy URL | Wrapped handler metadata unset; url lookup did not load generated declarations | Safe original handler labels and lazy named lookup without constructing controllers |
| Generated route group contamination | Lazy registration inherited the caller's active group context | Clear/restore group context around generated registration |
| Scaffold preflight file adoption | Null-coalescing assignment replaced the initial absent-file snapshot on a later planning call | Preserve the first snapshot with array_key_exists |
| Memory flow/key collision | Colon concatenation conflated different tuples | Length-delimited hashed tuple; persistent formats unchanged |
| Anonymous exception path disclosure | Raw anonymous exception class strings include source paths | Existing sanitized ExceptionIdentity in flow/module logs |
| Cancellation reported without persisted cancel | Worker treated any JobCancelled as acknowledged | Mark actual acknowledgements; ordinary throws follow fenced failure handling |
| Missing safe job failure reason | Failed jobs stored lifecycle only | Optional fenced diagnostic port using existing result field |
| Missing released upgrade baseline | Artifacts recognized V3/4.0.0/4.0.1 but omitted 4.0.2 | Immutable tag baseline and real installed-admin preservation fixture |
| Stale release metadata | Build/test version literals and conflicting README statements | Read central PHP version for builds/tests; update current candidate docs, retain history |

Private reproductions and baseline logs remain under ignored storage, outside distributions.

## 3. Implemented behavior and phase completion

1. Audit: baseline, checklist and reproducible findings completed before implementation.
2. Authentication: strict configured origins, bind-derived child origin, proxy allowlists,
   cookie/CSRF/debug boundary verification, doctor and corrected recovery links implemented.
3. CLI accounts: create/list/status/reset-password/unlock implemented with private input,
   duplicate prevention, existing password policy, versioned session revocation and MFA preservation.
4. UI: existing responsive designs/themes/layouts retained; local progressive mobile menu,
   destructive dialog, keyboard/focus behavior, empty states, validation and pagination refined.
5. CLI: catalog/help descriptions improved; handler metadata, private noninteractive setup,
   invalid argument checks and existing no-overwrite/recovery contracts verified.
6. Installation/data/modules: initial snapshot race fixed; existing duplicate/path/ownership,
   migration failure/transaction and rollback protections retained. v4.0.2 baseline added.
7. Jobs/flows: tuple collision and cancellation consistency fixed; safe failure inspection added;
   existing lease fencing, bounded retry, cancellation and killed-worker recovery tests retained.
8. Security: confirmed path-bearing log identities fixed; strict origin/proxy handling and
   recovery protections tested. Existing tenant/Gate/prepared SQL/XSS/AI tool boundaries retained.
9. SDK/frontend: no major rewrite or stack addition; nested layout regression added and
   existing JS/Python/Dart/native HTTP compatibility suites retained.
10. Documentation: operator/CLI/config/origin/proxy, upgrade, changelog and release notes updated.
11. Testing: native and real CLI/HTTP/browser regressions added to the full acceptance plan.
12. Release preparation: final diff/dependency/secret review and source-bound acceptance
    required; execution evidence is separate from GitHub CI. Stop before remote actions.

## 4. CLI additions and changes

New commands: admin:user:create, admin:user:list, admin:user:status,
admin:user:reset-password, admin:user:unlock. See the [exact command/input guide](README.md).

Create/reset accept hidden interactive input or bounded JSON via --credentials-stdin /
--credentials-file, never password argv. Create requires explicit --roles. Listing supports
--page/--per-page/--search. Reset/unlock require an existing admin member, preserve MFA/access
policy, revoke sessions and refuse deletion-pending identities. Unlock clears the email
throttle only when supported; shared IP limits remain.

Modified existing commands: serve prints/exports its child origin; doctor diagnoses
authentication/proxy configuration read-only; route:list has handler labels; help has
actionable descriptions/usages; test runs the new native regressions. Installer private
input is shared without changing its existing first-account policy or owned receipts.
Database failures produce redacted guidance and never implicitly create missing tables.

## 5. Changed files

[FILES.md](FILES.md) lists every changed tracked file and its purpose. No root third-party
runtime requirement, package name/type, SQL schema, SDK metadata or protocol version changed.
New optional interfaces do not require existing adapters to implement new methods.

## 6. Security review

- CSRF remains required; mismatched origins stay rejected and no request Host is trusted.
- Cookie path/domain/HttpOnly/SameSite/Secure flags and production HTTPS enforcement tested.
- Opt-in proxy lists are validated/bounded; right-side client selection and debug denial
  prevent forwarding headers from becoming an authority/debug bypass.
- Recovery preserves MFA and roles, uses existing bcrypt/CAS/version revocation, and avoids
  accidental promotion, duplicate overwrites, public secrets or globally cleared limits.
- Scaffold ownership snapshots prevent adopting externally created user files.
- Job diagnostics omit raw exception messages, inputs, owner keys and source paths.
- Existing Gate/tenant/prepared-query/escaped-template/path/private-file/tool approval tests
  remain part of regression. Application-specific permissions still require app-level tests.

No independent security certification, arbitrary-code OS sandbox or compliance claim is made.

## 7. Tests added and preserved

| Area | New regression |
| --- | --- |
| Origin/session/proxy | tests/v403/origin.php: 43 checks for canonical origins, bind inputs, cookie flags, referer/CSRF failures and proxy/debug boundaries |
| Admin identity recovery | tests/v403/accounts.php: actual JSON and SQLite stores, bcrypt, duplicates, roles, MFA/session recovery, email/IP limits and lifecycle guards |
| Routing/scaffolding/flows/jobs/views | tests/v403/reliability.php: 34 checks for races, collisions, lazy group context, handler labels, diagnostics/fences/cancellation, failed migrations and nested escaping |
| Real CLI/HTTP | tests/v403/regressions.py: two disposable apps, unset-APP_URL serve, installer replay, invalid options/private input, create/list/status/unlock/reset, role denial, session revocation/logout |
| Browser | tests/v403/admin-browser.cjs: both stacks, mobile/focus/Escape, real Cancel/Delete effects, empty state, XSS name escaping, custom theme/topnav and CSP errors |
| Real source upgrades | tests/v402/upgrades.py: adds actual v4.0.2 tag, installed identity/roles/receipt/custom admin page |
| Versioned distributions | tools/release_version.py and existing Composer/package tests read the central PHP version, rather than another hardcoded release |

The prior valid tests were retained. One existing browser assertion was updated to require
both the new human validation copy and the unchanged machine error code. New negative
HTTP cases respect existing router 403 vs CSRF 419 vs credential 401 semantics.

## 8. Execution evidence and counts

Untouched baseline: 41 passed, 0 failed local gates. Focused updated PHP lint, the complete
native PHP suite, source upgrades and architecture checks passed. The first real browser
run passed both app fixtures with 1,243 assertions (including per-file archive safety
assertions; this is not 1,243 separate test scenarios). Origin/account/legacy auth/error
checks passed on PHP 8.2, 8.3 and 8.4 before the final suite.

Final acceptance command:

~~~sh
python tools/v4-acceptance.py --output=storage/v403-final-20261205 --browser --auth-ui --mobile --ai-ui --passkeys --worker-endurance --soak-seconds=30
~~~

The updated plan contains 42 required local gates. The authoritative pass/fail counts,
runtimes, exact source fingerprint, unchanged-source result and individual logs are
written to ignored storage/v403-final-20261205/report.json after execution. Additional
PHP matrix evidence is storage/v403-php-matrix.json. These local files deliberately
are not public distribution artifacts. The final task response must state actual
results, including any failed gates; a prepared test plan is not a pass.

GitHub CI has not run on this unpublished candidate. The existing v4.0.2 CI result
cannot satisfy that gate. release:check must remain incomplete without matching new CI
evidence; do not manufacture a receipt.

## 9. Compatibility

PHP >=8.2, Composer project identity, nine modular packages, CLI/MVC/CRUD/admin features,
CVP/1 and CVP/2, unchanged language SDK versions and existing public queue/workflow
contracts remain. SDK/contract/architecture/fresh installation and real source-tag
upgrade regressions cover this scope; no claim is made for every external custom adapter.

Optional LoginRecoveryStore and FailureReportingQueue capabilities leave old adapters
valid. Persistent JSON/SQL flow keys and legacy fingerprints remain unchanged. The admin
progressive script is app-owned for new installs; existing custom layouts need a deliberate
merge, and are never overwritten. No breaking database migration is introduced.

## 10. Limitations and release blockers

- GitHub CI on the approved release commit is a publication gate and cannot run until an
  approved push. This task explicitly forbids that push.
- Live disposable MySQL/PostgreSQL/MongoDB are unavailable locally: no configured test
  variables, no reachable loopback listeners or installed service CLIs/daemon. PHP has
  mysql/sqlite drivers; a driver alone is not a passing service test. SQLite is exercised.
  The existing real-service GitHub job remains configured.
- External OIDC/SMTP, cloud/shared hosting, Docker, physical passkeys/mobile and independent
  human accessibility/security acceptance are not repeated or certified by local fixtures.
- Hidden interactive terminal code reuses the existing platform mechanism; automated tests
  exercise private stdin/file and non-TTY refusal, not a human entering secrets on every OS.
- Identity/admin metadata updates are individually transactional/CAS and locked, not a
  cross-store distributed transaction. Operator inspection is necessary after partial failure.
- A valid but wrong APP_URL cannot safely be inferred from a browser Host; it requires
  correction using doctor/serve guidance. Proxies require explicit ingress/trust policy.
- Worker handlers retain cooperative cancellation and application idempotency obligations;
  bounded endurance/crash tests do not establish exactly-once effects or long-term SLOs.
- Application-owned customized views must deliberately merge new progressive enhancements.

Unverified environments are documented, not silently counted as passed or removed from CI.

## 11. Upgrade

Follow [UPGRADE.md](UPGRADE.md): consistent backup, isolated staged output, immutable runtime
baseline, retain keys/configuration/storage/custom templates, test, and switch only after
approval. Never use create-project over an existing app or rerun the installer as password
recovery. No live application was modified in this task.

## 12. Changelog and release notes

The complete actual-change entry is at the top of ../../CHANGELOG.md.
[RELEASE_NOTES.md](RELEASE_NOTES.md) contains proposed professional notes. Neither is a
claim of publication.

## 13. Suggested commit

fix: stabilize v4.0.3 auth setup, admin recovery and runtime reliability

## 14. Readiness

NOT READY for public release until final local acceptance is successful and GitHub CI
passes on the approved release commit. Successful local acceptance makes the implementation
ready for maintainer review/approved push; tagging/publication still requires approval
and exact-commit CI evidence. No push, tag, release, registry change or deployment performed.

Future work is limited to discoveries outside this patch: actual provider/hosting/device
acceptance, multi-hour workloads, custom adapter contract certification and larger SDK/
starter ecosystem enhancements. No CRM/ERP/CMS, new UI stack or V5 work is included.

## Additional confirmed privacy findings

Final diff review reproduced path-bearing anonymous exception identities in Kernel and
LocalEventBus logs and raw module registration exception messages in the sample public
/health response. Lifecycle/event logging now uses existing safe identity helpers.
ModuleRegistry::publicHealth preserves status/phase/error shape with generic public
error text; health() retains trusted operator diagnostics. The actual sample route uses
the safe projection. tests/v403/privacy.php adds ten checks, and the real HTTP fixture
also verifies a deliberately failing disposable module cannot expose its message.
