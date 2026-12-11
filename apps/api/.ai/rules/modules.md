# Modules

This application is a modular monolith. The design is in `docs/marketplace-research/10-technical-architecture.md` §5 and the tables in `11-database-design.md`. The module list, each module's allowed dependencies and its tables are in `config/modules.php`. `tests/Architecture/ModuleBoundariesTest.php` fails the build when a rule below is broken.

## Layout of a module

```
app/Modules/Listings/
  ListingsServiceProvider.php   extends App\Shared\Modules\ModuleServiceProvider; registered automatically
  Contracts/                    PUBLIC: interfaces, readonly DTOs and enums other modules may use
  Events/                       PUBLIC: domain events (ListingApproved, ...)
  Actions/                      one class per use case; implements a contract when other modules need it
  Models/                       Eloquent models for this module's own tables only
  Http/                         controllers, form requests, API resources; routes in routes/api.php (served under /api/v1)
  Listeners/  Jobs/  Policies/
  Database/Migrations/  Database/Factories/  Database/Seeders/
  lang/                         translations (en, si, ta), namespace = module name in lower case
```

Tests go in `tests/Feature/<Module>/` and `tests/Unit/<Module>/`, not inside the module folder, so `php artisan make:test` and Pest work unchanged.

## Rules

1. **A module may reference another module only if `config/modules.php` lists it in `depends_on`, and only through its `Contracts\` or `Events\` namespace.** Never import another module's models, actions or HTTP classes, and never query another module's tables.
2. Refer to another module's records by id. For example, a listing stores `user_id`, but there is no Eloquent relation to Identity's `User`. Fetch what you need through that module's contract.
3. Downstream modules react to upstream ones by listening to their events. Upstream modules never call downstream ones: Listings does not call Notifications; Notifications listens to `Listings\Events`.
4. **Each table has one owning module** (`tables` in `config/modules.php`). Only that module's migrations create or alter it. Tables outside the modules are listed in `config/shared.php`.
5. `app/Shared` (the shared kernel: audit, i18n, money, base classes) depends on no module. It may define an interface that a module implements and binds (`Messaging\Notifier` by Notifications), so that upstream modules can use a downstream capability without a dependency edge.
6. Nothing depends on `BackOffice`.
7. Adding a dependency edge or a module is an architecture change. Update `config/modules.php`, say why in a comment, and keep the graph acyclic. The test checks this.
8. Every PHP file starts with `declare(strict_types=1);`. Pint enforces it.

## Reference data

The catalogue (categories, fields, options, units, safety notices) and the places are first loaded from the repository's `data/` packs with `php artisan catalogue:import`:
- The import is idempotent, and a row that leaves the seed is retired, not deleted.
- `CatalogueSeeder` runs it and `DatabaseSeeder` calls it.
- Tests get the real catalogue from it, seeded once per run (`tests/TestCase.php`).

Two sources, one at a time:
- **Before staff edit anything** (development, tests, a fresh database): change the data in `data/<pack>/src`, rebuild the pack, and re-import.
- **Once staff have edited the catalogue in the back office** (K-1-19, K-1-20): the database is the source of truth. `catalogue:import` refuses to run, because it would overwrite their edits; `--force` exists only to start again from `data/`.

Ad field values are checked in one place: `Catalogue\Contracts\AttributeRules`.
- `check()` validates and normalises an ad's values for a category and ad type.
- `filters()` reads a results page's filters.
- `form()` / `formOf()` give the form definition.
Listings, Search and the back office use it. Never re-implement a field rule elsewhere, in PHP or TypeScript; the website asks `POST /api/v1/categories/{slug}/form/check`.

Never edit the tables by hand: use the pack, or the back office (which validates, audits and clears the cache through `Catalogue\Contracts\{PlaceEditor,CategoryEditor,AttributeEditor}`).

## Checks

```bash
composer check          # pint --test, phpstan (level 6), all tests
composer arch           # architecture tests only
```

Production runs MySQL 8.4; tests run on SQLite by default. Before changing migrations or JSON columns, also run the suite on MySQL:

```bash
docker run -d --name marketeka-mysql -e MYSQL_ROOT_PASSWORD=local -e MYSQL_DATABASE=marketeka_test -p 127.0.0.1:13306:3306 mysql:8.4
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=13306 DB_DATABASE=marketeka_test DB_USERNAME=root DB_PASSWORD=local vendor/bin/pest
```

On Windows, port 3307 is often reserved by Hyper-V; 13306 works.
