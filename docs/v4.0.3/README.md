# Corevia 4.0.3 operator guide

4.0.3 adds native admin CRUD integration, readable source and stabilization fixes. The runtime remains modular, PHP 8.2+, dependency-free
at the root, and compatible with CVP/1, CVP/2 and the existing language SDKs.
[Audit](AUDIT.md), [implementation report](REPORT.md), [upgrade](UPGRADE.md),
[release notes](RELEASE_NOTES.md), [admin CRUD](admin-crud.md), [formatting](FORMATTING.md).

## Installation and development origin

Install from the stable tag after the registry refresh:

~~~sh
composer create-project corevia-framework/corevia myapp "^4.0"
cd myapp
php corevia doctor
php corevia serve --host=127.0.0.1 --port=8081
~~~

Composer selects the latest compatible stable registry version. Registry metadata may
lag behind GitHub; use the exact v4.0.3 source tag when testing this patch independently.
The database-free welcome app needs neither Node nor a SQL extension. Admin installation
requires a supported SQL metadata connection, using private SQLite by default.

If APP_URL is absent, serve establishes its child process origin from its validated bind
arguments. Wildcard binds advertise loopback; use a deliberate public APP_URL for access
from another device. The command prints the exact browser address. localhost and
127.0.0.1 are different origins; use the printed host consistently.

For Apache, nginx/FPM, a custom domain or TLS termination, export the actual public origin
in the web/worker process environment. Example PowerShell:

~~~powershell
$env:APP_URL = 'https://portal.example.com'
$env:APP_ENV = 'production'
php corevia doctor
~~~

On Unix use export APP_URL=https://portal.example.com and export APP_ENV=production.
The .env.example is documentation: Corevia does not automatically load arbitrary .env
files. Explicit config/auth.php overrides must agree with APP_URL. Export configuration
before boot, then restart web/worker processes and rebuild any signed config artifact
using the existing build workflow. Merely editing a template does not change a running process.

APP_URL accepts only an HTTP(S) origin: scheme, DNS/IP host, optional valid port, optional
root slash. Paths, credentials, query strings, fragments, malformed IPs and port zero
are rejected. Internationalized domains should use their ASCII DNS representation.
Production authentication requires HTTPS. No incoming Host header can repair or replace
a configured origin. Session cookies remain host-only, Path=/, HttpOnly, SameSite=Lax;
HTTPS origins use Secure and the __Host- prefix. Existing MFA and CSRF checks remain active.

## Reverse proxies

The default trust list is empty. Set COREVIA_TRUSTED_PROXIES to comma-separated actual
proxy IPs or narrowly scoped CIDRs, for example 127.0.0.1/32,::1/128 for a local TLS proxy.
Do not copy this example if other local clients can reach your backend untrusted.
Restrict backend ingress to the proxy and have that proxy overwrite supplied forwarding headers.

Only a trusted immediate socket peer may supply X-Forwarded-For and X-Forwarded-Proto.
Client addresses are selected from the right, skipping configured trusted hops until the
first untrusted address. Lists are bounded; malformed client lists fall back to the peer.
Scheme context accepts HTTP/HTTPS only. Host, X-Forwarded-Host and Forwarded do not select
application authority. The public APP_URL controls cookies and origin checks regardless
of forwarded scheme. Wildcard, hostname and /0 trust configurations are rejected.
Proxied requests never receive debug diagnostics, even when the reported client is loopback.
This context is not a substitute for an ingress policy.
See the [MDN forwarding security guidance](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/X-Forwarded-For).

## Troubleshooting login / 419

1. Run php corevia doctor under the same environment as the web process. It validates
   auth configuration and the proxy list before opening an identity database.
