# Corevia v4.0.2 — Application Scaffolding, Admin & Workflow Reliability

Unpublished release-note draft; no tag or release has been created.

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
- Declare modules/actions/flows explicitly, generate checksummed scoped migrations,
  inspect route owners and discover extension commands without directory scanning.
- Reject vulnerable/prerelease optional WebAuthn bridge dependencies below stable 5.3.13;
  refresh its isolated acceptance lock and verify the patched parser/version guard.
- Offer ten admin themes, explicit preset color application and preserved custom overrides
  across Bootstrap/Tailwind, with mobile/desktop persistence and contrast tests.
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
