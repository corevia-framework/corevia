# One-command admin installation

The admin starter is application code backed by real identity and metadata stores.
It does not install a CRM, ERP or CMS. The PHP Bootstrap and Tailwind variants include
prebuilt assets and their license notices; neither requires Node or an external CDN.
React admin is deliberately rejected with instructions to use the authenticated API,
rather than installing a nonfunctional dashboard.

## Install

On a fresh eligible web application with PHP 8.2+ and the selected PDO driver:

~~~sh
php corevia admin:install
~~~

The same invocation asks for name, email and a hidden strong password, creates the required
schema and first administrator, registers routes, and prints the verified login URL.
Passwords must contain at least 12 characters and at most 72 bytes. They are never CLI
arguments, generated defaults, console output or source files.

~~~sh
php corevia admin:install --layout=sidebar --theme=teal --stack=bootstrap
php corevia admin:install --layout=topnav --primary-color="#087F8C" --secondary-color="#263238"
php corevia admin:status
php corevia serve --host=127.0.0.1 --port=8081
~~~

Open /admin/login using the configured APP_URL. Configure HTTPS APP_URL and secure hosting
for production; existing AuthService production HTTPS/cookie checks still apply.
Interactive password entry uses the connected terminal; automation should use one of:

~~~sh
php corevia admin:install --credentials-stdin
php corevia admin:install --credentials-file=/private/path/bootstrap.json
~~~

The stdin form reads one JSON object on one line. The private JSON file contains name,
email and password fields. Obtain the password from a secret manager or a hidden prompt.
Do not put it in a shell command, Git, a public directory, a CI log or chat. On Unix,
the credential file must have mode 600 or stricter. Delete your private bootstrap file
after successful installation. The installer does not own or delete that input file.

The installer checks the output plan and /admin route namespace before writing. Existing
files are never force-overwritten. It checks assets, runtime registration and the login
route within the installation rollback boundary. Database schema changes happen here,
not during Composer installation or an HTTP request.

## Generated application files and storage

- app/Admin/AdminModule.php and module.json: explicit module registration.
- app/Admin/Controllers/AdminController.php: application-owned controller extending the
  tested admin runtime.
- app/Admin/Models/AdminData.php: application-owned metadata repository.
- app/Admin/database/admin-migrations: checksummed migrations executed by the existing
  MigrationRunner against the private metadata connection.
- resources/views/admin/page.php: editable semantic layout, breadcrumb, user menu and
  navigation.
- routes/generated/admin.json and config/scaffolds.json: explicit route and owner references.
- public/assets/admin-framework.css and admin-LICENSES.txt: prebuilt selected-stack assets.
- storage/admin/metadata.sqlite: roles, managed identity references, settings and audit.
- storage/admin/identity.sqlite: fresh-app identities using existing SqlAuthStore.
- storage/admin-installation.json: private installation stage and owned-file hashes.

SQLite files are used only in private-file mode. With a configured MySQL/PostgreSQL connection,
metadata and fresh admin identities live in that database, using the existing SQL auth store.
Migrations contain explicit DDL for all three drivers. Pre-existing unowned admin tables are
refused; back up an existing application database before an explicit install. Live external
SQL acceptance is recorded separately from local SQLite results.

Storage is private and excluded from source distributions. Do not deploy storage under
a public document root. Preserve it across deployments and back it up with the rest of
your private application state.

Admin metadata uses a dedicated connection. A JSON/NoSQL-default or SQLite app uses private
SQLite files by default; configured MySQL/PostgreSQL defaults are selected without copying
or editing credentials. --connection=NAME selects a configured SQL connection explicitly.
SQLite metadata and identities use separate files; MySQL/PostgreSQL use separate PDO connections.
Existing application database URLs, credentials and driver configuration are preserved. Existing SQL, JSON and snapshot
identity adapters are reused through their normal APIs. The built-in adapters implement
the optional IdentityDirectory port so user management can show existing application
accounts without reading auth internals from the admin layer. A custom adapter must
implement that port before installation.

