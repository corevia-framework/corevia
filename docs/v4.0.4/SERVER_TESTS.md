# V4.0.4 custom-server acceptance and FastCGI fix

This report supersedes the postponed-server statements and pre-staging source fingerprint
in [the initial implementation report](REPORT.md). The initial 38-workstream audit and
earlier evidence remain historical records. No published release is changed.

**Server acceptance: PASS.** At receipt collection, publication was pending CI, refreshed
final-source evidence and maintainer review. The maintainer subsequently authorized the
maintenance release with the [documented passkey scope](RELEASE_NOTES.md#known-issue-and-release-scope).
The historical receipts are retained unchanged; required final local/CI gates still apply.

## Scope and verified source

The maintainer supplied an updated private SSH target, recorded only in ignored local
receipts rather than publishing the private LAN address or account identity.
Only `/var/www/corevia/.acceptance` was used for source, test applications, databases,
dependencies, keys and receipts. The supplied account accessed only its designated disposable
MySQL test database; the runner refuses names other than `corevia_ci` or `corevia_test`.
It was not used for any application database. Private
PostgreSQL, MongoDB and MariaDB processes bound loopback addresses only. Existing OS packages,
service configuration, live Nginx/FPM/MySQL and firewall rules were not changed/restarted.
Existing production sites and all other live applications were not accessed.

The final candidate snapshot contains **841 tracked files**. Each file
was checksum-verified before testing and after the final server tests; no tracked source drift
was detected. Source fingerprint:

`3a17d4502cca84d3e202084f79d76c18e50a22ff027acdc43d4e85845584d8cd`

The same fingerprint passed the post-fix complete local acceptance run. This report and its
navigation updates are a subsequent documentation-only delta; they are not relabeled as part
of that fingerprint. Refresh exact commit-bound evidence after the final documentation freeze.
No release-check bypass or CI proof fabrication is performed.

## Actual tested environment

| Component | Actual version/environment |
| --- | --- |
| OS | Ubuntu 24.04.5 LTS |
| Kernel | Linux 7.0.0-44-generic x86_64 GNU/Linux |
| PHP CLI and FPM | 8.2.36 |
| Nginx | nginx version: nginx/1.24.0 (Ubuntu) |
| Node | v22.23.5 |
| SQLite | 3.45.1 |
| MySQL | 8.0.46-0ubuntu0.24.04.6 |
| PostgreSQL | 16.15 (Ubuntu 16.15-0ubuntu0.24.04.1) |
| MongoDB | db version v8.0.34 |
| MariaDB | 10.11.14, extracted privately; not system-installed |

These are the tested versions, not acceptance of every engine/provider version. In particular,
the prepared MariaDB 11.4 CI job still needs its actual GitHub run; local MariaDB acceptance
used 10.11.14. Windows PHP 8.2.12/8.3.35/8.4.28 coverage is reported separately below.

## Final results

| Acceptance group | Result | Actual scope |
| --- | --- | --- |
| Linux core/application plan | **16/16 PASS** | Composer validation, 486-file lint, complete PHP regressions, minimal PHP logging/doctor/process/Request, production/debug HTTP errors, generated signed application, concurrent migrations, SQLite races, cross-runtime/outbound deadlines, cancellation, Python SDK, worker endurance |
| MySQL/PostgreSQL/MongoDB | **7/7 contract commands PASS** | Database adapters, auth storage, identity, provider adapters, distributed contracts, typed data and all V4 service contracts; three setup commands also passed |
| MariaDB | **4/4 contract commands PASS** | Migrations/checksums/rollback/joins/pagination/seeding, typed CRUD/precision/constraints/transactions/CAS, auth storage, outbox recovery; private package extraction/init also passed |
| Real HTTPS production-style scenario | **PASS** | Private Nginx + two FPM pools, verified TLS CA, signed boot, production deploy checks, shared SQL session/revocation, independent worker single claim |
| Linux browser acceptance | **4/4 application suites PASS** | Admin CRUD, v403 regressions, three SQL-auth stacks, real verifier with a virtual WebAuthn authenticator; two dependency/setup commands also passed |
| Fresh Linux Composer project | **PASS** | Local Composer/Git archives, autoload/bootstrap/storage, generated migrations/admin, application tests and actual HTTP login |
| Post-fix full local release suite | **51/51 gates PASS** | All browser/auth/AI/Dart/SDK/install/upgrade/advisory/static-analysis/regression gates selected by the full runner |
| Additional Windows PHP matrix | **2/2 full PHP suites PASS** | PHP 8.2.12 and 8.4.28; full runner uses PHP 8.3.35 |
| Empty FastCGI regression | **3/3 PHP runtimes PASS** | Extension-free GET, HEAD and body-less POST; malformed nonempty lengths and oversized values still rejected |
| Cleanup/source checks | **PASS** | All tracked snapshot hashes unchanged; all selected temporary service listeners stopped |

Counts are grouped commands/scenarios, not an invented total of individual assertions.
Linux plan cumulative command duration: **212.549 seconds**. Post-fix complete
Windows run cumulative gate duration: **1483.005 seconds**. Parallel groups
must not be added together and described as elapsed wall-clock time.

Selected Linux browser details: admin CRUD **459** checks (Bootstrap SQL/Tailwind JSON), v403
regressions **1,261** checks, and SQL authentication across Bootstrap/Tailwind/React.
Typed data acceptance made **93** assertions across SQLite/MySQL/PostgreSQL, plus **62**
across SQLite/MariaDB in the separate MariaDB run. They test duplicate/constraint rejection,
rollback, exact decimal values, nullable/boolean/date/datetime/JSON/UUID fields, invalid update,
pagination/delete outcomes and opt-in conditional writes. Generic CRUD still retains its
documented existing write semantics; no forced revision schema or global locking was added.

### Real Nginx/PHP-FPM scenario

Two independent application/FPM pools used fresh synthetic account data and a private shared
PostgreSQL store/key. HTTPS requests verified the generated CA; verification was not disabled.
The test proved Secure host-only session cookies, shared authenticated session visibility,
cross-pool logout/revocation, denial of private source/config/storage HTTP paths, signed
application boot and production deploy checks. Two workers contended for one queued job:
exactly one completion was observed. All owned Nginx/FPM/PostgreSQL processes were stopped.
This is same-host two-pool evidence, not physical-host/database failover certification.

### Worker/memory observation

The final Linux 60-second in-memory SQLite lifecycle fixture completed
**49,475 jobs** and the same number of cleanups,
with **zero retained allocated-memory growth and zero measured Linux RSS growth after warmup**.
Injected failures were exercised. A separate owned worker was actually killed; its real
database-clock lease expired, a replacement completed one effect, and replacement cleanup ran.
This is a bounded synthetic fixture, not production queue throughput, multi-day memory evidence
or a comparison with other frameworks/hardware. No production SLO is claimed.

## Confirmed framework defect and regression

**Finding:** the unmodified candidate returned HTTP **413 PAYLOAD_TOO_LARGE** for a normal
body-less `GET /auth/session` behind the real Nginx/FPM fixture. Nginx's standard FastCGI
parameters represented missing body length as `CONTENT_LENGTH=""`. `Request::fromGlobals()`
accepted an absent key as zero but rejected that empty parameter before reading input.

**Fix:** `packages/http/src/Request.php` normalizes only the exact empty parameter to zero.
The numeric ASCII validation, configured declared-length limit and actual bounded body read
remain enforced. Whitespace, signs, decimal/exponent syntax, non-ASCII digits and oversized
lengths are still rejected. No authentication, CSRF, cookie, role or origin rule was relaxed.

**Regression:** `tests/v402/request-globals.php` now checks empty FastCGI parameters on GET,
HEAD and POST with a zero-byte budget, alongside malformed/oversized and absent-key cases.
It failed against the old Request implementation and passed after the fix on PHP 8.2/8.3/8.4,
including minimal PHP without ctype. The actual Nginx/FPM scenario then passed on the new
checksum-verified snapshot. The public API shape comparison against actual released v403
also passed without breaking findings. CHANGELOG and proposed release notes record the fix.

This 413 defect is distinct from the historical intermittent passkey enrollment **401**.
Passing virtual WebAuthn on Linux/Windows does not establish that historical issue's root cause
or physical-authenticator acceptance; that investigation remains open.

## Failed attempts retained and explained

No failures were deleted or converted into passes by weakening assertions/timeouts:

1. The first private PostgreSQL instance exceeded the Unix socket pathname limit because
   of the nested test directory. The runner now disables its unused Unix socket and uses
   loopback TCP. This was fixture setup, not a PostgreSQL adapter defect.
2. Initial admin browser attempts could not find the matching Playwright headless shell.
   It was downloaded into a private acceptance cache without changing system Chrome or OS
   packages. The unchanged admin/browser assertions then passed.
3. The first real HTTPS attempts exposed the actual Request defect above. A new source
   snapshot containing the verified fix was created and **all** final server acceptance groups
   were rerun on that fingerprint. Earlier passing data tests were not relabeled as new-source
   evidence.
4. On the final snapshot, the first SQL-auth/virtual-WebAuthn browser launch hit Chrome's
   Unix socket pathname limit under the long private TMPDIR. Only those two suites were
   rechecked under a short private temp directory with unchanged source/assertions. Both
   passed. The initial failed browser receipt and separate successful retry are retained;
   the collected report explicitly records both attempts and which results were superseded.

## Commands and evidence

Private staging orchestration is intentionally kept in ignored local storage. The final
remote run directory is retained in ignored `storage/v404-server-current.json`.

Executed there: `python3 linux-run.py`, `python3 run-services.py --external-mysql`,
`python3 mariadb-private.py`, `python3 web-private.py`, `python3 browser-private.py`,
`python3 browser-short-tmp.py`, `python3 installation-private.py`, and `python3 collect.py`. These runners invoke the repository's
public tests against disposable resources. They never send SMTP mail or perform real-provider
OAuth consent. The MySQL credential file was read privately on the server and never retrieved.

The complete local command was:

```sh
python tools/v4-acceptance.py --output=storage/v404-post-staging-acceptance --browser --auth-ui --mobile --ai-ui --passkeys --worker-endurance --soak-seconds=60 --security-audit
```

Sanitized receipts are local in `storage/v404-20261226T180430Z-7f96a680/collected-report.json`.
Full post-fix local gate evidence is `storage/v404-post-staging-acceptance/report.json`.
PHP runtime receipts are `storage/v404-audit/post-staging-php-matrix.json`.
These files, raw private logs, test credentials, keys, vendors, browsers and generated data are
excluded from Git/distribution. Source fingerprint checks found no drift. The final report
collector found **no remaining selected test-service listeners**. Prior acceptance receipts
and existing server service configurations were preserved.
After verifying the owned processes were stopped, **10
owned synthetic database data directories** were removed to reclaim disk space. Logs,
receipts, private dependency caches and the actual MySQL credentials/configuration were
retained. Cleanup was restricted to the two explicitly named acceptance run directories;
neither the source snapshots nor any system/live database directory was removed.

## Remaining release gates

### Workstream updates to the initial 38-point matrix

| Workstreams | Updated status/evidence |
| --- | --- |
| 3.1 passkeys | **IMPROVED**: Linux virtual authenticator passes; historical intermittent 401 and physical-device acceptance remain unresolved/deferred |
| 3.3–3.6 HTTP/security/error boundaries | **FIXED/PASS** in the tested scope: real FastCGI body-less-request defect fixed; actual production-style HTTPS and negative checks pass |
| 4.3 database engines | **PASS** for the exact SQLite/MySQL/MariaDB/PostgreSQL/MongoDB versions above |
| 4.4 migrations | **PASS** tested real-engine migration/checksum/rollback contracts plus concurrent SQLite runners; not a claim of every failure mode on every engine |
| 4.5 hosting | **IMPROVED**: actual private VPS Nginx/FPM HTTPS accepted; commercial shared hosting/LiteSpeed/subdirectories remain deferred |
| 4.7 queues, 4.9 processes, 4.10 memory | **PASS/IMPROVED**: Linux deadlines/cancellation, SQL service contracts, real killed-worker recovery, bounded zero-growth observation |
| 4.12 modules, 4.14 build integrity | **PASS**: generated/signed boot and actual two-pool deployment tests |
| 4.15 installs/upgrades | **PASS** available scope: fresh Linux Composer project plus post-fix local historical upgrades |
| 5.3 admin, 5.4 SDKs | **PASS** selected Linux admin/browser and Python tests; local full runner retains JS/Dart coverage; physical mobile limits unchanged |
| 6.1 CI | **BLOCKED** pending approval to push and actual required Actions on the final commit |
| 6.5 compatibility | **PASS** API shapes and selected fixtures; no schema/mandatory dependency change |
| 6.6 staging apps | **IMPROVED** actual private service-backed/TLS pools; no existing production business application was copied or tested |
| 6.7 documentation | **IMPROVED** current server receipts, confirmed defect, reruns and remaining gates documented |

Other matrix rows retain their stated tested scope; no unavailable provider is promoted to
PASS by these server results. Since the initial file inventory, the additional framework
change is `packages/http/src/Request.php`, its regression is
`tests/v402/request-globals.php`, and this `SERVER_TESTS.md` is added. CHANGELOG/proposed notes
and report navigation are updated. Test orchestration/credentials/data remain ignored; no
schema, mandatory runtime dependency, main branch, release tag or public API is changed.

### Publication decision

- Required GitHub Actions on the actual final release commit, including the prepared Windows,
  security and MariaDB 11.4 jobs. Publication is authorized only after these gates pass.
- Freeze/review final documentation and refresh exact source/commit-bound release evidence;
  report-only follow-up changes are disclosed, not silently rehashed into previous receipts.
- Explicit assessment of the unresolved historical passkey enrollment 401. Do not advertise
  it as fixed; physical authenticator/provider acceptance remains separate.
- Previously documented unavailable commercial shared-hosting/LiteSpeed, AWS/Azure, real OIDC,
  Docker, other native mobile, long workloads and independent audit targets remain deferred.
  A private VPS test does not certify those providers or every server configuration.

**At the time of this server-testing receipt, no main merge, Git push, release tag or GitHub
release had been performed.** Subsequent GitHub publication is separately authorized; this
receipt never authorizes Packagist publication, production deployments, live-site changes
or additional SMTP email.
