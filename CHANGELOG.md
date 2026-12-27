# Changelog

## 4.0.4 - 27 December 2026

- Accept the empty FastCGI CONTENT_LENGTH parameter used by Nginx/PHP-FPM for body-less requests instead of incorrectly returning HTTP 413. Continue rejecting malformed nonempty lengths and enforcing the actual streamed-body size limit; add extension-free GET/HEAD/POST regressions.
- Expand default signed application sources to include resources, public entry/assets and the CLI entry point; reject generated-module/view/entry-file drift without regenerating a trusted manifest. Existing signed deployments must review source and rebuild their artifact with the retained private key.
- Add read-only doctor severities/remediation for runtime, origin, private storage, selected drivers, encryption prerequisites and production debug settings. Preserve existing JSON fields and treat intentionally disabled optional modules as healthy when their dependency graph is valid.
- Keep auth-configuration load exceptions inside the diagnostic boundary and return a redacted failing JSON result instead of printing arbitrary exception messages or credentials. Redact module error messages without changing their array/count/status shape and classify unexpected doctor bootstrap failures safely.
- Add global `--version`/`-V` flags without reserving or shadowing an application-owned `version` command. Make non-Git release checks explicitly inapplicable to framework Git/CI evidence while retaining `ready=false`.
- Launch PHP development server/tests with argument arrays instead of shell interpolation, preserving Windows paths containing spaces, exclamation marks and percent signs. Stream child output and retain exit failures; improve owned test-process cleanup and extension-free regression coverage.
- Add an immutable v4.0.3 source upgrade baseline and customized-admin/data/flow/migration preservation tests. Add typed CRUD, exact decimal/JSON roundtrips, constraint/rollback/opt-in CAS and actual concurrent SQLite migration acceptance.
- Add focused, development-only PHPStan analysis and prepared Windows PHP 8.2/8.3/8.4 and MariaDB CI checks. Document configuration precedence, hosting/subdirectory limits, concurrency policies and upgrade/build regeneration requirements; real services and hosted CI remain separate acceptance.
- Harden structured log context redaction for sessions, cookies, recovery/verification codes, credentials, signing keys and request payloads. Bound nested/referenced contexts and message size, keep objects/open or closed resources opaque, and tolerate invalid UTF-8 without invoking application serializers.
- Preserve generic HTTP/API error responses when diagnostic sinks fail. Preserve original kernel boot failures, independent module activation, remaining module/shutdown cleanup and event-listener failure collection when logging is unavailable.
- Add optional redacted passkey ceremony-stage diagnostics and deterministic JSON/SQLite lifecycle coverage for expiry, overlapping starts, one-use challenges, session rotation, removal and diagnostic privacy. The historical intermittent browser enrollment 401 remains under investigation; no root-cause fix is claimed.
- Raise the optional WebAuthn security floor to stable 5.3.18 and patch the isolated acceptance lock to WebAuthn 5.3.20, CBOR 3.4.3, PKI 1.6.5 and Symfony Serializer 7.4.27. Keep PHP 8.2 support and add no mandatory runtime packages.
- Add a fail-closed advisory audit runner for seven dependency locks (including the isolated new development analyzer), regression tests and a CI security job. Empty root dependency locks are explicitly not applicable; failed or unavailable registry checks do not count as clean audits.
- Audit the Python formatter and advisory-tool requirements with a pinned development-only pip-audit check; keep the Python SDK dependency-free and registry failures release-blocking.

## 4.0.3 - 7 December 2026

- Resolve Dart package metadata before format checks so fresh checkouts and CI use the declared SDK language version consistently; document the prerequisite without changing Dart runtime code or the supported SDK constraint.

- Reformat first-party PHP, mixed PHP/HTML views, JavaScript/React, CSS, JSON, Python and Dart for readable indentation, spacing and multiline declarations. Expand embedded MVC generator templates so new applications inherit readable source. Add EditorConfig, pinned development-only formatters, repeatable check commands and regression coverage for template escaping, literal content and PHP 8.2 dynamic-class syntax; preserve bundled assets, generated contract bytes and application-owned files during upgrades.

- Add native make:crud --admin integration with the installed workspace layout/theme/branding, clean web/API routes, resource-specific permissions, authorized grouped menus and shared functional CRUD components. Add declarative integration/regeneration for existing resources without replacing PHP, migrations, custom middleware or standalone routes; verify ownership, collisions and runtime guards, and cover both admin stacks with real CLI/HTTP/browser tests.

