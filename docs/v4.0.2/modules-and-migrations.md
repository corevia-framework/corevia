# Explicit generated modules and application migrations

New modules use the existing App namespace and app/Name layout. The opt-in config/scaffolds.json catalog lists exact module classes and module.json files. It does not scan directories or execute unrelated PHP. Existing explicit registration and disable rules win. Generated priorities are ordered numerically, then by stable ID; dependency order always takes precedence.

## Working module workflow

    php corevia make:module Inventory
    php corevia make:action ProcessProduct --module=Inventory
    php corevia make:flow ProductPipeline --module=Inventory
    php corevia modules
    php corevia flow:list
    php corevia flow:run inventory.product_pipeline --input=private-input.json --key=operation-1

The action lives at app/Inventory/Actions/ProcessProduct.php, the flow at app/Inventory/Flows/ProductPipeline.php. The flow uses the most recently registered owning action unless --action=inventory.process_product explicitly selects one. Generation never edits a user PHP module or silently overwrites a file. Unqualified legacy action/flow/event generation retains app/Generated locations and manual registration.

Use --dry-run to preview without writing. Repeated generation refuses collisions; repeated application bootstrap does not register twice. make:module accepts --disabled, --depends=module_id, --profiles=web,api,full and --priority=-10. Current explicit modules and generated module health appear together in modules output.

## Ordered SQL migration workflow

    php corevia make:migration CreateProductsTable --module=Inventory --create=products --fields="name:string,price:decimal(10,2),active:boolean"
    php corevia migrate --module=Inventory
    php corevia migrate:status --module=Inventory
    php corevia migrate:rollback --module=Inventory

Migrations are JSON declarations with explicit up/down driver SQL, reusing MigrationRunner. Module files live at app/Inventory/database/migrations; app migrations live at database/migrations. Scope-specific history tables prevent one module's status/rollback from interpreting another's files. Default migrate includes enabled module directories; --module explicitly selects one.

The existing migration:up/status/down commands remain canonical aliases. --connection selects configured SQL. With the database-free JSON default, application migrations select the existing SQLite connection. No database configuration is overwritten and no schema change runs during Composer install or ordinary HTTP boot.

--table=products --add --fields=note:string? creates an add-column migration. Nullable/unique modifiers and decimal precision are validated; commas inside decimal parentheses are not split. SQLite decimals use text to preserve exact values, MySQL/PostgreSQL use native decimal. SQLite DROP COLUMN requires SQLite 3.35+.

SQLite/PostgreSQL migrations own transactions; MySQL DDL is explicitly nontransactional and retains repair state on failure. Back up real databases before schema/data migrations. Rollback can remove tables/data; matching external backups and stopping writers remain operator responsibilities.

## CLI and safe extensions

    php corevia list
    php corevia help make:migration
    php corevia make:module Inventory --help

Both --key=value and --key value work. Quote the whole fields argument. Unknown flags, invalid names, missing arguments and collisions return nonzero without expected-error stack traces.

Application commands are explicitly listed under commands in config/scaffolds.json. Each has a matching App class implementing ApplicationCommand, a bounded description, a flag/value option map and min/max positional bounds. Listing/help validates paths and JSON metadata without autoloading the command. Invocation loads only the declared class, uses the existing container and CLI scope, and cleans up the runtime.
