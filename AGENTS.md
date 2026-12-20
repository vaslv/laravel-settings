# Laravel Settings

Laravel package `vaslv/laravel-settings` for storing typed settings in the database with
caching, published on Packagist.

## Stack (check `composer.json` / `composer.lock`, do not guess)

- PHP `^8.2` (container default 8.4; CI matrix 8.2 and 8.3)
- `illuminate/*` `^12.0|^13.0` (Laravel 13 requires PHP 8.3+)
- PostgreSQL: CI service and local stack `postgres:19-alpine`; other tests use SQLite

## Commands

PHP and Composer run only inside the `php` container, never on the host.

- Start the stack: `make up` (`PHP_VERSION=8.2 make up` for another PHP)
- Install dependencies: `make install`; lowest allowed ones: `make lowest`
- Tests, PostgreSQL included: `make test`
- Single test: `docker compose exec -T php vendor/bin/phpunit --filter=<Test>`
- Fix code style: `make lint`; static analysis: `make analyse`
- Gate before a commit or tag (validate, audit, Pint, PHPStan, all tests): `make check`

`composer.lock` is not committed; it only pins the local toolchain.

## Releases

- Main branch: `main`
- Tags are SemVer without a `v` prefix (`1.2.0`), annotated, message `Release <tag>`.
- Derive the number from what changed for consumers since the last tag: anything that
  stops working for a consumer is major, new public API (README, "Public API surface")
  is minor, everything else (fixes, docs, tooling) is patch.
- Before a tag, rename `## [Unreleased]` in `CHANGELOG.md` to the version in the last
  commit, and wait for a green CI run including `--prefer-lowest`.
- Tag from the host: `vendor/bin/release --bump=<level> --yes --no-push`, then
  `git push --atomic origin main <tag>`. One-time per clone:
  `git config release.tagMessage 'Release {tag}'`.
- After pushing the tag, create its GitHub Release (`gh release create <tag>
  --verify-tag`); releases are immutable, which the Plumb score requires.

## Domain

- Migrations are loaded from `database/migrations` unless the application has published
  any of them; a new migration must therefore be safe to run on every installation.
- On PostgreSQL the timestamps are `timestamptz`: `Setting` writes them with an offset
  and reads them back in `app.timezone`.

## Exceptions

| Rule | Exception | Reason | Decided |
|---|---|---|---|
| — | none recorded | — | — |
