# Upgrade to v4.0.4

Test an isolated copy before deploying changes to an existing application.
Back up source, private configuration, encryption/signing keys and persistent data together.
Drain workers and take a consistent database snapshot. Keep the original application executable
as the rollback copy. External databases are not backed up by the framework upgrade command.

## Source and Composer projects

The staged upgrade tool now recognizes the immutable released v4.0.3 source alongside the
existing v4.0.2 and older baselines. Customized framework package sources still require a
manual fork review; the tool must not overwrite them. Application controllers, custom views,
module declarations, private state, identity keys and migration history are retained.

After building/verifying the candidate runtime using the existing distribution guide:

```sh
php corevia app:upgrade --from=/private/old-app --output=/private/new-app --runtime-path=/private/verified-runtime --offline --dry-run
php corevia app:upgrade --from=/private/old-app --output=/private/new-app --runtime-path=/private/verified-runtime --offline
```

The destination must be new and outside the original application. Composer `create-project`
creates an application; it does not update an existing project's source files. After approved
publication, new projects can use `composer create-project corevia-framework/corevia myapp "^4.0"`.
For existing root projects, use the reviewed source/runtime upgrade path rather than replacing
application directories. Detached runtime consumers update their existing Composer constraint
and lock in staging. Never copy a vendor directory between applications.

## Security-required optional dependency update

Applications enabling passkeys must update their own optional verifier lock. Stable WebAuthn
5.3.18 is now the minimum, and the local acceptance lock uses 5.3.20. Audit transitive packages
too; updating the framework does not patch another application's vendor directory.

```sh
composer require 'web-auth/webauthn-lib:~5.3.18'
composer audit --locked
```

This is an intentional security compatibility correction. No verifier is required for ordinary
PHP web applications, and no mandatory framework runtime package is added. Exact origins,
CSRF, user verification, session authority and MFA requirements are preserved. Existing
generated routes are retained. To enable new privacy-safe diagnostics in an existing custom
composition, merge only the optional `logger: $app->logger` argument shown in the operator guide.

## Configuration and signed builds

No schema migration is required by these framework fixes. Existing application migrations
remain application-owned and checksummed. Keep identity/encryption keys; replacing a key can
make existing encrypted records inaccessible. Never reinstall the admin panel to recover an
account. Continue using the private `admin:user:*` operations.

The default build source roots now include `resources/`, `public/` and `corevia`. Previously
unsigned views and entry files therefore receive drift detection. Rebuild an existing signed
artifact after reviewing the new source/configuration. A v4.0.3 artifact is not valid for a new
framework version; verification is not bypassed or silently regenerated.

```sh
php corevia --version
php corevia doctor
php corevia route:list
php corevia test:app
php corevia app:compile --output=storage/application.build.json --key-file=storage/build.key
php corevia app:verify --output=storage/application.build.json --key-file=storage/build.key
```

Use your existing private signing key path. `app:compile` can provision a new key only for a
new application; it is not a key-rotation/recovery procedure. Keep source and matching signed
artifacts together. Configure `COREVIA_BUILD_ARTIFACT` and `COREVIA_BUILD_KEY_FILE` explicitly
for signed production boot, then restart web/worker processes.

`JsonLogger` redacts additional credential fields and bounds context/message sizes. Objects
are opaque; applications needing structured object diagnostics should supply an explicit safe
array of permitted fields. Request IDs, safe error codes and numeric metrics remain available.
Messages must still exclude secrets. Review log retention/rotation outside the public root.

## Acceptance and rollback

Test authentication, permissions, admin resources, API denial cases, custom routes/views,
database constraints, migrations and workers against staging data. Existing customized
v4.0.2/v4.0.3 applications are covered by the local upgrade harness; this does not certify
an unavailable production site's business rules or providers.

`release:check` is a framework source-release gate. An installed non-Git application reports
Git/CI applicability explicitly, remains `ready=false`, and does not inherit a parent Git
repository's evidence. This is not an application deployment approval.

The historical intermittent passkey enrollment 401 has not been assigned a confirmed root
cause. Read the final report's risk assessment before a passkey-dependent deployment.
Physical authenticators/providers and unavailable target environments need their own checks.
If rollback is required, restore the original source, signed artifact/configuration and
matching data snapshot together. Do not assume rollback can reverse external side effects.
