# Laravel API Template

Starter for new API projects on the shared MySQL/MariaDB server. Laravel 10, PHP 8.2+, token auth issued by the central login service. The domain code of the previous project is gone; the framework layer and a small working sample are kept.

## What is included

| Area | Where | Notes |
|---|---|---|
| Response helpers | `app/Http/Controllers/BaseController.php` | `jsonTrue()` / `jsonFalse()` / `exit()`, optional payload encryption (`uencode` / `udecode`), file, token and ID helpers |
| Models | `app/Models/ParentModel.php`, `BaseModel.php` | `ParentModel` resolves fully-qualified table names for every database (see below) |
| Middleware | `app/Http/Middleware` | `corsAuth`, `captureUA`, `validateBearerToken`, `decrypt`, `authFile`, `permissions` |
| Error handling | `app/Exceptions/Handler.php` | Every error becomes `{"success":false,"message":...,"code":...}` |
| Sample feature | `ExampleController`, `ExampleModel`, `examples` migration, `/api/example` routes, `ExampleApiTest` | Delete when you start real work (see "Remove the sample") |
| Guards | `AppServiceProvider` | Blocks `db:wipe`, `migrate:fresh`, `migrate:refresh`, `migrate:reset` on anything but SQLite |

## Start a new project

1. Copy this folder, remove the old `.git`, then `git init`.
2. `composer install`
3. `cp .env.example .env` and fill it in (see "Environment").
4. `php artisan key:generate`, and put a new random string in `APP_SALT`. Do not reuse another project's key or salt.
5. Create your project's database on the server (default name `talent_recruitment`, rename as needed, see "Databases").
6. `php artisan migrate`
7. Try the sample: `php artisan serve`, then call `GET /api/example` with a Bearer token (see "Authentication").
8. Rename the project: `APP_NAME`, `composer.json` `name`, this README.
9. Remove the sample and start building.

## Environment

`.env.example` lists every key. The ones that matter most:

```
DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD
DB_PREFIX                        shared prefix of every database name, e.g. u1043214_
DB_CONNECTION                    name of the DEFAULT connection in config/database.php (talent_recruitment)
DB_TALENT_RECRUITMENT_DATABASE   this project's own database (without the prefix)
DB_HR_MASTER_DATABASE            shared HR master database (without the prefix), e.g. hr_master_2026
VALIDATE_TOKEN_URL               login service
APP_KEY, APP_SALT                generate new for each project
```

## Databases

The app works with several databases on one server, and every table name is fully qualified (`<prefix><database>.<table>`), so queries can join across them.

- `config/database.php` has one connection per database. The **default** connection, set by `DB_CONNECTION`, is this project's own database. Migrations run against it.
- `ParentModel` exposes the qualified prefix of each database as a property. A model picks its table like this:

```php
class ExampleModel extends ParentModel
{
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = $this->talent_recruitment . 'examples';   // this project's own table
        // $this->hr_mst . 'mst_biodata'                          // a shared HR table
    }
}
```

- Joining a shared table works as long as the names are qualified and the MySQL user can `SELECT` from both databases:
  `DB::table($hr_mst.'mst_biodata')->join(...)`, or an Eloquent `belongsTo(BiodataModel::class, 'nik', 'nik')`.
- **Engine, charset, collation:** the project connection is `InnoDB`, `utf8mb4`, `utf8mb4_general_ci`, the same as `hr_master_2026`. A test (`DatabaseConfigTest`) fails if someone changes it. Columns such as `nik` therefore join and reference `mst_biodata.nik` without conversion. `mst_biodata.nik` is `varchar(10)`:

```php
$table->string('nik', 10)->index();
```

- The schema default on the server is `latin1`. Tables created by hand in SQL must say it explicitly:
  `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci`.
- Adding another database: add a connection in `config/database.php`, an `.env` key, an `app()->instance('db_xxx', ...)` line in `AppServiceProvider`, and a property in `ParentModel`.

## Migrations: what goes where

| Kind of table | How to create it |
|---|---|
| Tables owned by this project (in the project database) | A migration in `database/migrations` |
| Shared tables owned by other systems (`hr_master_*`, `users`, `personal_access_token`, `mst_biodata`, ...) | Not in this project. They are managed on the server by hand or by their own service |

