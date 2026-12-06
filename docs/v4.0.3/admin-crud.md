# Native admin CRUD integration

Use --admin with make:crud to mount a real generated resource in the existing admin
workspace. It uses the installed admin controller/layout, theme, branding, CSS, native
components and session/CSRF boundary. No additional frontend framework, Node build,
SQL schema for permissions, or runtime dependency is required.

## New resource

~~~sh
php corevia admin:install
php corevia make:crud Invoice --module=Billing --admin --fields="reference:string:unique,amount:decimal(10,2),active:boolean" --menu-label="Invoices" --menu-icon=file --menu-order=10 --menu-group=Finance
php corevia migrate --module=Billing
php corevia test:app
php corevia serve
~~~

The installer privately prompts for the initial administrator; there is no default public
password. Configure the existing SQL connection before migrating. Resource models use
the normal application data connection; selecting a different admin metadata connection
does not silently repoint application data.

The example mounts /admin/invoices and /admin/api/invoices, with normal create/show/edit,
PUT/PATCH and DELETE endpoints. The Billing module does not add another URL prefix.
Route names are admin.billing.invoices.* and admin.api.billing.invoices.*.
For example, admin.billing.invoices.index names the listing.

The generator returns actual web/API URLs, permission names, whether an existing resource
was integrated, and the next migration command. It checks the protected runtime routes
after generation. It does not automatically run destructive database operations.

Root-level resources are supported:

~~~sh
php corevia make:crud Device --admin --fields="name:string,active:boolean" --menu-icon=box --menu-group=Equipment
php corevia migrate
~~~

This creates /admin/devices and /admin/api/devices, with admin.resources.devices.*
permissions. All resource/model names are dynamic.

## Existing generated resources

~~~sh
php corevia make:crud AssetTag --module=Assets --web --api --fields="name:string:unique,active:boolean"
php corevia make:crud AssetTag --module=Assets --admin --menu-label="Asset tags" --menu-icon=box --menu-group=Inventory
~~~

A previously declared model makes --admin an integration operation. Existing model,
controller, request, policy, serializer, service, views, factories, tests and migrations
are not regenerated or overwritten. Admin route/menu JSON is added separately. Existing
resource controllers and middleware from the canonical standalone web/API declarations
are retained, including different custom controllers for each mode. Existing controllers
must extend ResourceController and remain bound to the declared generated model.
Missing required resource files produce an error; partial resources are not silently adopted.

The inherited ResourceController actions use the shared admin component on admin URLs.
Existing custom action overrides continue executing. Overrides that render their own HTML
can call the installed AdminPanel::resourcePage(request, title, trustedContent, status)
to opt into the same shell. Custom policies remain additional restrictions; they cannot
bypass the outer authentication, CSRF or resource-permission middleware.

Existing standalone URLs remain available under their original middleware and policies.
Adding --admin does not retroactively revoke access to other endpoints. Review or remove
old route declarations explicitly if the resource should have only admin URLs. No PHP is
automatically rewritten to remove those routes.

## Resource permissions

For the module example, the role editor and /admin/api/permissions discover:

- admin.resources.billing.invoices.view
- admin.resources.billing.invoices.create
- admin.resources.billing.invoices.update
- admin.resources.billing.invoices.delete

Permissions come from validated, enabled resource declarations. There is no web-request
migration or automatic grant to ordinary roles. The reserved superadmin role includes
registered resource permissions at runtime; other roles must receive explicit grants.

view protects listing/detail and controls sidebar visibility. create, update and delete
independently protect their forms/mutations. Action buttons follow these grants. Giving
resources.read/resources.write alone does not grant access to an admin resource.
Membership must be active, and current session/identity/role checks still apply.
Existing owner/tenant constraints and custom policies remain in force.

For normal workspace navigation, also give the role admin.dashboard (and admin.profile
when appropriate). Create/update-only users can use their direct form URL without view;
successful saves return to an accessible form rather than redirecting to a forbidden detail.
Deleting without view returns to the admin workspace. API responses retain the existing
data/meta/error envelopes and 201/204/403/404/409/419/422 statuses.

## Menu configuration and collisions

| Option | Meaning |
| --- | --- |
| --menu-label="Invoices" | Nonempty UTF-8 text, up to 100 bytes |
| --menu-icon=file | table, users, briefcase, box, folder, chart or file |
| --menu-order=10 | Integer from -1000 to 1000 |
| --menu-group=Finance | Nonempty UTF-8 group text, up to 80 bytes |
| --admin-path=archived_invoices | Unique lowercase single segment; choose on initial integration |

