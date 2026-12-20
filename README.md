# Laravel Settings

**English** | [Русский](README.ru.md)

[![Packagist Version](https://img.shields.io/packagist/v/vaslv/laravel-settings)](https://packagist.org/packages/vaslv/laravel-settings)
[![CI](https://github.com/vaslv/laravel-settings/actions/workflows/compatibility.yml/badge.svg)](https://github.com/vaslv/laravel-settings/actions/workflows/compatibility.yml)
[![Plumb score](https://plumbphp.dev/badges/vaslv/laravel-settings/composite.svg)](https://plumbphp.dev/vaslv/laravel-settings)
![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4)

Reusable Laravel package for storing typed settings in the database with caching and a clean API.

## Requirements

- PHP 8.2+
- Laravel 12-13

Laravel 13 requires PHP 8.3+ because the underlying `illuminate/*` 13.x components require it.

## Installation

```bash
composer require vaslv/laravel-settings
```

Run migrations:

```bash
php artisan migrate
```

The package migrations are loaded automatically, so this is all you need. Publishing
is optional:

```bash
php artisan vendor:publish --tag=settings-config
php artisan vendor:publish --tag=settings-migrations
```

A published migration replaces its bundled copy; the bundled migrations you have not
published keep loading, including ones added by later releases. Running
`vendor:publish --tag=settings-migrations` again copies only the migrations you do not
have yet.

## Timestamps on PostgreSQL

On PostgreSQL `created_at` and `updated_at` are `timestamptz`: a moment with its zone,
so the values do not depend on the server or session time zone. New installations
create them that way. Installations created earlier hold `timestamp without time
zone`; the migration `convert_settings_timestamps_to_timestamptz` converts them.

- It is loaded automatically like the other migrations, so upgrading the package and
  running `php artisan migrate` is all you need.
- It also loads when you published earlier migrations: from 1.4.0 only the published
  files replace their bundled copies. Before 1.4.0 publishing any migration stopped all
  bundled ones from loading, so an installation upgraded from such a release runs the
  ones it missed on the next `migrate`.
- The stored values are read as wall clock time in `config('app.timezone')`, because
  that is the zone Eloquent wrote them in. If something else wrote these columns in a
  different zone, publish and adjust the migration before running it.
- It only acts on columns that are still `timestamp without time zone`, so running it
  again or on an already converted table changes nothing. On other drivers it does
  nothing: MySQL already uses `TIMESTAMP` and SQLite has no zone types.
- Unless `app.timezone` is `UTC`, the `ALTER TABLE` rewrites the table; either way it
  holds an exclusive lock while it runs. The lock wait and the statement are limited
  to 5 seconds, so on a busy table the migration fails instead of blocking readers;
  run it again later.
- Rolling back this migration does not convert the columns back.

The `Setting` model sends timestamps with their UTC offset on PostgreSQL, so a session
zone that differs from `app.timezone` no longer shifts them, and reads them back in
`app.timezone` as before. An earlier release running against converted columns writes
without an offset, which PostgreSQL reads in the session zone: correct when the
connection's `timezone` matches `app.timezone`.

## Upgrading to 2.0

2.0 changes only behaviour on invalid input; the schema and stored data are unchanged,
so no migration is needed.

- Writes that a type cannot represent throw `InvalidArgumentException` (see
  [Supported Types](#supported-types)). Before, `integer` stored `"abc"` and `""` as
  `0`, `boolean` stored `"maybe"` as false, and `string` stored `true` as `"1"`. Check
  writes that come straight from form input: an empty field is `""`, which `integer`
  and `float` now reject, so convert it to `null` first.
- Corrupt stored values throw `UnexpectedValueException` on read instead of reading as
  `0`, `0.0` or `false`. Values written by any 1.x release read as before, except
  `INF` and `NAN` stored as `float` by 1.0 and 1.1, which used to read as `0.0`.
- `Setting::toArray()` and `toJson()` no longer include `value` for encrypted rows.
- `SettingCast::get()` takes `string` instead of `mixed`. Custom casts that declare
  `mixed` keep working; code that calls a cast's `get()` directly must pass a string.

## Upgrading to 1.4

Nothing is required. Two things happen on their own:

- If you published some of the migrations, the bundled ones you did not publish now
  load, so the next `php artisan migrate` runs the ones skipped so far (for example
  `add_encrypted_to_settings_table` and the PostgreSQL `timestamptz` conversion).
- The cache key changes, so the first read after upgrading repopulates the cache. The
  old entry expires with its TTL.

## Upgrading to 1.2

Run `php artisan migrate`. It adds an `encrypted` column that records, per row,
whether that value is encrypted, which is what makes the encryption setting safe to
toggle. The migration marks every existing row whose value decrypts with the
application key, so those rows keep reading correctly whatever the encryption flag of
the process running `migrate`.

Forgetting the migration is not fatal. Without the column the package falls back to
the pre-1.2 behaviour, where encryption is decided globally by the config flag.

Three things change for new writes only. Values already in the database read exactly as
before.

- `boolean` writes now use the same rules as reads, so `"false"`, `"off"` and `"no"`
  store as false instead of true.
- `null` writes store a SQL `NULL` and read back as null instead of `''`, `false` or `0`.
- Writing a type that has no registered cast throws instead of storing the value as a
  string.

`cache.key` became a prefix rather than the whole key, so the first read after
upgrading repopulates the cache. If you evict the key by hand, use
`Settings::cacheKey()`.

## Configuration

`config/settings.php`

```php
return [
    'table' => 'settings',
    'encryption' => [
        'enabled' => false,
    ],
    'cache' => [
        'enabled' => true,
        'ttl' => 3600,
        'key' => 'settings',
    ],
];
```

If you change `table`, the published migration will use the configured name.

## Usage

### Facade

```php
use Settings;

Settings::get('site.legal_text');
Settings::set('site.enabled', true);
Settings::set('site.legal_text', '# Legal', 'markdown');
Settings::set('legal_text', '# Legal'); // group = null
Settings::set('site.max_attempts', '5', SettingType::INTEGER);
```

The type is a `SettingType` case or its string value; custom types are strings.

In tests, mock the facade as usual: `Settings::shouldReceive('get')->andReturn(...)`.

### Helper

```php
setting('site.legal_text');
setting('site.enabled', false);
setting('site.legal_text', '# Legal', 'markdown');
setting()->groups();
```

## Supported Types

- string
- boolean
- integer
- float
- html
- json
- markdown

Types are stored explicitly in the DB and cast on read.

`html` and `markdown` are raw string passthrough. They do not escape, sanitize, or
render anything; the type is a label telling your application how to treat the value.
Escaping stored HTML remains the caller's job at render time.

Writing an unregistered type throws `InvalidArgumentException`, so a typo fails where
you made it. Reading stays permissive: a row whose type is not registered comes back
as the stored string, which keeps existing data readable.

`null` round-trips for every type. Writing null stores a SQL `NULL` and reading it
returns null rather than `''`, `false`, or `0`. The one exception is `json`, where null
is a value in its own right and is stored as the string `null`.

Writes that the type cannot represent throw `InvalidArgumentException` instead of being
coerced:

| Type | Accepted | Rejected, for example |
|---|---|---|
| `integer` | int; whole-number float; integer string (`" 42 "`) | `"abc"`, `""`, `1.5`, `"1.5"`, `true` |
| `float` | int, float, numeric string | `"abc"`, `""`, `true` |
| `boolean` | see below | `"maybe"`, `2`, `1.0`, arrays |
| `string`, `html`, `markdown` | string, int, float, `Stringable` | `true`, `false`, arrays, other objects |

A stored value the type cannot read (edited by hand, or written under another type)
throws `UnexpectedValueException` naming the setting, instead of reading as `0` or
`false`.

`boolean` reads and writes agree on what counts as true: `true`, `1`, `"1"`, `"true"`,
`"on"`, `"yes"`. False is `false`, `0`, `"0"`, `"false"`, `"off"`, `"no"` and `""`.
Anything else is rejected. Register a custom cast if you need different rules.

`float` keeps full precision. Values are stored in the shortest form that casts back to
the identical float, so nothing is truncated to 14 significant digits. `NAN` and `INF`
are rejected, since neither has a string form that survives the round trip.

### Custom types

List them under `types` in `config/settings.php`. Entries override the built-ins on
collision, and anything you do not list stays available. A class that does not
implement `SettingCast` fails at boot.

```php
'types' => [
    'duration' => DurationCast::class,
],
```

A cast implements `get(string $value): mixed` and `set(mixed $value): ?string`. `get`
receives the stored string, already decrypted, and never null: a `NULL` column reads
as null without reaching the cast. A subclass of `StringCast` that overrides one of the
two methods must override the other as well, or values stop round-tripping.

## Cache

The package caches all settings under one key and clears it automatically on `set`, and
on any `Setting` model save or delete.

Eviction is deferred to the outermost commit when the write happens inside a
transaction, so a concurrent reader cannot cache state that is not committed yet. A
rolled back write leaves the cache untouched.

Writes that bypass Eloquent events do not clear it. Query-builder `update`/`delete`,
`upsert`, raw SQL, and direct database edits leave the snapshot stale for up to the TTL.
Call `Settings::clearCache()` after those, or set `cache.enabled` to `false`.

The cache is not a lock. A read that misses the cache while a write commits can store
the snapshot from before the write, which then lives until the next write or the TTL.
Inside a transaction, `get` after `set` returns the value from before the transaction
until it commits. Use a short TTL, or disable the cache, where that matters.

`cache.key` is a prefix, not the whole key. The connection name, a hash of the
database with its host and port, and the table are appended, so a multi-tenant application that swaps connections, or swaps the
database behind one connection, gets a separate entry per tenant instead of serving one
tenant's settings to another. `Settings::cacheKey()` returns the key actually in use.

## Encryption

Enable encryption to store raw values in encrypted form in the database. Values are decrypted on read.

```php
return [
    'encryption' => [
        'enabled' => true,
    ],
];
```

Each row records whether its own value is encrypted, in the `encrypted` column added in
1.2. Reads follow that marker, never the current config flag, so the setting is safe to
turn on or off at any point:

- Turning it **on** leaves existing plaintext rows readable. They stay plaintext until
  the next write, which stores them encrypted.
- Turning it **off** leaves existing encrypted rows readable. They stay encrypted until
  the next write, which stores them as plaintext.
- Plaintext and encrypted rows coexist in the same table without special handling.

Empty strings and nulls are never encrypted, since ciphertext of an empty value carries
no secret and only wastes storage.

Encryption uses the application key. Rotating `APP_KEY` without re-encrypting will make
reads of encrypted rows throw, which is deliberate: failing loudly beats handing the
application a decrypted-looking value it cannot trust. The exception keeps its class
and names the setting, so one unreadable row in `all()` or `group()` is easy to find.
A malformed `json` value fails the same way with a `JsonException`.

On a table without the marker column, the package falls back to deciding encryption
globally from the config flag. `Settings::tracksEncryptionPerRow()` reports which mode
is active.

## Public API surface

Semantic versioning covers exactly this; everything else is internal and may change in
any release.

- `Vaslv\LaravelSettings\Facades\Settings` and `SettingsManager` (container alias
  `settings.manager`): `get`, `set`, `has`, `all`, `group`, `groups`, `clearCache`,
  `cacheKey`, `castValue`, `tracksEncryptionPerRow`.
- The `setting()` helper.
- `SettingCaster` (constructor with a custom type map, `has`, `resolve`), the
  `Casts\SettingCast` interface, `Casts\AbstractCast` and `Casts\StringCast` for
  extension, and the `SettingType` enum.
- The `Models\Setting` model and its columns. `toArray()` and `toJson()` leave out
  `value` on encrypted rows; read it with `getValue()`.
- The `config/settings.php` keys, the publish tags `settings-config` and
  `settings-migrations`, and the migrations' effect on the schema.

## Compatibility

CI tests every push on:

- Laravel 12 on PHP 8.2, with the highest and with the lowest allowed dependencies
- Laravel 13 on PHP 8.3

Each run includes PostgreSQL, where the timestamp handling differs from other drivers.

## Development

Composer and PHP run in Docker; `make` lists the targets.

```bash
make up        # PostgreSQL + PHP 8.4 (PHP_VERSION=8.2 make up for another PHP)
make install
make check     # validate, audit, Pint, PHPStan, all tests
```

The PostgreSQL tests read `SETTINGS_TEST_PGSQL_HOST` (and `_PORT`, `_DATABASE`,
`_USERNAME`, `_PASSWORD`); the Compose stack sets them. Without the host they fail instead of being skipped.

## License

MIT, see [LICENSE](LICENSE).