- Fix CV-402-001 for local admin authentication: derive and export the child APP_URL from validated serve bind arguments when unset, retain explicit public origins, validate origin syntax and production HTTPS, add read-only doctor diagnostics, and return the correct admin sign-in link after CSRF failures.
- Add opt-in trusted proxy IP/CIDR request context, bounded right-to-left forwarded client parsing and fail-closed debug privacy. Host and forwarded host never select authentication authority; CSRF and host-only Secure/HttpOnly/SameSite cookies remain enforced.
- Add admin:user:create/list/status/reset-password/unlock using existing identities, roles and metadata. Support hidden terminal input or bounded private JSON stdin/files; prevent duplicates, preserve MFA, revoke sessions on recovery and clear only the recovered account's email login throttle.
- Refine the existing Bootstrap/Tailwind admin with keyboard-aware mobile navigation, native destructive confirmations, empty states, validation copy and disabled pagination. Preserve all ten presets, custom colors, layouts and application-owned views.
- Populate ordinary route handler metadata and resolve lazy generated names without inheriting an unrelated route group's context. Preserve controller construction timing and duplicate route protections.
- Fix scaffold JSON preflight snapshot reuse so externally created application files are rejected rather than adopted and overwritten.
- Separate in-memory workflow idempotency tuples, sanitize anonymous exception identities in flow/module logs, and make direct JobCancelled exceptions agree with persisted job state.
- Sanitize lifecycle/event exception identities and anonymous event labels; keep sample public health responses free of arbitrary module exception messages while retaining trusted operator diagnostics.
- Add optional fenced SQL job failure diagnostics without schema changes or a WorkQueue interface change. Persist safe codes/type/attempt/time, excluding exception messages, payloads and owners; clear diagnostics on explicit retry.
- Add immutable v4.0.2 source upgrade baselines and installed-admin/custom-view preservation coverage. Read package and Composer fixture versions from the central PHP version source; preserve independent SDK and protocol versions.
- Add focused PHP, real CLI/HTTP and browser regressions, integrate them into local acceptance and prepared PHP 8.2/8.3/8.4 CI, and document configuration, secure operator commands and non-destructive upgrades.

## 4.0.2 - 29 November 2026

- Keep request Content-Length validation compatible with minimal PHP installations by removing the optional ctype dependency. Add extension-disabled request and root/split HTTP regressions, retaining malformed/oversized request rejection.

- Redesign the authenticated admin workspace with neutral surfaces, ten theme accents, active icon navigation, responsive data tables, aligned forms, grouped settings, real activity and permission-aware shortcuts. Keep existing routes, data, authentication and custom application views intact.

- Redesign administrator sign-in as a standalone responsive branded card, with full-width accessible fields, password-manager hints, expandable MFA and inline errors. Generate an app-owned login view for new installs and retain a fallback for existing installs without changing credentials or authentication controls.

- Add responsive browser error pages and opt-in local debug diagnostics for request/bootstrap failures, with production/staging privacy, sanitized stack labels/messages, safe CSP and buffered partial-output cleanup. Preserve JSON/CVP responses and cover root/split front controllers with real HTTP and browser checks.

- Expand admin presets from three to ten with Emerald, Violet, Rose, Amber, Slate, Ocean and Midnight. Share palette validation across installation/settings/rendering; add explicit preset application, preserve custom color overrides and test all themes on Bootstrap/Tailwind with persisted layout and text contrast checks.

- Reject vulnerable or prerelease optional WebAuthn verifier versions below stable 5.3.13; update the isolated acceptance lock to web-auth/webauthn-lib 5.3.17 and symfony/serializer 7.4.25 after the live advisory audit reported eight advisories. Add a minimum-version regression check without adding a root runtime dependency.