Groups stay together and are ordered by their earliest item order; items have stable
order/label/key tie breaking. Icons use built-in safe SVG paths, not arbitrary HTML.
Labels/groups and record values are escaped.

Two different modules with the same default resource URL collide intentionally. Choose
a distinct --admin-path for one; permissions remain namespaced by resource owner.
Core admin paths such as users, roles, settings, login, assets and api are reserved.
No duplicate module/resource prefix is appended.

Disabled/unhealthy owner modules have no resource routes, menu entries or registered
resource permissions. Disabling the Admin owner also suppresses integrated resources
without making unrelated pages fail. Restart long-running processes after changing
module configuration; existing live role resolution still applies within a booted app.

## Dry-run and safe regeneration

~~~sh
php corevia make:crud Invoice --module=Billing --admin --fields="reference:string:unique,amount:decimal(10,2),active:boolean" --dry-run
php corevia make:crud Invoice --module=Billing --admin --menu-order=5 --menu-label="Billing invoices"
~~~

Dry-run validates installation, metadata, file ownership, declared URL collisions and
options without writing source, starting migrations or executing application bootstrap.
Runtime controller/provider verification happens during actual generation.

Repeat integration safely updates only the canonical admin route/menu JSON and scaffold
registry. Existing PHP and migrations are retained, even when customized. Unknown/custom
metadata paths, route behavior collisions, PHP metadata paths and schema changes are
refused. Use explicit migrations for schema changes. An established admin URL is not
silently renamed by regeneration.

--admin inherits stack/layout/branding from the installation; do not pass --stack,
--layout or --prefix. --no-views and --no-routes conflict with a native admin resource.
Ordinary standalone make:crud behavior remains unchanged when --admin is absent.
Menu options require --admin.

Writes use the existing generation lock, ownership snapshots and rollback. If verification
fails, newly generated unchanged files are removed and prior manifests restored; unrelated
application files are retained. Private runtime/database state is not deleted as rollback.

## Custom layouts and components

New admin layouts include the trusted admin_resource_menu slot. Existing stock layouts
are supported without editing their PHP: the runtime inserts the same menu into their
admin-nav-links container if the explicit slot is absent. Sidebar and topnav share the
same catalog, theme, branding and local confirmation/navigation script.

For a fully custom layout without that stock container, render the supplied slot at the
desired location:

~~~php
<?= $admin_resource_menu ?? '' ?>
~~~

The value is framework-rendered trusted HTML containing only authorized links. No
application-owned layout is rewritten. A custom resources/views/admin/resource.php can
override the common CRUD component; otherwise the framework component is used. It receives
resource_page, entry, allowed, query, fields, base, csrf, row, record_id, errors, page
(for listings), auth and settings. Keep output escaped and mutation forms CSRF protected.

## Troubleshooting

- Missing/incomplete panel: run admin:status, then finish admin:install using private input.
- Disabled Admin owner: enable its existing module declaration before generation.
- Worker/realtime profile: generate under an HTTP-capable web/api/full profile.
- Custom route provider: explicitly delegate generated declarations to
  Corevia\Cli\GeneratedRoutes::register. Generation refuses success if the protected
  routes were not actually mounted and rolls its owned changes back.
- A view missing a menu: use the documented menu slot or retain the stock nav container.
- Database/table errors: configure the normal resource SQL connection and run its
  migrations; the generator never invents production connection credentials.
- Forbidden access: grant the resource's exact action permissions to an active admin
  role; existing business policies and owner/tenant scope can still deny access.

## Automated checks

tests/v403/admin-crud.php checks metadata boundaries, scoped grants, active membership,
ownership, escaping and independent mutation guards. tests/v403/admin-crud.py tests real
CLI/HTTP applications on Bootstrap/SQL identity and Tailwind/JSON identity, including
fresh/existing/root resources, custom PHP/middleware/component preservation, rollback,
safe regeneration, collisions, permissions, CSRF, XSS, search/pagination and disabled
owners. Its Playwright companion performs real web create/edit/delete, confirmation,
mobile navigation and inherited branding/theme checks.

~~~sh
php tests/v403/admin-crud.php
python tests/v403/admin-crud.py
~~~

Set COREVIA_PLAYWRIGHT to the installed playwright-core module for browser acceptance.
It uses Chrome on Windows and Playwright Chromium on Linux. Native PHP tests run in the
existing test command; CLI/HTTP tests are included in the prepared PHP CI matrix and the
browser job. Local acceptance adds the v403-admin-crud gate. Test files use disposable
private fixtures and synthetic accounts, not production sites or credentials.
