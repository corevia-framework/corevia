# Upgrade to Corevia v4.0.2

This is an unpublished candidate. Back up matching code, configuration, signing/encryption
keys, private storage and external databases before changing an existing installation.
Test in a separate copy. No Composer hook changes schemas or creates an administrator.

## Compatibility

Existing modules, routes, linear flows, WorkQueue implementations, CVP/1 and CVP/2
remain supported. Existing linear flow fingerprints are unchanged. New branching
flows include their graph and predicate source/version in the fingerprint; changing
these requires a deliberate new flow version. Do not resume old branches against
changed predicates. Cancellation is cooperative, with at-least-once job delivery.
Keep application idempotency at the side-effect boundary.

Framework metadata becomes 4.0.2; unchanged SDKs keep independent versions. New
resource envelopes apply only to generated resource routes, never existing CVP routes.
Explicit module registration remains supported alongside the generated manifest.
No application model is automatically converted to the new data mapper.

## Staged upgrade

For verified official V3, V4.0.0 or V4.0.1 source trees, use the existing staged tool:

~~~sh
python tools/v4-package.py --output=storage/v402-package
php corevia app:upgrade --from=/path/to/old-app --output=/path/to/new-app --runtime-path=storage/v402-package/runtime --offline --dry-run
php corevia app:upgrade --from=/path/to/old-app --output=/path/to/new-app --runtime-path=storage/v402-package/runtime --offline
~~~

Build from the intended staged Git index. Choose new output directories. The original
application remains the rollback copy. Customized framework/vendor sources are refused;
review those manually. App-owned routes, views, config, dependencies and private data
are preserved. Recompile destination-bound config artifacts; never reuse an old cache.
Re-run application tests and restart workers after switching traffic.

Root Composer projects embed framework files: they are not an updatable runtime
library dependency. Do not run Composer update expecting embedded packages to change.
Use the staged upgrade or review a source diff in a backed-up application copy.

## Opt-in application generation

Use the [development guide](application-development.md) for all individual generators.
Generation refuses collisions and customization overwrites. Review dry runs first.
Migrations are explicitly executed with migrate; the sole exception is admin:install,
which performs only its required migrations in that explicit installation context.
DDL rollback is driver-dependent; MySQL DDL is not a transactional backup.

Admin installation uses a separate metadata/auth connection where necessary. Existing
SQL connection credentials and existing auth configuration are preserved. Metadata
and identity stores do not form a distributed transaction. An interrupted installation
has a private stage receipt; follow [admin recovery](admin.md) before retrying.
Never delete that receipt or existing tables merely to bypass ownership checks.

Generated CRUD needs the selected PDO driver and a declared writable schema. A fresh
local app can use SQLite. NoSQL adapters remain available, but generated SQL migrations
and data models are not automatically translated into document queries.

Production resource routes require configured authentication and explicit permissions.
The no-auth loopback development allowance is for isolated local work. Application
tenant authority must come from verified server context, never submitted owner fields.

## Verification before deployment

~~~sh
composer validate --strict
composer lint
composer test
php corevia doctor
php corevia route:list
php corevia test:app
php corevia admin:status
php corevia release:check
~~~

Admin commands apply only when installed. release:check deliberately requires matching
local evidence and GitHub CI on the actual release commit. A local no-push candidate
cannot satisfy that publication gate. See [the implementation report](REPORT.md) for
executed checks and [optional validation](../v4/optional-validation.md) for unavailable
provider/hosting/device checks. Restore matching code and data together on rollback.

## Optional WebAuthn security minimum

If the application enables the WebAuthnVerifier bridge, upgrade its optional dependency
to stable 5.3.13 or newer within the supported 5.3 branch before deploying this patch:

~~~sh
composer require 'web-auth/webauthn-lib:~5.3.13'
composer audit --locked
~~~

The v4.0.2 bridge rejects older vulnerable and prerelease versions. The isolated
acceptance lock now uses web-auth/webauthn-lib 5.3.17 and symfony/serializer 7.4.25;
this does not add a mandatory dependency to the framework project. Keep application
dependencies audited too. The minimum is an intentional compatibility exception to
fix a verified security defect, not a public method-signature change.
