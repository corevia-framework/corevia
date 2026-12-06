# Corevia v4.0.3 — Stabilization, Bug Fixes and Reliability

Proposed stable release notes. Not published; no tag or remote push is authorized.

Corevia 4.0.3 improves authentication setup and operator recovery while preserving the
V4 architecture, complete MVC/CRUD generators, admin panel, modular packages, CVP protocols,
language SDKs and optional integrations.

## Fixes and improvements

- Fix development admin 419 errors caused by an unset APP_URL and a different serve
  host/port. Validate configured public origins, improve doctor guidance and correct
  the admin sign-in recovery link while preserving CSRF and secure session cookies.
- Add opt-in bounded trusted-proxy context without accepting request Host as authority;
  keep debug details unavailable to proxied/nonlocal/production requests.
- Add five private administrator create/list/status/reset-password/unlock commands,
  reusing existing identity storage and roles. Preserve MFA, reject duplicates, revoke
  sessions on recovery and avoid shared-IP throttle resets.
- Refine Bootstrap/Tailwind mobile navigation, keyboard behavior, destructive confirmation,
  empty states, validation and pagination without changing themes, layouts or permissions.
- Fix ordinary route handler listings, lazy generated named routes/group isolation and
  a generator JSON snapshot race that could adopt an externally created file.
- Fix in-memory workflow key tuple collisions, sanitize anonymous exception log identities
  and align reported job cancellation with persisted state.
- Sanitize lifecycle/event logs and the sample public health response, preserving private operator diagnostics.
- Add safe fenced SQL failure diagnostics without a schema change or a required queue
  interface change. Add real v4.0.2 source/admin upgrade preservation coverage.
- Centralize build/test framework version reads and extend native, CLI/HTTP/browser and
  prepared PHP 8.2/8.3/8.4 CI regressions.

## Upgrade and scope

Read [upgrade instructions](UPGRADE.md) before replacing source. Existing application-owned
templates are preserved; merge the small local admin script include if adopting the new
progressive interactions. No new third-party runtime dependency or database migration
is required. No major SDK, architecture or frontend stack changes are included.

Local acceptance evidence and exact results belong to the [implementation report](REPORT.md)
and ignored machine-readable evidence. GitHub CI on the eventual release commit must pass
after an approved push before tagging/publication. Historical CI success is not new
candidate CI success.

Live MySQL/PostgreSQL/MongoDB, external OAuth/SMTP, cloud/shared hosting, Docker and
physical devices require their actual authorized environments. Existing optional validation
guides remain applicable. Local fixtures do not certify those targets, independent
security compliance, arbitrary AI model quality, long-duration operational SLOs or
exactly-once external side effects. See [deferred checks](../v4/optional-validation.md).
