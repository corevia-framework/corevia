# Corevia v4.0.2 — Application Scaffolding, Admin & Workflow Reliability

Release candidate notes. Publish only after final source-bound local acceptance and required GitHub CI pass.

Corevia v4.0.2 adds application-owned MVC generators, complete prepared-PDO web/API
CRUD and a one-command functional admin foundation. The existing V4 architecture,
optional modules, integrations, SDKs and CVP protocols remain available.

- Generate models, controllers, requests, middleware, routes, migrations, views,
  layouts, services, jobs, commands, tests, seeders, factories, policies, serializers
  and components independently, with module support, dry runs and overwrite refusal.
- Compose complete CRUD from those same generators: validation, pagination, safe
  serialization, CSRF forms, authorization, real SQL persistence and executable tests.
- Install a working Bootstrap or Tailwind admin with secure first-user setup, real
  users/roles/permissions/settings/audit, profile/session controls, themes and private
  branding uploads. Installation is resumable and preserves existing credentials.
- Present the admin workspace with neutral surfaces, theme accents, active icon navigation,
  responsive data tables, aligned forms and grouped settings. Dashboard totals/activity are
  real; workspace shortcuts respect permissions. Dedicated sign-in supports password
  managers, optional MFA and inline errors without adopting the dashboard shell.
- Declare modules/actions/flows explicitly, generate checksummed scoped migrations,
  inspect route owners and discover extension commands without directory scanning.
- Reject vulnerable/prerelease optional WebAuthn bridge dependencies below stable 5.3.13;
  refresh its isolated acceptance lock and verify the patched parser/version guard.
- Offer ten admin themes, explicit preset color application and preserved custom overrides
  across Bootstrap/Tailwind, with mobile/desktop persistence and contrast tests.
- Retain minimal-PHP request parsing without requiring the optional ctype extension; test valid, malformed and oversized lengths with that function disabled.
- Add production browser error pages and local opt-in debug diagnostics with safe redaction,
  reference IDs, responsive layouts and preserved JSON/CVP error formats.
- Add escaped layout inheritance and opt-in durable conditional flow branching.
- Supervise existing SQL queues with owner fencing, heartbeat, cooperative cancellation,
  failed-job inspection and tested killed-worker recovery.

PHP 8.2+ remains required. PHP-rendered starters need no Node or CDN. Generated SQL
features require their selected PDO driver. React auth remains supported; React admin
and CRUD generation fail explicitly rather than installing unfinished assets.

Review [upgrade instructions](upgrade.md), [admin/security](admin.md),
[generator/CRUD usage](application-development.md), [jobs/branches](workflows-and-jobs.md)
and [actual test evidence and limitations](REPORT.md). No promise of forced cancellation,
exactly-once external effects, an ORM rewrite or independent security certification is made.


## Installation

After the approved stable tag is available on Packagist:

~~~sh
composer create-project corevia-framework/corevia myapp "^4.0"
cd myapp
php corevia serve
~~~

Existing applications should follow the upgrade guide and preserve their app-owned
configuration, views, credentials and data. Admin installation is an explicit local CLI
operation; it never creates accounts or database schema during an HTTP request.

## Validation scope and remaining external checks

The release gate includes PHP regression/lint, offline Composer and Git archive installs,
generated CRUD/admin lifecycles, compatibility/restore fixtures, SDKs, architecture checks,
Dart synchronization, auth/AI browser checks, optional WebAuthn virtual authenticators and
bounded worker recovery/soak. Required GitHub CI must pass on the exact candidate commit
before tagging; results are verified separately rather than inferred from local success.

Real OAuth/OIDC login, new SMTP provider delivery, cloud/shared-host certification,
physical authenticators, additional native mobile targets, independent security/manual
accessibility review, model-quality evaluation and sustained production workloads remain
unverified for this patch. Docker recipe execution is optional and is not claimed by
the default CI run. New generated/admin SQL features have local SQLite acceptance;
do not infer live MySQL/PostgreSQL coverage for those features solely from the older
database adapter CI suite. See the documented optional validation checklist.

The temporary local-stage theme preview is excluded from the release. Saved themes remain
configurable through the normal Settings page. Root package name/type are unchanged:
corevia-framework/corevia, project. No separate registry publication is implied.
