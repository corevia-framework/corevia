# Corevia v4.0.2 application development

These commands are implemented on the local development branch. They do not imply that
v4.0.2 has been published. Existing V4 modules, flows, HTTP handlers and auth starters remain supported.

## Data model and manual MVC

Models are small data mappers over Corevia's existing prepared PDO query builder.
They are not Eloquent models. Declare writable fields explicitly. JSON/API decimals use
strings to avoid floating-point rounding; booleans use JSON booleans. Form submissions
are validated and converted by the generated request. Relationships use explicit
services/repositories or the existing query builder's joins; there is no implicit lazy loading.

~~~sh
php corevia make:module Inventory
php corevia make:model Product --module=Inventory --table=products --migration --fields="name:string,price:decimal(10,2),active:boolean"
php corevia make:controller ProductController --resource --model=Product --module=Inventory
php corevia make:request StoreProductRequest --module=Inventory
php corevia make:middleware CheckPermission --module=Inventory
php corevia make:layout Dashboard --preset=sidebar --stack=bootstrap
php corevia make:view products/index --module=Inventory --layout=Dashboard
php corevia make:route products --resource=Product --module=Inventory
php corevia migrate
php corevia route:list --module=Inventory
php corevia serve --host=127.0.0.1 --port=8081
~~~

The module's classes live under app/Inventory and its views under
resources/views/modules/inventory. The web resource is /inventory/products.
The route generator fills missing resource form/show templates and preserves an existing
index template. A module can use an existing application-level Dashboard layout.
A custom index template remains application code; edit it to present the supplied page data.

## One-command CRUD

~~~sh
php corevia make:crud Product --module=Inventory --web --api --fields="name:string,price:decimal(10,2),active:boolean"
php corevia migrate --module=Inventory
php corevia test:app
php corevia seed:run inventory.product_seeder
php corevia route:list --module=Inventory
php corevia serve --host=127.0.0.1 --port=8081
~~~

Run this in a fresh app or choose a fresh module/model name; generation refuses to overwrite
the manual example above. The default module-scoped table is inventory_products.
The generated web resource is /inventory/products and its API is /api/inventory/products.
Without a module, the default table is products and the URLs are /products and /api/products.

The default generation includes a model, migration, resource controller, request, policy,
serializer, deterministic factory/seeder, application test and explicit route registrations.
Web mode adds an index, create, edit and show template with layout and prebuilt CSS.
It uses the same generator methods as the individual commands. No Node build or CDN is
needed for PHP templates.

POST creates a record (201 plus Location); GET lists or shows (200); PUT/PATCH updates
(200); DELETE removes it (204). Missing records return 404, invalid fields 422, invalid JSON
400 and constraint conflicts 409. Pagination defaults to 20 and is capped at 100.
Use page, per_page, sort, direction, q and allowlisted filter[field] query parameters.
The API shape is data/meta or error/code/message/fields. Legacy CVP routes retain their
existing envelope.

Web forms include CSRF, display validation errors with escaped old input, use method
overrides only on generated form routes, and redirect after successful writes. Short-lived,
signed, fixed-message cookies provide success notices; they contain no record data.

## All generator commands

Every generator supports help, module selection where relevant, safe relative names,
no-overwrite checks and --dry-run. Use php corevia help COMMAND for its exact options.
Application classes use App namespaces, never framework namespaces.

| Command | Result and relevant options |
| --- | --- |
| make:module Inventory | Explicit module catalog and manifest; --depends, --profiles, --priority, --disabled |
| make:action ProcessProduct --module=Inventory | Registers an executable action once |
| make:flow ProductPipeline --module=Inventory | Registers a flow using an actual owning action; --action selects it |
| make:model Product | DataModel with declared fields; --fields, --table, --migration, --timestamps |
| make:controller ProductController | Invokable HTTP handler; --resource or --api delegates real CRUD to ResourceController; --model selects the data model |
| make:migration CreateProductsTable | Ordered JSON migration; --create, --table, --add, --fields, --timestamps |
| make:view products/index | Escaped PHP template; --layout and --stack; React emits an actual JSX component |
| make:layout Dashboard | PHP layout with --preset=sidebar or topnav and prebuilt --stack=bootstrap or tailwind; React emits a JSX layout |
| make:request StoreProductRequest | Typed Request validation; uses the declared model's rules when it exists, otherwise a working name-field form request |
| make:middleware CheckPermission | Executable resource-write permission guard |
| make:route products --resource=Product | Named resource routes; alternatively --controller, --action, --method, --prefix, --name and --middleware |
| make:service ProductService --model=Product | DI data service over model operations |
| make:job SyncProducts | Explicitly registered pure deterministic queue handler |
| make:command ImportProducts | Explicitly registered command example with validated arguments and bounded --limit; it does not pretend to import business data |
| make:test ProductTest --model=Product | Registered isolated SQLite create/find/list/update/delete and mass-assignment test; test:app runs declarations |
| make:seeder ProductSeeder --model=Product | Development-only persistence via the model and its factory; seed:run selects the registration |
| make:factory ProductFactory --model=Product | Deterministic schema-matching sample values with explicit overrides |
| make:policy ProductPolicy | Reuses ResourcePolicy and the existing Gate |
| make:resource ProductResource | Explicit output allowlist and sensitive-field redaction |
| make:component card | Escaped PHP partial under components |
| make:crud Product | Aggregates the individual generators into the complete resource |

Module commands, jobs, seeders and tests have scoped public names to avoid collisions.
For example, Inventory's ProductSeeder is inventory.product_seeder; a module command
ImportProducts becomes inventory:import:products.

CRUD defaults to web unless only --api is specified. --web --api creates both surfaces.
Positive --model, --controller, --migration, --requests, --views, --routes and --tests are
explicit confirmations of the defaults. Their --no- counterparts opt out. Skipping a
required model/controller/request requires the existing file; skipping web views requires
the existing four templates. Contradictory flags fail before writing. --no-routes deliberately
leaves wiring to the application. React CRUD/admin are explicitly unsupported; use a generated
API and an actual React component instead of PHP inheritance disguised as React.

## Authorization and tenant data

A fresh, unconfigured development app permits the reference resource only from the actual
loopback client address. This is a local tutorial mode. Production and non-loopback requests
fail closed without configured authorization.

When auth is installed, policies require a current authenticated session and the existing
Gate's resources.read/resources.write permissions. Cookie-authenticated API writes also
require the session CSRF token. Grant permissions through the application's existing
operator policy, or the admin panel's role manager. No client input grants permissions.

Declared owner_id and tenant_id fields are server controlled. The controller obtains the
owner from AuthContext and the tenant from a trusted TenantScope. Tenant rows use the same
sql-records namespace as TenantRecords; the data model checks live tenant authority for
each operation. Resource serializers omit authority and credential fields.

## Templates and transactions

Use $__layout->extend('layouts.Dashboard'), section/start/end and yield for inheritance.
Scalar sections escape by default. Template body/partials are explicitly trusted HTML;
application data still uses $e. Legacy $__render and existing PHP templates remain supported.
Missing templates, traversal, symlinks, inheritance cycles and unclosed section buffers fail.

SqlConnection supports begin, commit and rollback. Its existing transaction callback
retains nested savepoints and preserves the original exception if cleanup also fails.
Transactions cover one connection; they do not make mail, HTTP, filesystem writes or
different databases atomic.

See [modules and migrations](modules-and-migrations.md) and [admin installation](admin.md).

See the [22-command individual walkthrough](generator-walkthrough.md),
[template/frontend guide](templates-and-frontends.md), [complete installed demo](demo.md)
and [upgrade guide](upgrade.md).
