# LupaWay

A collaborative map for motorhome, camper and van travelers in **southern Chile**, where there is no public map of places to sleep, empty grey/black water, fill up on fresh water or find other services.

People create a listing for a place (location, services, photos). A moderator reviews it, and once approved it appears on the public map. LupaWay is a directory, not a marketplace: it does not take bookings or intermediate payments.

## Stack

- Laravel 13 (PHP 8.5)
- PostgreSQL 17 + PostGIS 3.5 for spatial queries
- Pest for tests
- Docker through Laravel Sail

## Getting started

Requires Docker (OrbStack or Docker Desktop), PHP and Composer.

```bash
composer install
cp .env.example .env
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan db:seed
```

The app runs at http://localhost.

`db:seed` loads the catalog of services (water, electricity...). It is safe to run again on every deploy, and it never creates user accounts: in production the container runs it on every start, right after the migrations. To create an admin, run `./vendor/bin/sail artisan lupaway:create-admin`.

## Always run commands through Sail

The database host in `.env` is `pgsql`, a name that only exists **inside Docker**. Commands run directly on your machine cannot reach it and fail with `could not translate host name "pgsql"`. Prefix them with `./vendor/bin/sail`:

| Do not run | Run instead |
|---|---|
| `php artisan serve` | open http://localhost (already served by Sail) |
| `php artisan migrate` | `./vendor/bin/sail artisan migrate` |
| `./vendor/bin/pest` | `./vendor/bin/sail test` |

Composer and npm are the exception: they do not need the database, so they can run on your machine.

## Running the tests

```bash
./vendor/bin/sail test
```

Tests run against a separate `testing` PostgreSQL database, so your development data is never touched. SQLite is not an option: the tests need PostGIS.

## How we work

- **TDD, in small steps.** Write a failing test, make it pass with the least code, then refactor.
- **Phases.** Each phase has an agreed list of behaviors before any code is written.
- **Atomic commits.** One logical change per commit, with a message that says why.
- **Dates are stored in UTC** and converted to Chile's time only when displayed.

## Roadmap (MVP)

| Phase | Result |
|---|---|
| 0 | Foundations: Laravel, PostGIS, Pest, CI |
| 1 | Accounts and roles |
| 2 | Place model and "places near this point" queries |
| 3 | Create a listing (pending review) |
| 4 | Photos |
| 5 | Moderation panel |
| 6 | Public map and shareable listing pages |

## Security

See [SECURITY.md](SECURITY.md) to report a vulnerability. CI runs the tests and audits PHP and JavaScript dependencies on every change.