The required admin schema is intentionally separate from the application's normal
database/migrations directories: a routine app migrate must not accidentally apply admin
metadata DDL to another database.

## Real functions and authorization

The dashboard displays current identity/role/audit counts. Recent audit details require
audit permission. The panel includes:

- Session-bound login/logout, profile name changes and password changes with current-password
  confirmation, session regeneration and existing MFA checks when configured.
- Searchable, paginated identity directory; real account creation, profile changes, disable/
  reactivate, password changes, role assignments and account deletion.
- Persistent roles with explicit known permissions. Superadmin is protected; wildcards,
  unknown permissions and conflicting legacy application roles are rejected.
- Persistent application name, logo, contact email, timezone, SEO description, mail sender
  display name, sidebar/top navigation, ten theme presets and validated custom colors.
- Audit records containing actor, action, target and time. Request bodies, passwords,
  tokens and SMTP secrets are not logged.
- Authenticated JSON administration at /admin/api/users, roles, permissions, settings and
  audit. Cookie-authenticated writes require X-CSRF-Token, including DELETE.

Both pages and API actions enforce server authorization. User-write permission alone
does not grant the ability to assign roles; role changes require role-management permission.
Self authority changes and removal of the final active super administrator fail with 409.
Role permission reads use current metadata so revocation is respected in long-running
processes too.

Logo uploads accept actual PNG, JPEG or WebP files up to 32KiB and 1024 by 1024 pixels.
They use server upload records, random private filenames and an explicit image response
with nosniff. SVG and path/filename selection from client input are rejected.

An application with a configured account lifecycle service must use that service for
account deletion; admin deletion refuses to bypass retention, holds or application cleanup.
Normal admin metadata operations do not replace that existing V4 subsystem.

## Existing auth and recovery

Install an auth starter before admin:install when you also want its public login/account
screens. Existing auth settings and files are preserved. Promoting an existing email
requires its current password; the installer does not overwrite its credential.
Unrelated application role assignments remain intact.

A fresh admin-only app has one identity store, not a second parallel registration system.
A later starter:auth operation refuses to silently replace that store. Adopt/migrate the
existing identity configuration explicitly, or choose auth-first when creating the app.

Rerunning a completed installation does not create another administrator or reset passwords.
Owned source hashes detect edits; modified admin files are reported and preserved.
The private receipt records preparation/schema/account/completion stages. An interrupted
installation can resume with matching owned files and the same verified bootstrap account.

Source-file rollback only restores files the generation plan still owns. Database state
and an external identity adapter have independent transactions; a failed cross-store
operation must not be described as globally atomic. Inspect admin:status, preserve a backup
and resume deliberately. Do not delete an existing identity/database to repair an install.

## Evidence

The automated HTTP suite tests a clean one-invocation install, login, live counts,
user and role changes, permissions, settings, denied requests, CSRF, logout,
idempotent rerun, interrupted-stage recovery and edited-file refusal. It also runs
against an existing JSON auth starter and verifies that its configuration is unchanged.

The optional Chrome suite performs real login, captures desktop/mobile screens, changes
all ten themes and reloads them, uploads a real PNG through multipart HTTP and rejects
SVG. Run with the existing development Playwright installation configured through
COREVIA_PLAYWRIGHT; this is a development test dependency only.

See [the implementation report](REPORT.md) for the exact measured results,
screenshots and any acceptance checks not executed on this machine.

## Captured browser screens

These are screenshots of the actual isolated acceptance application with test-only identities
and real SQLite-backed counts, not design mockups.

![Admin sign in](images/admin-login.png)
![Bootstrap desktop dashboard](images/admin-dashboard-desktop.png)
![Mobile user directory](images/admin-users-mobile.png)
![Teal settings](images/admin-theme-teal.png)
![Blue settings](images/admin-theme-blue.png)
![Dark settings](images/admin-theme-dark.png)

Successful fixtures are removed by default. Set COREVIA_KEEP_FIXTURES=1 only when local
inspection is needed; retained fixture databases remain private, ignored test data.

