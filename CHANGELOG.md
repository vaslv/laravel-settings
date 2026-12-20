# Changelog

All notable changes to this project are documented in this file. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Releases before 1.3.1 are described in the
[GitHub releases and tags](https://github.com/vaslv/laravel-settings/tags).

## [2.0.0] - 2026-12-20

### Changed

- **Breaking:** writes a type cannot represent throw `InvalidArgumentException`
  instead of being coerced: `integer` rejects `"abc"`, `""`, `1.5` and booleans;
  `float` rejects non-numeric values; `boolean` rejects anything outside its true and
  false spellings; `string`, `html` and `markdown` reject booleans, arrays and
  objects without `__toString`.
- **Breaking:** a stored `integer`, `float` or `boolean` value that does not parse
  throws `UnexpectedValueException` naming the setting instead of reading as `0`,
  `0.0` or `false`.
- **Breaking:** `Setting::toArray()` and `toJson()` leave out `value` on encrypted
  rows.
- **Breaking:** `SettingCast::get()` takes `string` instead of `mixed`.
- `AbstractCast::normalizeNull()` now rejects booleans, arrays and objects without
  `__toString`, like the built-in string casts; `stringOrNull()`, `invalidWrite()` and
  `invalidRead()` are new helpers for custom casts.

## [1.4.0] - 2026-12-20

### Added

- `settings.types` config key for custom setting types; a class that does not
  implement `SettingCast` fails at boot instead of on first use.
- `Settings::set()` and `setting()` accept a `SettingType` case as the type.
- `@method` annotations on the `Settings` facade.

### Changed

- `SettingsManager` is no longer `final`, so `Settings::shouldReceive()` and
  `Settings::spy()` work.
- The cache key hashes the database together with its host and port instead of using
  the database file name, so SQLite tenants in sibling directories and tenants on
  different servers no longer share an entry. The first read after upgrading
  repopulates the cache.
- An unreadable row (bad ciphertext or malformed JSON) still throws
  `DecryptException` or `JsonException`, now with the setting key in the message.

### Fixed

- Publishing any migration no longer stops the other bundled migrations from loading:
  each bundled file is skipped only when the application has its own copy, and
  `vendor:publish --tag=settings-migrations` copies only the missing ones.
- A worker that started before `add_encrypted_to_settings_table` ran no longer keeps
  writing ciphertext without the `encrypted` marker: a missing column is not memoised.
- `add_encrypted_to_settings_table` marks rows by whether they decrypt with the
  application key, not by the encryption flag of the process running `migrate`, and
  does nothing when the column already exists or the table does not exist yet.

### Development

- PHPStan runs at level `max`, Pint uses the strict config, an `.editorconfig` is
  added, and the PostgreSQL tests fail instead of being skipped without a database.

## [1.3.3] - 2026-12-20

### Added

- `LICENSE` file (MIT, as declared in `composer.json`) and a Russian README.

### Changed

- The Composer archive no longer ships tests, CI, Docker and tool configs.
- `JsonCast::set()` declares `string` instead of `?string`; it never returned null.
- Development: PHPStan (level 8), `composer check` and the other standard scripts, a
  Docker stack with PostgreSQL behind `make`, and a CI analyse job.

## [1.3.2] - 2026-12-20

### Changed

- PostgreSQL: `created_at` and `updated_at` are stored as `timestamptz`. New
  installations create them with `timestampsTz()`; the new migration
  `convert_settings_timestamps_to_timestamptz` converts existing
  `timestamp without time zone` columns, reading the stored values in
  `config('app.timezone')`. It is idempotent and does nothing on other drivers.
  Run `php artisan migrate`; if you published the package migrations, copy the new
  file instead of publishing again (see README, "Timestamps on PostgreSQL").
- PostgreSQL: the `Setting` model writes timestamps with their UTC offset, so the
  session time zone no longer affects the stored moment, and reads them back in
  `app.timezone`.
- Development: GitHub Actions are pinned to commit SHAs, CI runs the tests on
  PostgreSQL and with `--prefer-lowest`, Dependabot and a security policy are added.

## [1.3.1] - 2026-12-14

### Changed

- Development: Pint is raised to `^1.32.2` (earlier versions are affected by
  GHSA-x3fj-vxgr-g763); the CI test matrix installs without Pint, and the
  deprecated `cacheResult` option is dropped from `phpunit.xml.dist`.
  Nothing changes for consumers.

[1.3.3]: https://github.com/vaslv/laravel-settings/compare/1.3.2...1.3.3
[1.3.2]: https://github.com/vaslv/laravel-settings/compare/1.3.1...1.3.2
[1.3.1]: https://github.com/vaslv/laravel-settings/compare/1.3.0...1.3.1
