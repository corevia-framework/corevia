# Upgrade from Corevia v4.0.2

Back up application source, private configuration and all persistent data together.
Pause/drain workers using the existing operations policy before taking consistent data
copies. Validate in a disposable copy first. No production site or database was changed
during this implementation.

## Source installations

Use the existing staged app:upgrade flow after the approved release artifacts are available:

~~~sh
php corevia app:upgrade --from=/private/old-app --output=/private/new-app --runtime-path=/private/runtime --offline
~~~

runtime-path must be the verified extracted runtime artifact matching this candidate.
The output must be new. Read the existing [V4 upgrade guide](../v4/upgrade.md) for archive
layout, Composer installation, signing artifacts, extension compatibility and rollback.
The new artifact includes the immutable v4.0.2 baseline in addition to V3/4.0.0/4.0.1.
Locally modified framework package sources are still refused; review a fork explicitly.
Do not overwrite the live source tree or copy a vendor directory between applications.

The automated fixture upgrades actual released source tags, retains an edited controller,
custom view, private data, environment file, applied migration and persisted idempotent
workflow, and leaves the original executable for rollback. The v4.0.2 fixture additionally
installs a real administrator and retains its identity/roles, receipt and customized
admin page. A separate migration fixture proves failed transactional DDL is rolled back.

## Composer projects and existing application-owned templates

After publication, obtain the approved 4.0.3 source/runtime in a new checkout or staging
directory using your existing distribution method. Root package name remains
corevia-framework/corevia, type project. Composer create-project creates new applications;
it does not update the files of an existing project. Split runtime users should update
their existing library constraint/lock in staging according to the distribution guide.

No schema migration is needed for these fixes. Keep existing identity keys, database
connections, role assignments, storage and module manifests. Never re-run admin installation
to reset a password. Use the new admin:user:reset-password command with private input.

The framework formatting pass does not rewrite existing application-owned source.
New generated views and PHP scaffolds use readable multiline templates. Contributor
formatters are optional; apply them explicitly to your own tracked files and review
receipt hashes, migration checksums and signed artifacts under their existing policies.
For native admin CRUD, see [integration and resource permissions](admin-crud.md):
ordinary roles receive no automatic new grants, and standalone routes remain present
unless the application owner explicitly removes them.

Application-owned views are deliberately retained. If your resources/views/admin/page.php
predates 4.0.3, compare it with packages/auth/resources/views/admin/page.php (or the runtime
copy) and manually merge the deferred script include:

~~~html
<script src="/admin/assets/admin.js" defer></script>
~~~

The backend supplies the new asset route. New data-confirm attributes/empty states are
rendered by the framework's existing panel. A customized page that omits the script
continues to work with its existing navigation/forms but will not gain the new progressive
mobile toggle or native confirmation dialog automatically. No receipt/hash bypass is
introduced. Review your content-security policy if you customized it.

Export the correct public APP_URL, review narrowly scoped COREVIA_TRUSTED_PROXIES if used,
and restart web/worker processes. Rebuild existing signed config/source artifacts after
deployment source/config changes using the existing commands and your private key.
Test login, logout, recovery, role denial, generated resources and queue inspection in
staging before directing traffic. Roll back source and its matching data snapshot together.

PHP remains >=8.2. Existing CVP/1, CVP/2, SDK versions, WorkQueue and workflow definitions
remain supported. New LoginRecoveryStore and FailureReportingQueue ports are optional.
In-memory idempotency indexing changes only for new process-local records; JSON/SQL
persisted key formats and legacy flow fingerprints are unchanged.

The legacy admin fallback http://localhost:8081 is retained outside serve when no
explicit auth origin is configured. The existing auth starter keeps its own configured
fallback. serve exports a matching child APP_URL without changing these constructor or
non-serve defaults. Configure an explicit origin for other web servers.

If an application-owned health route returns registry->health(), switch its public
response to registry->publicHealth(). health() intentionally retains private developer
diagnostics; customized/public routes are not silently rewritten during upgrades.
