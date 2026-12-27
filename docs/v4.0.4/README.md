# V4.0.4 operator and verification guide

Local stabilization and available verification are complete: **51/51 post-staging acceptance gates pass**.
Release publication is gated by fresh source-matched local acceptance and successful required
CI on the release commit. See the
[latest server and FastCGI-fix report](SERVER_TESTS.md),
[initial implementation/testing report](REPORT.md) and [initial 38-workstream audit](AUDIT.md).

The implementation addresses confirmed diagnostic privacy/failure defects, strengthens
signed source discovery, patches advisory-affected optional dependencies, improves doctor,
preserves custom CLI commands, fixes Windows PHP launch paths and strengthens passkey investigation.
Existing architecture, modules, CLI, CVP protocols, SDKs, admin themes and user-owned
files are retained. No schema or mandatory runtime dependency is added.

## Local checks

These contributor checks run from the framework Git checkout. The optional static-analysis
project is deliberately excluded from installed application archives.

```sh
php tests/v404/logging.php
php tests/v404/passkey-lifecycle.php
php tests/v404/doctor.php
php tests/v404/cli.php
php tests/v404/process.php
php tests/v404/data.php
python tests/v404/migrations.py
python tests/v404/application.py
python tests/v404/security-audit.py
python tools/security-audit.py --output=storage/my-new-security-audit
python -m pip install -r tools/requirements-audit.txt
python -m pip_audit -r tools/requirements-format.txt -r tools/requirements-audit.txt --format=json --strict
composer install --working-dir=tools/static-analysis --no-scripts --no-plugins
php tools/static-analysis/vendor/bin/phpstan analyse --configuration=tools/static-analysis/phpstan.neon --no-progress
```

Audit output directories must be new and inside private `storage/`. The advisory runner
needs development PHP/Composer/Node/npm and registry access, but does not install or
upgrade packages. Network failures and malformed audit reports fail the gate. The empty
root lock is explicitly not applicable; the optional WebAuthn, development analyzer and four npm locks are
audited online. Advisory results are time-dependent and must be refreshed before release.

The existing full local acceptance runner now supports `--security-audit`. Existing
source/index binding still applies; stage intended changes in an isolated development
checkout before running archive-based acceptance. Neither staging nor passing local
tests grants publication approval or substitutes for commit-bound GitHub CI.

## Diagnostic changes

`JsonLogger` keeps the same constructor and `Logger` interface. Credential-bearing
context fields are redacted. Contexts are limited to 16 levels, 256 entries per array
and 1,024 entries overall; objects/resources are opaque and non-finite numbers are
represented safely. Messages/string values are capped at 8,192 bytes with a truncation
marker. Invalid UTF-8 is substituted so an invalid diagnostic does not prevent a JSON
line. Request IDs, trace IDs, safe error codes and numeric metrics remain available.
Do not put secrets in free-text messages or arbitrary field names; this is not a general
content classifier. Keep log storage private and configure rotation/retention separately.

Explicit file-write failures still throw from `JsonLogger` itself. The HTTP/API, kernel/module
failure/cleanup and event-listener boundaries preserve their original error behavior
when a diagnostic sink throws. This does not convert a failed operation into success.

## Optional passkeys

Only applications enabling passkeys need the optional verifier. Versions below stable
5.3.18 are refused as a security correction. Existing deployments need to update and
audit their own optional dependency lock; this repository's development lock does not
upgrade an installed application's vendor directory.

```sh
composer require 'web-auth/webauthn-lib:~5.3.18'
composer audit --locked
```

For an existing custom composition, opt into redacted diagnostics without changing the
clock argument or your verifier:

```php
$passkeys = new \Corevia\Auth\Passkeys(
    $store,
    $auth,
    new \Corevia\Auth\WebAuthnVerifier($auth->origin),
    logger: $app->logger
);
```

New auth starter routes wire this optional logger. Existing application routes are
never overwritten. Diagnostics include only a fixed ceremony/stage and sanitized
exception type, without exception messages, challenges, credentials, sessions or users.
Diagnostic failure cannot change an authentication decision. Browser fixture logs are
private. Keep verbose third-party verifier logging disabled.

One active ceremony per session and exact origin/RP/user verification remain required.
Expiry, replay and overlapping starts are expected denial cases. They do not explain
the historical sequential enrollment 401; that investigation remains open.

## Remaining release work

See the [upgrade guide](UPGRADE.md) and [deployment/concurrency guidance](DEPLOYMENT.md).
Implementation and original measurements are in [REPORT.md](REPORT.md); the subsequent
real Linux/database/HTTPS acceptance and post-fix full run are in [SERVER_TESTS.md](SERVER_TESTS.md).
The frozen run passed with unchanged source; the subsequent report/navigation-only delta
is verified separately, and final commit-bound evidence must be refreshed before release.
Real MySQL/PostgreSQL/MongoDB/MariaDB, Linux and isolated Nginx/FPM HTTPS checks now pass
for the documented versions. Other unavailable environments remain unverified.
The maintainer authorized GitHub publication with the disclosed optional-feature limits;
local/CI integrity checks must still pass on the final commit. See the
[known-issue assessment](RELEASE_NOTES.md#known-issue-and-release-scope) and
[GitHub Actions](https://github.com/corevia-framework/corevia/actions).
Historical receipts retain their original fingerprints/verdicts. Packagist publication and
production application deployment are separate from this GitHub release.
