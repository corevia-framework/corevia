# A complete local Inventory demo

The acceptance command below builds a real application using only first-party generators
and existing Corevia services. It installs from isolated Composer and Git archives with
network access disabled, then executes authenticated CRUD over HTTP.

~~~sh
python tests/v402/composer-demo.py
~~~

Run from a development checkout with intended release files staged, PHP with PDO SQLite,
Composer and Python installed. The script changes only a new private directory under
storage/composer-project-<random>/. It leaves the installed composer-project/ application
for inspection and prints its exact path. It never publishes a package or sends mail.
The generated administrator password is random and is kept only in the ignored private
storage/demo-admin-private.json inside that application. Open it locally; do not commit
it, paste it into chat or expose storage/ through the document root.

From that installed application directory:

~~~sh
php corevia doctor
php corevia route:list --module=Inventory
php corevia test:app
php corevia serve
~~~

Read the local credentials file and sign in at http://127.0.0.1:8081/admin/login.
Then open /inventory/products to manage the remaining Welcome product. The API is
/api/inventory/products. After inspecting the local example, rotate or discard its
account before any deployment. Stop the development server with Ctrl+C.

## What the example creates

- app/Inventory/InventoryModule.php and module.json: explicit module registration.
- app/Inventory/Models/Product.php: declared writable name, price and active fields.
- app/Inventory/Controllers/ProductController.php: functional prepared-PDO resource.
- Requests/StoreProductRequest.php, Policies/ProductPolicy.php and Resources/ProductResource.php.
- Factories/ProductFactory.php, Seeders/ProductSeeder.php and Tests/ProductTest.php.
- app/Inventory/database/migrations/<ordered-id>_create_inventory_products_table.json.
- resources/views/modules/inventory/products/{index,create,edit,show}.php and layouts/Dashboard.php.
- app/Admin/{AdminModule.php,module.json,Controllers/AdminController.php,Models/AdminData.php}.
- App-owned admin views/assets/routes plus its private installation receipt and metadata/auth databases.

## Repeat manually in a fresh application

~~~sh
php corevia make:crud Product --module=Inventory --web --api --fields="name:string:unique,price:decimal(10,2),active:boolean"
php corevia migrate --module=Inventory
php corevia admin:install
php corevia test:app
php corevia serve
~~~

The interactive admin command asks for account details and hides password entry. In
non-interactive environments use --credentials-stdin or the documented private secret
file option; never put a password in a command argument. Review [admin/security](admin.md).
No additional route wiring or account creation command is needed.

## Measured run

The local run on 28 November 2026 reached its first authenticated POST 201 in **141.711
seconds**, including both archive builds, Composer create-project and installation
validation, generation, migrations, administrator setup, generated tests, HTTP startup
and login. Five application CLI checks followed the installation harness. Generation
was 0.169 s, the resource migration 0.495 s, admin installation 10.077 s and generated
tests 0.120 s on that run. Concurrent compatibility tests were running on the same PC.
This excludes human typing and public network downloads and is not a setup-time SLA.

The executed HTTP sequence was: unauthenticated list 403; login page 200; login 200
(after redirect); authenticated create 201; read 200; update 200; HTML list 200;
delete 204; missing record 404; create a persistent example 201; logout 200;
subsequent list 403. No credentials are included in the recorded request evidence.
