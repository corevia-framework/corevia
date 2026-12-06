# Admin CRUD implementation review

This addition is local v4.0.3 work after the initial release candidate. It has not been
merged, pushed, tagged, released or submitted to a package registry by this task.
[Usage and customization](admin-crud.md).

| Requirement | Implementation |
| --- | --- |
| --admin CLI option and discoverability | CommandCatalog flags, help example and actionable prerequisites |
| Installed layout, theme, branding and CSS | ResourceController delegates admin pages to the installed AdminPanel controller; shared resource component supports an application-owned override |
| Automatic sidebar registration | Explicit resource metadata becomes a grouped, escaped, permission-filtered menu; new slot plus stock-layout compatibility insertion |
| Clean web/API routes | /admin/<resource> and /admin/api/<resource>; module namespace affects identities and permissions, not repeated URL prefixes |
| Authentication and CSRF | Existing SessionMiddleware runs before the mandatory admin resource guard and custom business middleware |
| Four resource-specific permissions | AdminResources catalog and AdminRepository::permissions; reserved superadmin dynamically includes known resource abilities, other roles need explicit grants |
| Hidden unauthorized/disabled modules | Menu checks active admin membership and current Gate authority; disabled/unhealthy owner or disabled Admin panel omits routes/menu |
| Real CRUD UI | Shared listing/search/pagination/create/edit/show/delete component, escaped values, validation/error states and permission-aware actions; generated DataModel/FormRequest/serializer behavior reused |
| Menu configuration | Label, safe built-in icon, integer order, group and initial unique path options |
| Existing resource integration | Only admin JSON declarations are added/updated; original PHP, migrations, standalone routes, custom controllers, policies and business middleware retained |
| Missing installation/configuration | Receipt checks, disabled owner/profile diagnostics and protected runtime route verification |
| Dry-run, collisions and regeneration | Declarative preflight and existing ScaffoldPlan ownership/lock/rollback; canonical metadata paths only; schema/URL changes refused |
| Standalone compatibility | Opt-in behavior; ordinary generation and existing endpoints retain their contracts |
| No resource-specific hardcoding | Multiple module-owned/root resources and custom controller classes tested; only built-in admin namespace paths are reserved |

## Changed implementation areas

- packages/cli/src/AdminCrudRegistration.php: native admin prerequisites, declarative
  registration, canonical ownership and safe existing-resource integration.
- MvcGenerator.php: opt-in path, existing-model integration, protected route verification
  and next-step output. It does not generate another layout or rewrite resource PHP.
- CommandCatalog.php: option schemas, description and working help example.
- GeneratedRoutes.php: per-app catalog, canonical model validation and mandatory middleware
  before existing custom resource middleware.
- packages/auth/src/AdminResources.php: live catalog, permissions, role-aware menus,
  installed-shell rendering and stock/custom view compatibility.
- AdminResourceMiddleware.php: per-action admin access independent of customizable policies.
- AdminRepository.php: dynamic permission list and reserved-role inclusion without schema
  changes or ordinary-role grants.
- AdminPanel.php: dynamic permission editor and reusable installed shell/menu slot.
- ResourceController.php / ResourcePolicy.php: opt-in rendering/error/redirect integration
  and independent resource/owner/tenant action guards.
- Admin page/resource templates and workspace CSS: reusable responsive UI, legacy slot
  support and local confirmation/navigation behavior.

No third-party runtime dependency, SDK/protocol version, database schema or public release
version is changed. Existing custom PHP is read or executed through its existing contracts,
not rewritten.

## Added regression coverage

- tests/v403/admin-crud.php: native metadata/permission/membership/ownership boundaries.
- tests/v403/admin-crud.py: actual fresh applications, root and module resources,
  Bootstrap/SQL and Tailwind/JSON identity; API/web CRUD and validation, permissions,
  schema/route collisions, dry-run, repeat generation, custom PHP/controller/middleware/
  template preservation, missing/disabled installation, runtime provider rollback,
  API-only profiles, CSRF, XSS, search/pagination and disabled-module visibility.
- tests/v403/admin-crud-browser.cjs: real form create/edit/delete, confirmation Cancel/Delete,
  inherited branding/theme/topnav, empty search, mobile navigation and CSP errors.

The existing native suite includes the new PHP boundary test. Prepared CI includes the
CLI/HTTP test across PHP 8.2/8.3/8.4 and browser acceptance in the existing browser job.
The complete local acceptance plan includes v403-admin-crud; source-format and
formatter-regressions extend the final plan to 45 named gates.

Execution evidence is recorded in ignored storage/v403-admin-crud-acceptance-20261207/
and companion PHP-matrix reports. The final task response must use the measured results,
not treat the prepared plan as a pass. Previous v4.0.3 candidate results are historical
and do not substitute for verification of this addition.

## Deliberate boundaries

Existing standalone URLs are preserved with their original policy; review them explicitly
if access should become admin-only. Existing custom action overrides still run; they can
opt into the public installed-shell renderer for custom HTML. Fully custom navigation
without the stock container needs the provided menu slot. Resource SQL uses the ordinary
application connection and explicit migrations. Role grants remain explicit except for
the reserved superadmin role. Long-running processes require a restart after module
configuration changes.

Live MySQL/PostgreSQL/MongoDB, external providers, cloud/shared hosting, Docker and physical
device validation still need actual authorized disposable environments. Local SQLite,
protocol fixtures and desktop browser viewports are not certifications for those targets.
Stable publication is gated on final local acceptance and GitHub CI for the exact
release commit. Earlier candidate evidence does not certify later formatting changes.
