# Corevia v4.0.4 — Security, Stability & Production Reliability

V4.0.4 is a maintenance release for security hardening, production HTTP and runtime reliability.
GitHub publication requires the maintainer's authorization and passing local/CI integrity
checks on the exact final source. Historical reports retain their original pre-publication verdicts.

This patch preserves the V4 architecture, modular packages, CVP/1 and CVP/2, existing SDK
contracts, SQL/NoSQL adapters, admin themes and application-owned files. It adds no mandatory
third-party PHP or Python runtime dependency and requires no framework schema migration.

## Security and integrity

- Redact credential-bearing structured context, including cookies, sessions, recovery codes,
  signing keys and payloads. Bound recursive/referenced contexts and message size, keep objects
  and open/closed resources opaque, and tolerate invalid UTF-8.
- Preserve generic HTTP/API responses, original kernel failures, independent module activation/cleanup, remaining shutdown hooks and
  event-listener error collection when diagnostic sinks are unavailable.
- Include views/resources, public entry/assets and the CLI entry point in default signed source
  discovery. A modified view or entry file now invalidates the compiled artifact.
- Require optional stable WebAuthn 5.3.18 or newer within the validated 5.3 branch; the isolated
  acceptance lock uses 5.3.20 with patched transitive dependencies. Applications enabling
  passkeys must update and audit their own optional Composer lock.
- Add privacy-safe optional passkey ceremony diagnostics without changing authentication,
  CSRF, origin/RP, challenge, MFA or credential verification requirements.
- Add fail-closed Composer/npm/Python development advisory checks. Registry failures are not
  clean audits; the root Composer project explicitly has no third-party packages to audit.

## Runtime and developer reliability

- Fix false HTTP 413 responses for body-less Nginx/PHP-FPM requests with an empty FastCGI
  CONTENT_LENGTH parameter, retaining malformed-length rejection and bounded body reads.
- Add doctor severities and remediation while retaining existing JSON fields. Correct false
  unhealthy results for intentionally disabled optional modules.
- Add global `--version`/`-V` without shadowing an existing application `version` command.
- Launch PHP development server/tests without shell interpolation, preserving Windows paths
  containing spaces, exclamation marks and percent signs; retain streamed output and exit codes.
- Report non-Git application release-check applicability explicitly, keeping `ready=false`
  instead of inspecting an unrelated parent repository or accepting missing release evidence.
- Recognize the actual released v4.0.3 source in staged upgrades, retaining custom application
  code/views, identities, private state, migration history and the original rollback copy.
- Extend typed CRUD/constraint/rollback/CAS, concurrent migration, source-drift, browser and
  process-cleanup acceptance. Add focused development-only PHPStan and prepared Windows/MariaDB
  CI jobs without removing existing required checks.

## Upgrade and limits

Read the [upgrade guide](UPGRADE.md), [deployment guidance](DEPLOYMENT.md) and
[initial implementation/testing report](REPORT.md) and [latest server acceptance report](SERVER_TESTS.md).
All 51 selected post-fix local acceptance gates and the documented real service checks
passed on the recorded snapshots. Final publication additionally requires refreshed local
evidence and successful required GitHub CI on the final commit.
Rebuild signed artifacts after reviewing the expanded source roots; retain existing keys and
backups. Existing generated PHP is not overwritten. Generic CRUD retains its previous write
semantics; simultaneous-editor protection requires an explicit application revision policy.

The historical intermittent passkey enrollment 401 remains unassigned to a confirmed root
cause. Virtual-authenticator tests and new diagnostics are not physical-device certification.
Actual Linux, MySQL/PostgreSQL/MongoDB/MariaDB and isolated Nginx/FPM HTTPS acceptance
passed for the versions listed in the server report. Commercial hosting/cloud, real identity
providers and other unavailable targets must not be advertised as newly accepted environments.
Root-mounted hosting remains the documented URL contract; arbitrary subdirectory mounting is
not certified by this patch. Local tests are not an independent security audit or a production SLO.

## Known issue and release scope

The maintainer authorized this maintenance release with the disclosed optional passkey
limitation. Historical intermittent enrollment HTTP 401 is not reproduced to a confirmed
root cause and is **not claimed fixed**. Linux/Windows virtual-authenticator and negative
verification tests pass without relaxing authentication, CSRF, origin/RP or verification rules.
That evidence does not certify physical authenticators or establish the cause of every rejection.

This patch ships the independently verified core HTTP, diagnostic, data/upgrade and CLI fixes.
It must not be advertised as resolving the enrollment issue. Passkey-dependent deployments
should complete physical-authenticator acceptance in their own staging environment before
enabling that optional capability. A release claiming the enrollment defect resolved remains
blocked until it is investigated and verified. No authentication bypass was demonstrated by
the tested paths; an unknown root cause is not treated as a security certification.

Commercial hosting/cloud, real identity-provider consent, Docker, other physical mobile,
long workloads and independent security certification retain their documented deferrals.
Required source-matched local tests and GitHub CI cannot be waived. Packagist publication
and deployments of existing production applications are outside this GitHub release approval.
