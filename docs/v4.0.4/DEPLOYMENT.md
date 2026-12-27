# Deployment and runtime reliability

The default PHP web application needs PHP 8.2+ and JSON. SQL, MongoDB, Python, Node.js,
Redis, Docker, persistent workers and root access are not mandatory for basic PHP deployment.
Selected features add their own drivers/services. Development formatters, PHPStan, browsers
and package-audit tools are build/test tools, not production requirements.

## Configuration precedence

`.env.example` is documentation. Corevia does **not** automatically load `.env` files.
Export private variables through the process/service manager or deliberately load them in
your own trusted bootstrap before configuration is read. Never use shell `eval` on untrusted
environment files. Web and CLI processes must receive the same intended environment.

Without an artifact/cache, `config/settings/*.php` returns base arrays and
`config/settings/environments/<APP_ENV>/*.php` overlays them. Maps merge recursively;
lists replace. Individual trusted configuration files decide which exported environment
variables they read and what their defaults are. A matching explicit configuration cache
is loaded instead of reevaluating these PHP settings; clear/rebuild it when changing inputs.
A signed artifact supplies its frozen configuration and verifies the current source/graph.
Do not edit manifests or regenerate signatures merely to hide a verification failure.

Export an exact public `APP_URL` origin: scheme, host and port, without path, credentials,
query or fragment. `serve` derives its child origin when unset; it is a development server.
Production auth requires an HTTPS origin. Keep `APP_DEBUG=false` on production/staging.
Configure only actual immediate proxy IPs/CIDRs in `COREVIA_TRUSTED_PROXIES`; wildcard trust
and untrusted forwarded headers do not establish client/HTTPS authority.

## Shared hosting, Apache and LiteSpeed

Use a dedicated domain/subdomain whose document root points at `public/`, with private
application/configuration/storage directories outside it. Retain the provided public
front controller and explicit asset rules. Do not expose the checkout root and rely on
Git ignore rules to protect credentials. Apache/LiteSpeed deployments need the actual host's
rewrite support enabled; test the provider's `.htaccess` behavior before serving traffic.

The existing URL/auth contract assumes a root-mounted application. An `APP_URL` containing
a subdirectory is rejected deliberately. Arbitrary subdirectory mounting is not certified
by this patch; use a dedicated virtual host/subdomain rather than partially rewriting admin,
auth, asset and callback paths. A complete base-path feature needs separate compatibility work.
Actual commercial LiteSpeed/shared-host acceptance is not established by PHP's local server.

If process/socket functions are restricted, deploy the PHP web profile and keep process-based
workers/Python/realtime on a suitable private host. Do not enable a capability whose extension
or runtime is unavailable. Use prebuilt assets; target hosting does not require Node.js or
Python simply to serve the PHP admin UI. Test writable private storage with the service account.
Windows ACLs and Unix ownership/modes are host-specific; a local writable check is not an ACL audit.

## VPS, Nginx, Cloudflare and cloud recipes

Use the existing [deployment guide](../deployment.md) and hosting recipes for HTTPS ingress,
PHP-FPM and supervised workers. Nginx must route application requests to the public front
controller and deny dotfiles/private paths. Keep upstream services and worker listeners
private. A Cloudflare deployment must overwrite forwarded headers at trusted ingress and
keep the public origin consistent; trusting an entire client network is not a substitute.
AWS/Azure recipes are examples until tested in an authorized disposable account.

`doctor` now provides additive severity/remediation checks for configuration, selected PDO
drivers, private writable storage and runtime targets. Disabled optional modules are healthy
when their dependent graph is valid. CLI cannot prove the active virtual host or connect to
every service without feature-specific operations: run `db:check`, `hosting:check` and staging
HTTP/provider checks separately. Diagnostics never print connection credentials.

## Data, concurrency and delivery semantics

Generated writes validate declared fields and use prepared statements/transactions. Unique
constraints reject duplicate keys; foreign-key and rollback behavior depends on the selected
engine's enabled constraints. MySQL/MariaDB DDL is not generally transactional; an interrupted
migration marked `running` requires deliberate operator repair, not deletion of history.

Existing CRUD update semantics are retained. Applications needing simultaneous-editor conflict
protection must choose an explicit revision policy. The existing prepared Query API supports
an opt-in conditional write without changing all application schemas:

```php
// The table/columns are trusted application declarations. Bind the authenticated owner/tenant
// from server authority; never take authority values from the submitted body.
$changed = $connection->table('records')
    ->where('id', $recordId)
    ->where('owner_id', $authenticatedUserId)
    ->where('revision', $submittedRevision)
    ->update(['title' => $validatedTitle, 'revision' => $submittedRevision + 1]);
// Zero rows means stale or inaccessible: return a generic conflict; do not retry a blind update.
```

The revision field and server-side authority are application choices. Generic CRUD does not
gain an automatic incompatible schema column or exactly-once submission guarantee. Preserve
custom policies/controllers; generated files are not overwritten to enforce this example.

Queues use leases/retry/fencing and can redeliver work after uncertainty. Make external effects
idempotent and retain application operation keys. A killed worker cannot run its cleanup hooks;
a replacement must wait for the real reservation expiry and honor fencing. Existing workflow
definitions and persisted state remain compatible. Apply retention policies to completed jobs,
flow history and logs; an in-memory store retaining history is not a durable production archive.

PHP/Python subprocesses are trusted-code integrations, not an OS sandbox. Preserve bounded
payloads, deadlines, explicit argument arrays and private temporary directories. Disabled
process execution must not be worked around by exposing a public unprotected worker endpoint.