- Add explicit module/action/flow registration, module-aware checksummed migration scaffolds, discoverable command metadata and safe V3/V4 source-baseline upgrade fixtures.
- Add individual application-owned MVC, request, middleware, route, service, job, command, test, seeder, factory, policy, serializer and component generators with collision checks and dry runs.
- Add complete prepared-PDO web/API CRUD generation with typed validation, pagination, CSRF, authorization, safe serialization, explicit transactions and real generated application tests.
- Add a one-command Bootstrap/Tailwind admin installer with secure first-administrator setup, resumable owned installation, database-backed users/roles/permissions/settings/audit, profile/session controls, private branding uploads and tested access denials.
- Add escaped template inheritance, sections, partials and explicit trusted HTML; retain existing PHP views and React auth starters.
- Add opt-in durable conditional branching and fenced SQL job supervision, cooperative cancellation, heartbeat/recovery and private operator commands without changing legacy linear flow fingerprints or the existing WorkQueue interface.
- Retain Composer project distribution, CVP/1 and CVP/2 and existing SDK versions; add installation, runtime, browser, security-boundary and upgrade regression coverage. External-service/device acceptance is documented separately.

## 4.0.1 - 21 November 2026

- Prepare the existing `corevia-framework/corevia` project for Composer/Packagist installation without adding runtime dependencies or changing framework APIs.
- Exclude local credentials, generated storage, dependency caches and machine-specific files from Composer and Git distribution archives while retaining modules, SDKs, protocols, starters and CLI test support.
- Add offline root-project `create-project` regression coverage for Composer and Git ZIPs, strict PSR-4 autoloading, configuration, CLI commands, writable storage and database-free HTTP; include it in the PHP 8.2/8.3/8.4 CI matrix.
- Document Composer installation and post-installation configuration, and correct the README's stale current-release V3 metadata statement while preserving historical V3 guides.
- Align PHP framework and optional split-package build metadata to 4.0.1; unchanged language SDKs retain their own 4.0.0 versions.
- Preserve the CLI executable bit in Git archives and close test-fixture directory handles before cleanup on Windows.
- Fix `doctor` incorrectly requiring SQLite when the installed project has bootstrapped the supported database-free web starter.

## 4.0.0 - 15 November 2026

- Add versioned runtime/application ZIPs, feature composition, non-destructive staged upgrades and explicit extension compatibility.
- Add migration/query/testing APIs, tenant-bound data, scoped credentials, audit/data lifecycle, scheduler/outbox/resilience and bounded observability.
- Refresh the web/auth/AI starters; add optional structured AI/retrieval/tool contracts and bounded JS/Dart offline synchronization.
- Validate Android 11 OpenGL HTTPS/auth-loss/tenant isolation, real-file contracts and standalone restarts; document the exact limits of this synthetic native lab.
- Add the Corevia logo and a public release support/deferred-validation matrix. See `docs/v4/release.md` for supported scope and `docs/v4/optional-validation.md` for checks that were not performed.

## Development history (V3/V4)


- Add optional V4 idempotent sync API mutations with actor/tenant-bound atomic receipts, bounded JS/Dart offline queues and current-auth transports. Preserve queued edits across lost acknowledgments/auth loss, require explicit conflict resolution and share queue formats across SDKs. Add native HTTP acceptance and host-app Flutter/React Native page examples; native device/storage acceptance remains separate.

- Add V4 contract-validated AI JSON output, immutable knowledge revisions, active-revision-filtered SQL/Qdrant retrieval, bounded evaluations and one-use permissioned tools with human session confirmation. Refresh the optional shared AI page with multilingual/RTL themes, streaming/cancellation and accessible feedback; keep external models, databases and tool isolation optional and explicitly configured.

- Add opt-in bounded PHP/Python telemetry, OTLP traces/delta metrics, private operations routes and development inspection. Propagate cooperative work budgets/trace context over CVP/2 HTTP/process calls and shared jobs; reject outbound redirects and bound slow response reads. Add durable outbox attempt history, fixed signed webhook delivery, shared SQL replay reservations and controlled stable-ID redelivery.

- Add bounded V4 SQL scheduling with named cron/timezone/DST semantics, atomic seven-day dispatch reservations, overlap skipping, scoped cleanup and explicit dead-job inspection/retry. Add shared circuit breakers, fenced recovery probes, retry quotas, jitter and deadline-aware retry execution. Extend disposable service contracts across V4 identity, scheduler, resilience, outbox and connected-client storage.

- Add local V4 identity capabilities: scoped machine credentials, provisioned organization OIDC assurance, chained audit/checkpoints, resumable application-data erasure and optional WebAuthn verification. Refresh all auth starters with multilingual RTL layouts, themes and native React account management. Source-bound local acceptance passes all 21 configured checks; real services/devices/providers, manual review and remaining operations/AI/release gates are still open.

