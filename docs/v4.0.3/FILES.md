# Changed tracked files

Generated from the reviewed v4.0.3 candidate diff. Private fixtures, credentials, logs,
worktree state and reports under storage are ignored and absent from the distribution.

| File | Purpose |
| --- | --- |
| .env.example | Current candidate release/changelog/configuration instructions; preserve published history. |
| .github/workflows/ci.yml | Prepare new regressions for existing PHP matrix and browser CI job. |
| CHANGELOG.md | Current candidate release/changelog/configuration instructions; preserve published history. |
| README.md | Current candidate release/changelog/configuration instructions; preserve published history. |
| config/bootstrap.php | Use sanitized availability metadata on the public sample health endpoint. |
| docs/v4.0.3/AUDIT.md | Audit, operator/upgrade/release/report documentation and current acceptance target. |
| docs/v4.0.3/FILES.md | Audit, operator/upgrade/release/report documentation and current acceptance target. |
| docs/v4.0.3/README.md | Audit, operator/upgrade/release/report documentation and current acceptance target. |
| docs/v4.0.3/RELEASE_NOTES.md | Audit, operator/upgrade/release/report documentation and current acceptance target. |
| docs/v4.0.3/REPORT.md | Audit, operator/upgrade/release/report documentation and current acceptance target. |
| docs/v4.0.3/UPGRADE.md | Audit, operator/upgrade/release/report documentation and current acceptance target. |
| docs/v4/acceptance.json | Audit, operator/upgrade/release/report documentation and current acceptance target. |
| packages/auth/resources/admin-workspace.css | Progressive admin menu/dialog asset, view include and responsive styling. |
| packages/auth/resources/admin-workspace.js | Progressive admin menu/dialog asset, view include and responsive styling. |
| packages/auth/resources/views/admin/page.php | Progressive admin menu/dialog asset, view include and responsive styling. |
| packages/auth/src/AdminAccounts.php | Existing-identity operator recovery, scoped throttle clearing, strict origins and admin presentation. |
| packages/auth/src/AdminPanel.php | Existing-identity operator recovery, scoped throttle clearing, strict origins and admin presentation. |
| packages/auth/src/AtomicAuthStore.php | Existing-identity operator recovery, scoped throttle clearing, strict origins and admin presentation. |
| packages/auth/src/AuthService.php | Existing-identity operator recovery, scoped throttle clearing, strict origins and admin presentation. |
| packages/auth/src/IdentityRules.php | Existing-identity operator recovery, scoped throttle clearing, strict origins and admin presentation. |
| packages/auth/src/LoginRecoveryStore.php | Existing-identity operator recovery, scoped throttle clearing, strict origins and admin presentation. |
| packages/auth/src/SessionMiddleware.php | Existing-identity operator recovery, scoped throttle clearing, strict origins and admin presentation. |
| packages/auth/src/SqlAuthStore.php | Existing-identity operator recovery, scoped throttle clearing, strict origins and admin presentation. |
| packages/cli/src/AdminInstaller.php | Private input and account commands, origin diagnostics/serve, catalog/test registry and preflight ownership. |
| packages/cli/src/AdminUsers.php | Private input and account commands, origin diagnostics/serve, catalog/test registry and preflight ownership. |
| packages/cli/src/AuthDiagnostics.php | Private input and account commands, origin diagnostics/serve, catalog/test registry and preflight ownership. |
| packages/cli/src/CommandCatalog.php | Private input and account commands, origin diagnostics/serve, catalog/test registry and preflight ownership. |
| packages/cli/src/Console.php | Private input and account commands, origin diagnostics/serve, catalog/test registry and preflight ownership. |
| packages/cli/src/PrivateInput.php | Private input and account commands, origin diagnostics/serve, catalog/test registry and preflight ownership. |
| packages/cli/src/ScaffoldPlan.php | Private input and account commands, origin diagnostics/serve, catalog/test registry and preflight ownership. |
| packages/core/src/FailureReportingQueue.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/FlowEngine.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/JobCancelled.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/JobControl.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/JobWorker.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/Kernel.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/LocalEventBus.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/MemoryRunStore.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/ModuleRegistry.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/core/src/Version.php | Idempotency tuple indexing, sanitized exceptions, acknowledged cancellation and optional diagnostic port/version. |
| packages/http/src/ErrorPage.php | Strict public origins, opt-in proxy context, debug privacy and route metadata/lazy group isolation. |
| packages/http/src/Request.php | Strict public origins, opt-in proxy context, debug privacy and route metadata/lazy group isolation. |
| packages/http/src/Router.php | Strict public origins, opt-in proxy context, debug privacy and route metadata/lazy group isolation. |
| packages/http/src/TrustedProxy.php | Strict public origins, opt-in proxy context, debug privacy and route metadata/lazy group isolation. |
| packages/http/src/WebOrigin.php | Strict public origins, opt-in proxy context, debug privacy and route metadata/lazy group isolation. |
| packages/persistence-pdo/src/SqlCoordinator.php | Fenced, allowlisted SQL job failure metadata without new schema. |
| tests/v4/composer-project.py | Read Composer archive fixture version from central PHP source. |
| tests/v402/admin-browser.cjs | Preserve error-code assertion and extend released-source/admin upgrade verification. |
| tests/v402/upgrades.py | Preserve error-code assertion and extend released-source/admin upgrade verification. |
| tests/v403/accounts.php | New native, real CLI/HTTP and browser regression coverage. |
| tests/v403/admin-browser.cjs | New native, real CLI/HTTP and browser regression coverage. |
| tests/v403/origin.php | New native, real CLI/HTTP and browser regression coverage. |
| tests/v403/privacy.php | New native, real CLI/HTTP and browser regression coverage. |
| tests/v403/regressions.py | New native, real CLI/HTTP and browser regression coverage. |
| tests/v403/reliability.php | New native, real CLI/HTTP and browser regression coverage. |
| tools/release_version.py | Central version reader, immutable v4.0.2 baseline and full acceptance gate integration. |
| tools/v4-acceptance.py | Central version reader, immutable v4.0.2 baseline and full acceptance gate integration. |
| tools/v4-package.py | Central version reader, immutable v4.0.2 baseline and full acceptance gate integration. |
