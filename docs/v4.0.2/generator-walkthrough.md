# Reproducible individual-generator walkthrough

Run this in a fresh development application with PDO SQLite. Every command is native
Corevia functionality. Run php corevia help COMMAND to see all flags before adapting it.
The isolated automated equivalent is python tests/v402/mvc.py.

~~~sh
php corevia make:controller HealthController
php corevia make:model Article --fields="name:string" --migration
php corevia make:request StoreArticleRequest
php corevia make:middleware CheckPermission
php corevia make:layout SiteLayout --stack=bootstrap --preset=topnav
php corevia make:view articles/index --layout=SiteLayout
php corevia make:route probe --controller=HealthController --method=GET
php corevia make:service ArticleService --model=Article
php corevia make:job SyncArticles
php corevia make:command ImportArticles
php corevia make:test ArticleTest --model=Article
php corevia make:seeder ArticleSeeder --model=Article
php corevia make:factory ArticleFactory --model=Article
php corevia make:policy ArticlePolicy
php corevia make:resource ArticleResource --model=Article
php corevia make:component card
php corevia make:migration CreateNotesTable --create=notes --fields="message:string"
php corevia migrate
php corevia seed:run article_seeder
php corevia test:app
php corevia import:articles example --limit=3
php corevia route:list
~~~

Models go in app/Models; controllers in app/Controllers; requests in app/Requests;
middleware in app/Middleware; services in app/Services; jobs in app/Jobs; commands
in app/Commands; tests in app/Tests; seeders/factories/policies/resources in their
corresponding capitalized app directories. Views and layouts go under resources/views,
and the card partial is resources/views/components/card.php. Migrations are ordered
JSON declarations under database/migrations. The explicit private-free application
manifest records registrations; normal commands do not scan arbitrary PHP directories.
The invokable HealthController is reachable at /probe. The standalone Article model
has no automatic route; generate a resource controller and route deliberately.

For a separate module-scoped example, run the manual MVC sequence in
[application development](application-development.md). Add --module=Inventory to
supported commands: classes then live in app/Inventory/<kind>/ and views under
resources/views/modules/inventory/. Unknown modules are explicitly created/registered
by the generator; disabled modules remain disabled and are not silently enabled.
Use --dry-run first. Reusing a generated name refuses overwrite.

The service uses the same declared model/data connection as generated CRUD, so its
operations participate in explicit application SQL transactions. The middleware and
policy enforce resource permissions; they are not empty pass-through classes. The
resource serializer allowlists output. The job is a deterministic handler, and the
command is a functioning argument parser example; neither invents application-specific
business processing. Customize them for your domain. Generated seeders are development
operations, not automatic production seeds. Tests use isolated SQLite and execute real
create/read/update/delete and mass-assignment checks.

A view template is a usable escaped content template, not a full resource by itself.
Choose make:crud when you want all resource templates, forms, validators, serialization,
policy, routes and persistence generated together. See the [complete demo](demo.md).