- Begin local V4 daily-development APIs: checksummed application SQL migrations, prepared joins/pagination, seeders/repositories, explicit HTTP/auth/mail/job/AI test helpers, nested validation, versioned API envelopes/OpenAPI, scoped bearer credentials, private files and localization primitives. Refresh the database-free welcome/workspace with responsive navigation and persistent themes.
- Add experimental V4 tenant-bound SQL/document/cache/file/retrieval adapters and signed job envelopes, SQL transactional outbox, webhook signature/replay contract, cooperative deadlines, conservative tenant usage budgets and resumable revision/tombstone synchronization. These increments are not completion of the full V4 identity/operations/AI roadmap. See `docs/v4/progress.md` for remaining gates and local acceptance commands.

- Add local V3 SQL auth storage/migrations, credential-version session checks, atomic recovery/verification tokens, private preview delivery and a production delivery port. Add recovery/verification pages across all starters and verified-email middleware. MySQL/PostgreSQL service checks are configured in CI; local coverage includes JSON and SQLite.
- Add the local V3 base auth milestone: safe one-command Bootstrap/Tailwind/React starters with offline assets, session/password services, private JSON storage, CSRF/origin checks, rotation/logout, attempt limits and browser coverage. SQL auth storage, recovery/verification and MFA remain separate phases.
- Add V3 runtime profiles with a lazy module catalog, profile-aware database-free API/worker/realtime boot, feature guards and artifact profile verification. Add static PHP/Python/frontend architecture rules, negative fixtures and local CI configuration.
- Begin V3 foundations: explicit canonical module composition and graph inspection; private signed config/source artifacts with drift verification; scoped HTTP, flow, CLI, job, websocket and Python work; shared application-contract generation for PHP, JavaScript/TypeScript, Python and Dart. See `docs/v3/foundations.md` for opt-in APIs and limits. This is not a V3 release.
- Prepare public source downloads with local-only ignore rules, archive exclusions, contributor/security guidance and first-application setup instructions.

## 2.0.0 — 28 October 2026

- Add named lazy SQL/document connections, prepared query builder, nested transactions and explicit portable SQL flow-store migration for MySQL, PostgreSQL and SQLite.
- Add optional native MongoDB and local JSON document adapters with a shared contract and extensible connectors.
- Add a database-free responsive starter website, web routes file, controllers, escaped PHP views, named URL generation, groups, constraints, resource routes and safe local redirects.
- Add signed CSRF middleware, validation examples, HTML/HEAD responses and database CLI commands.
- Add real database-service CI contracts and live starter-page/form tests.

## Unreleased — V2 M2/M3

- Add durable pause/resume, event and human checkpoints, compensation records, retry policies, output contracts, and cooperative action deadlines.
- Add a database-free JSON run store and an optional parallel-executor contract with conflicting-output rejection.
- Add dual CVP/1 and CVP/2 envelopes, version-matched replies, parent trace metadata, signed HTTP request hooks, and a bounded local process transport.

## Unreleased — V2 M4–M7

- Add authorized presence, public wildcard rooms, versioned events, reconnect metadata, and optional pub/sub fan-out.
- Add the JavaScript createCorevia/action facade and dual-version Python clients/workers with shared contract fixtures.
- Add run inspection, scheduled jobs, configuration cache commands, event generation, compatibility scans and explicit update checks.
- Add persisted per-attempt timing and exception-class metadata without exposing exception messages.
- Rename the Composer skeleton to corevia-framework/corevia, make PDO optional, and prepare a separable core manifest without publishing packages.

## Unreleased — V2 M1

- Add kernel lifecycle states, timing records, readiness/shutdown hooks, and execution guards.
- Add optional module manifests and lifecycle hooks with failure isolation and dependent cleanup.
- Add configuration overlays, JSON cache, lazy service factories, and capability discovery.
- Release module resources in the bundled HTTP and CLI adapters.
- Add a database-free kernel example, regression tests, and migration guidance.
- Preserve V1 flow, protocol, SDK, and optional database behavior.

## 1.0.0

Preserved the original modular action/flow runtime, CVP/1 interoperability, HTTP/CLI/realtime adapters, SDKs, SQLite demo, and database-free task learning project on `main` and the `v1.0.0` tag.