- `php artisan migrate` only touches the default connection, so shared databases are never altered.
- Do not add a foreign key to a shared HR table. It ties the migration to that database existing, needs the `REFERENCES` privilege, and breaks the SQLite tests. Index the column and validate it in the controller (for example `Rule::exists`).
- `php artisan migrate` also creates Sanctum's own `personal_access_tokens` (plural). It is not used by the token check, but `BaseModel` uses the `sanctum` guard, so leave it.
- Run on the server with `php artisan migrate --force`.
- **Disabled commands:** `db:wipe`, `migrate:fresh`, `migrate:refresh`, `migrate:reset` refuse to run on MySQL (`--force` does not help). This is a Laravel-side guard only. Raw SQL (`DROP DATABASE`) in a MySQL client or in tinker is not caught. Give the application's MySQL user only the rights it needs and no `DROP` on shared databases.
- `migrate:rollback` is allowed. It runs each migration's `down()`, so check what is in the last batch first.

## Authentication

Every route inside the `validateBearerToken` group in `routes/api.php` needs `Authorization: Bearer <id>|<encrypted token>`:

1. The login service writes a row to `hr_master_*.personal_access_token` (`name = ess_mobile`, `token`, `nik`, `expires_at`).
2. The client sends `<row id>|<Crypt::encryptString(token)>`.
3. The middleware decrypts it, finds the row, and checks that the token matches, has not expired and that the name is `ess_mobile`. Otherwise it returns 401.
4. In a controller, `$this->getNik($request->bearerToken())` returns the user's `nik` (use it for `created_by`).

**Response encryption:** `jsonTrue()` encrypts the body (AES-256-CBC with `APP_SALT`) unless the `User-Agent` contains "postman". Use `PostmanRuntime` as the user agent when testing by hand. `udecode()` reverses it.

## Conventions

- Controllers extend `BaseController`. Methods are `snake_case`, return `$this->jsonTrue([...])` or `$this->jsonFalse('message', 404)`, and validate with `Validator::make` (a failed validation returns 400 with the messages).
- Models extend `ParentModel` and set `$table` in the constructor, as above.
- Routes go in `routes/api.php`, inside the `corsAuth` + `captureUA` group, and inside `validateBearerToken` unless public.

## Testing

```
php vendor/phpunit/phpunit/phpunit
```

- Tests run on **in-memory SQLite**, never on the server in `.env`. `tests/CreatesApplication.php` forces this and refuses to continue otherwise; `phpunit.xml` also points the DB host at `127.0.0.1` and maps every database to SQLite's own `main` schema.
- Tables that belong to shared databases do not exist in SQLite. A test creates a stub in `setUp()` (see `ExampleApiTest`, which stubs `personal_access_token` with the real columns). Do the same for `mst_biodata` when testing a join.
- `BaseController::exit()` and the exception handler end the script with `exit()` in production. Under PHPUnit only, they return a normal response so tests can assert on it.
- To run the same tests against MySQL, use an empty throwaway database and point `DB_*` at it. Never run them against a shared database.

## Remove the sample

Delete `ExampleModel`, `ExampleController`, `database/migrations/*_create_examples_table.php`, `tests/Feature/ExampleApiTest.php`, the `/example` block in `routes/api.php`, then `php artisan route:clear`. Keep `DatabaseConfigTest`.

## Things to review for each project

- **Database list.** `AppServiceProvider`, `ParentModel`, `config/database.php` and `.env.example` still define the whole HR/ESS set (`psikotes`, `informance`, `ess_*`, `talent_development`, `bsc`, ...). Remove the ones the new project never uses.
- **Roles and permissions.** `HasRoles` and the `permissions` middleware expect `Role` and `Permission` models and tables that are not included. Add them or delete both.
- **Push notifications.** `kreait/laravel-firebase` and `laravel-notification-channels/fcm` stay in `composer.json`, with `PUSH_*` and `FIREBASE_CREDENTIALS` in `.env.example`. Remove them if unused.
- **Secrets.** `.env` and `storage/app/firebase-auth.json` are project-specific. Never copy them to a new project or commit them.
- **`.gitignore`.** The `/vendor/` line is commented out, so `vendor/` would be committed. Enable it unless you deploy without Composer.
- **`APP_URL`.** Keep it free of a path (`http://localhost`) for local use. A path such as `/public/api` makes Laravel's own test requests miss the routes (`phpunit.xml` overrides it for tests).
