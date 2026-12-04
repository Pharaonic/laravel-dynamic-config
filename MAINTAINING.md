# Maintaining This Package

This file records package-specific maintainer facts that are safe to keep in the public repository.

## Purpose

Persist Laravel configuration values in a database table, in a global scope (identifier null), in named scopes, or in the scope of a saved Eloquent model, and merge one scope at a time into the config repository with `Config::dynamic($identifier)->load()`.

## Supported Laravel lines

One branch per Laravel major, from `9.x` to the newest major. Each line's PHP range, `illuminate/*` constraint, and tools follow the Pharaonic Laravel line table. The package starts at `9.x` because `Config::dynamic()` is a macro on `Illuminate\Config\Repository`, which is only `Macroable` from Laravel 9.24.0; no release ever supported Laravel 6–8. The `9.x` line requires `illuminate/*` `^9.33`: below 9.24 the macro cannot exist, and 9.33 is the first release that requires a Carbon release working on PHP 8.2.

## Core library

None. The package is Laravel glue only: the config repository, the query builder, and the cache.

## Public API invariants

Configuration keys (`pharaonic.dynamic-config.*`), publish tags, translation keys, event classes and their properties, and registered Blade, Artisan, macro, and validation names are public API.

- Macro: `Config::dynamic(string|Model|null $identifier = null)` on `Illuminate\Config\Repository`, returning `DynamicConfig`. An empty identifier, or a model that is not saved or has no string or integer key, throws `InvalidArgumentException`.
- A model scope is the identifier `{getMorphClass()}:{getKey()}`, so `Config::dynamic($branch)` and `Config::dynamic('branch:12')` are the same scope. Changing this format orphans every stored model scope; there are no morph columns on purpose, to keep the `(identifier, key)` uniqueness rules.
- `DynamicConfig`: `load()`, `get($key, $default = null)`, `has($key)`, `set($key, $value)`, `forget($key)`, `all()`, and the static `withoutEvents(callable)`. Its constructor is internal.
- `load()` merges only its own scope, never another identifier or the global scope. Associative arrays merge recursively into the current value; lists, scalars, null, and empty arrays replace it. Keys are applied in string order, so a parent key comes before its children. A later `load()` wins.
- `get()`, `has()`, and `all()` read only the stored values of their scope, by exact key. `all()` is flat, keyed by the dotted key, in string order.
- `set()` and `forget()` change the database and forget that scope's cache entry, now and again when the outermost transaction of the package's connection commits or rolls back. They never change the config repository; only `load()` does. Reads skip the cache while that connection has an open transaction.
- Events: `Events\DynamicConfigStored` (`identifier`, `key`, `value`) after every `set()`, also for an unchanged value, and `Events\DynamicConfigForgotten` (`identifier`, `key`) after a `forget()` that deleted a row. Both wait for the outermost commit, are dropped on rollback, follow the `events` option, and are silenced by `DynamicConfig::withoutEvents()`, decided when the change is made.
- Exception messages are translated under `dynamic-config::exceptions` (English and Arabic); the English text is the established one.
- Values are stored as JSON (`JSON_PRESERVE_ZERO_FRACTION`): null, bool, int, finite float, UTF-8 string, and arrays of them. Anything else throws `Exceptions\UnsupportedValueException` (an `InvalidArgumentException`) naming the key, scope, and type, never the value.
- Configuration: `pharaonic.dynamic-config.connection`, `.table`, `.events`, `.cache.enabled`, `.cache.store`, and `.cache.ttl`, with the `DYNAMIC_CONFIG_CONNECTION`, `DYNAMIC_CONFIG_TABLE`, `DYNAMIC_CONFIG_EVENTS`, `DYNAMIC_CONFIG_CACHE`, and `DYNAMIC_CONFIG_CACHE_STORE` environment variables.
- Cache key: `pharaonic:dynamic-config:` plus the SHA-1 of the JSON `[connection, table, identifier]`. Changing it makes every application read its scopes from the database once more.
- Publish tags: `pharaonic`, `laravel-dynamic-config`, `pharaonic-config`, `dynamic-config-config`, `pharaonic-migrations`, `dynamic-config-migrations`, `pharaonic-translations`, and `dynamic-config-translations`.

## Tests on database servers

`DYNAMIC_CONFIG_TEST_DB` (`mysql`, `mariadb`, `pgsql`) with `DYNAMIC_CONFIG_TEST_DB_HOST`, `_PORT`, `_DATABASE`, `_USERNAME`, and `_PASSWORD` runs the suite on a server, as the `databases` CI job does (MySQL 8.4, MariaDB 11, PostgreSQL 16). `ConcurrencyTest` starts competing PHP processes and only runs there; the real MariaDB 1020 test runs on MariaDB only.

## Package-specific constraints

- The migration file name `2026_11_03_000001_create_dynamic_configs_table.php` never changes, or applications run it again. Later schema changes go in new migrations.
- The table has a unique `(identifier, key)` index, but most databases let several NULL identifiers share a key. Named scopes use `upsert()`. The global scope, in one transaction, updates the key's rows or inserts one, then deletes every row but the newest; reads let the newest row win. Do not replace this with a plain `upsert()`. Concurrent first writes can each insert a row (PostgreSQL's read committed); the next write removes the duplicates.
- A global write starts its own transaction with a write, and outside a caller transaction it runs again (up to five times, with a short random pause) after a deadlock or MariaDB 11.6+ error 1020, which roll the whole transaction back. Inside a caller transaction it runs without a savepoint and leaves those errors to the caller, because the database has already rolled the caller's transaction back.
- After-commit work uses `Support\Transactions` (the `laravel-has-files` mechanism), listening to the connection's transaction events, not Laravel's `DB::afterCommit()`: on Laravel 13 that attaches callbacks, after-commit and rollback alike, to the last open transaction of any connection, not of the package's connection. Tests therefore never run inside a wrapping transaction (`TestCase::refreshDatabase()`). Levels opened without a transaction event, such as the transaction `RefreshDatabase` opens around an application's test, do not count: the outermost transaction is the first one opened above them. `tests/RefreshDatabase` (`RefreshDatabaseTestCase`) runs the package inside such a transaction.
- Nothing is loaded at boot. The provider only merges config, loads migrations, registers the macro, and publishes.
- The only static state is the `withoutEvents()` depth, which every scope restores in `finally`. `DynamicConfig` reaches the config repository, database, cache, events, and translator through facades, so it always uses the current application (the per-request sandbox under Octane). Pending after-commit callbacks live in the `Support\Transactions` singleton and are dropped when their transaction ends.

- From `10.x` on, the package ships Laravel Boost resources: `resources/boost/guidelines/core.blade.php` and `resources/boost/skills/dynamic-config-development/SKILL.md`, checked by `tests/Unit/BoostResourcesTest.php`, which also renders the guideline through Blade. Boost compiles the guideline with Blade, so every code snippet sits inside `@verbatim`. They describe only public API, stay the same on every line from `10.x` except the guideline's note on which Boost installs the skill, and change with the API. `9.x` has none, because Boost needs Laravel 10.

## Branch notes

Fixes land on the oldest affected line and are ported to every later line and `develop`.

- `13.x` supports PHP 8.6. Pest 4 cannot install there, so the line allows Pest 5 from 5.3.4 with PHPUnit 13 from 13.4.5; PHP 8.3 keeps Pest 4. Pint starts at 1.30.6, the first release without PHP 8.6 deprecations.

## Documentation

https://pharaonic.dev/packages/laravel/dynamic-config

Keep this file factual and package-specific. General Pharaonic engineering policy belongs in the private engineering repository, not here.