2. Match browser scheme, host and port exactly to APP_URL (or serve's printed origin).
   A syntactically valid but wrong public address requires an operator correction;
   Corevia deliberately does not infer it from Host.
3. Check the browser cookie is accepted. HTTPS Secure cookies need real HTTPS.
   Do not add a cookie Domain or weaken SameSite/CSRF to work around a mismatch.
4. Reload /admin/login for a fresh session/CSRF token after a server/config change.
   The admin 419 page now links there; ordinary auth retains /login.
5. If using a proxy, check its allowlist, ingress policy and header replacement.
   Configure the public origin explicitly, not the private backend listener.
6. Inspect private logs without sharing secrets. Database failures require fixing
   connection/schema configuration; user recovery never creates missing tables.

Cross-origin requests may receive the router's existing 403 ORIGIN_DENIED before
session CSRF checks. A missing/invalid CSRF token receives 419. These protections remain
distinct and are tested. Invalid credentials remain 401; unauthenticated admin API
access retains its existing 403 response.

## Administrator CLI

First install with php corevia admin:install using hidden prompts or the private input
modes below. There is no built-in public default password. Existing users are never
silently adopted by the new account creation command.

~~~sh
php corevia admin:user:create --roles=superadmin
php corevia admin:user:list --page=1 --per-page=25 --search=example.com
php corevia admin:user:status --email=operator@example.com
php corevia admin:user:reset-password --email=operator@example.com
php corevia admin:user:unlock --email=operator@example.com
php corevia help admin:user:create
~~~

Create/reset prompt privately on an interactive terminal and confirm the password.
Create requires explicit existing roles; comma-separated roles are allowed.
Email is normalized and validated. The existing user model has a display name, not a
separate username column; names are bounded UTF-8 text and escaped when rendered.

For automation, use --credentials-stdin with one JSON object on a single line, or
--credentials-file=/private/path.json. Never put passwords in command arguments, shell
history, CI logs or repository files. Keep the file outside public/, use mode 600 on Unix
and restricted account ACLs on Windows. Protect the parent directories and remove it
after use. Input is limited to 8KiB and must be a JSON object; symlink files are rejected.

Create/installer object structure:

~~~json
{"name":"Operator display name","email":"operator@example.com","password":"supply a private strong password"}
~~~

Reset structure:

~~~json
{"password":"supply a private new password"}
~~~

Examples show structure only; provision unique secrets via your private tooling.
Do not blindly use shell echo with a literal secret. Create/reset use the existing
bcrypt password policy. Listing/status deliberately expose only identity/account status
and roles, never password hashes, tokens or provider credentials.
Success is exit 0; invalid input, missing accounts/installation, unavailable storage
or other failures return a nonzero exit status with redacted guidance.

Reset revokes sessions/tokens through the existing credential version mechanism and
preserves roles and MFA. Unlock re-enables an existing admin member, revokes prior
credentials/sessions and clears only its email-scoped login throttle when the store
supports LoginRecoveryStore. Shared IP limits and MFA stay enabled. A custom adapter
without that optional port reports email_throttle_cleared=false. Pending account deletion
cannot be bypassed. Neither recovery operation grants admin membership.

These are trusted local operator commands. Anyone with access to the application
process account and credentials already has privileged storage access; secure SSH and
filesystem permissions accordingly. Web access remains protected by server-side Gate.
Identity and admin metadata can use separate stores. Updates use each store's existing
transactions/CAS and a metadata lock, not an invented distributed transaction. If an
adapter fails midway, inspect status and repair membership through the existing admin
policy; do not assume a global rollback.

## Admin UI and developer commands

Bootstrap/Tailwind retain ten presets (including custom colors), sidebar/topnav, branding,
permissions, settings and account controls. New installs include a small local script for
mobile navigation and destructive confirmations. Escape closes menus/dialogs and restores
focus; Cancel is the first destructive-dialog focus. Without JavaScript, server-side
authorization/CSRF still protects the ordinary forms; there is no fake success path.
No CDN, new frontend framework or runtime dependency is added.

Existing CLI generators, full CRUD, explicit module manifests, migration tracking,
private admin installation receipts and recovery stages remain supported.
Use php corevia help for the actual command catalog, php corevia route:list for handler
metadata, php corevia admin:status before resuming an interrupted installation, and
php corevia migration:status before changing database state. No automatic filesystem
module scanning has been added. Generators still refuse collisions and unsafe paths.

## Jobs and diagnostics

SQL job inspection can now include failure with a stable UNKNOWN_TASK or HANDLER_EXCEPTION
code, a sanitized exception type, attempt number and timestamp. It never includes the
raw exception message, job input, owner key or stack path. No new SQL column/migration is
required; diagnostics occupy the existing failed result field. Explicit retry clears
them, and successful completion stores the ordinary result. Existing WorkQueue
implementations remain valid; FailureReportingQueue is an optional capability.

A directly thrown JobCancelled is handled as a failure unless cancellation has actually
been acknowledged in the queue. Only the current lease owner may persist failure.
Existing retries, cooperation, stale-owner fencing and crash recovery remain intact.
Handlers must still make external effects idempotent. Expired leases do not roll back
external services, and this patch makes no exactly-once guarantee.

## Native admin CRUD

See [native admin CRUD integration](admin-crud.md) for make:crud --admin, four scoped
permissions, existing resource integration, menu options and inherited layouts/components.