## Ten admin theme presets

All presets work with Bootstrap or Tailwind and sidebar or top navigation:

| Theme | Primary | Secondary | Style |
| --- | --- | --- | --- |
| teal | #0f766e | #263238 | Light teal |
| blue | #1d4ed8 | #1e3a8a | Light blue |
| dark | #0f766e | #263238 | Dark teal |
| emerald | #047857 | #064e3b | Light green |
| violet | #6d28d9 | #4c1d95 | Light purple |
| rose | #be123c | #881337 | Light rose |
| amber | #b45309 | #78350f | Light amber |
| slate | #475569 | #0f172a | Light neutral |
| ocean | #0e7490 | #155e75 | Light cyan |
| midnight | #2563eb | #334155 | Dark blue |

~~~sh
php corevia admin:install --stack=bootstrap --theme=violet
php corevia admin:install --stack=tailwind --theme=midnight
~~~

Use one command in a fresh app. A completed installer remains idempotent: change an
existing panel under Settings instead of rerunning installation to change appearance.

In Settings, choose a theme and click **Apply preset** to load its primary/secondary
colors. **Save settings** preserves the color values currently entered in the form.
Both actions persist the selected theme/navigation. Custom color overrides remain
supported; an explicit preset application resets them to the selected palette.

For API clients, changing theme with PATCH /admin/api/settings and no explicit color
fields applies the preset colors. Explicit primary/secondary values override the
corresponding defaults. Existing stored colors are not rewritten on upgrade or page load.
CLI --primary-color and --secondary-color override the chosen preset during installation.
No database migration, Node build or remote asset download is needed for these themes.

### Additional preset previews

![Emerald admin settings](images/admin-theme-emerald.png)

![Violet admin settings](images/admin-theme-violet.png)

![Rose admin settings](images/admin-theme-rose.png)

![Amber admin settings](images/admin-theme-amber.png)

![Slate admin settings](images/admin-theme-slate.png)

![Ocean admin settings](images/admin-theme-ocean.png)

![Midnight admin settings](images/admin-theme-midnight.png)

## Dedicated sign-in page

The administrator login now has a standalone, responsive card with app branding,
full-width email/password fields, password-manager autocomplete and inline login errors.
It does not use the dashboard sidebar, breadcrumb or navigation spacing. The optional
two-factor input is inside a keyboard-accessible expandable section.

Fresh installations create resources/views/admin/login.php as an app-owned view.
Existing installations without that file use the framework's bundled fallback, so no
administrator reinstall, password reset or customization overwrite is necessary.
CSRF, rate limiting, session rotation and authentication behavior are unchanged.
All ten palettes work on Bootstrap and Tailwind; no frontend build or JavaScript is required.

There is no universal framework default administrator password. The private local
staging account is generated during setup; its credentials are kept in the ignored
storage/local-stage/credentials-private.json file.

![Responsive administrator sign in](images/admin-login-mobile.png)


## Workspace design

The generated workspace uses a neutral canvas and surfaces with the selected theme as
an accent. All ten presets support sidebar and top navigation. Narrow screens use
touchable scrolling navigation and contained horizontal table scrolling; the document
itself remains within the viewport. Native controls, visible focus states and semantic
labels work without JavaScript, external fonts or a CDN.

Dashboard totals and activity come from the configured stores. Shortcuts and the activity
feed respect the current user's permissions. No synthetic charts, growth percentages or
placeholder metrics are supplied. Users and audit use structured data tables; roles use
permission grids; settings separate general information, appearance and mail identity.

New installations receive an editable resources/views/admin/page.php from the bundled
packages/auth/resources/views/admin/page.php template. Workspace styles are scoped to
body.admin-shell. Existing application-owned views are never overwritten automatically:
compare the bundled template with your view, back up custom changes, and merge the desired
markup deliberately. Do not rerun admin:install to overwrite a customized installation.

![Admin workspace](images/admin-dashboard-desktop.png)

![User management on mobile](images/admin-users-mobile.png)
