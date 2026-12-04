---
name: dynamic-config-development
description: Store Laravel configuration values in the database with pharaonic/laravel-dynamic-config, covering global, named and model scopes, loading and layering them into the config repository, merge rules, stored values, caching, events, transactions, queue workers and testing. Use when adding per-tenant, per-company or per-branch settings that override config files, loading them in middleware, or testing code that writes them.
---

# Laravel Dynamic Config Development

## When to use this skill

Use this skill when configuration must change at runtime without editing config files: values set by an admin panel, per tenant, company or branch overrides, or per model settings, and when loading those values for a request or job, or testing code that writes them.

## Setup

- `composer require pharaonic/laravel-dynamic-config`, then `php artisan migrate`: the provider is auto-discovered and loads the migration of the `dynamic_configs` table.
- `php artisan vendor:publish --tag=dynamic-config-config` creates `config/pharaonic/dynamic-config.php`; `--tag=dynamic-config-migrations` copies the migration; `--tag=dynamic-config-translations` the English and Arabic messages (namespace `dynamic-config`).

## Configuration

| Key | Default | Meaning |
| --- | --- | --- |
| `pharaonic.dynamic-config.connection` | `null` (`DYNAMIC_CONFIG_CONNECTION`) | The connection that stores the values; `null` is the default connection. |
| `pharaonic.dynamic-config.table` | `dynamic_configs` (`DYNAMIC_CONFIG_TABLE`) | The table. |
| `pharaonic.dynamic-config.events` | `true` (`DYNAMIC_CONFIG_EVENTS`) | Dispatch `DynamicConfigStored` and `DynamicConfigForgotten`. |
| `pharaonic.dynamic-config.cache.enabled` | `true` (`DYNAMIC_CONFIG_CACHE`) | Cache each scope as one entry. |
| `pharaonic.dynamic-config.cache.store` | `null` (`DYNAMIC_CONFIG_CACHE_STORE`) | The cache store; `null` is the default store. |
| `pharaonic.dynamic-config.cache.ttl` | `null` | Seconds before an entry expires; `null` keeps it until the scope is written. |

## Scopes

```php
use Illuminate\Support\Facades\Config;

Config::dynamic();            // the global scope (identifier null)
Config::dynamic('branch-12'); // a named scope
Config::dynamic($branch);     // a saved model: identifier "{morph class}:{key}", e.g. "branch:12"
config()->dynamic('branch-12'); // the same macro on the repository
```

- `Config::dynamic('')`, an unsaved model or a model without a string or integer key throw `InvalidArgumentException`.
- Without a morph map the identifier holds the class name, and renaming the class leaves its values behind: use `Relation::enforceMorphMap()`.
- Prefix string identifiers with their type (`company-1`, `branch-12`) so two kinds of scope never share values.

## Loading and layering

```php
Config::dynamic()->load();            // config files < global
Config::dynamic('company-1')->load(); // < company-1
Config::dynamic('branch-12')->load(); // < branch-12

config('mail.from.address');          // the resolved value
```

- Each `load()` applies one scope; there are no parent scopes. Load them in the order they should win.
- Merge rules: an associative array merges recursively into an array value; a scalar, `null`, a list or `[]` replaces it. A dotted key changes only its leaf and keeps its siblings. Within a scope, keys apply in string order, so a parent key comes before its children.
- `load()` only changes the repository in memory; `config:cache` keeps caching the config files, and the provider never queries the database at boot.
- Services resolved before `load()` (a mailer, a cache store) keep the old values: load scopes first.

## Stored values

```php
$scope = Config::dynamic('branch-12');

$scope->set('mail.from.address', 'branch@example.com'); // void; writes even an unchanged value
$scope->get('mail.from.address');                       // stored value or null
$scope->get('mail.from.address', fn () => 'lazy@example.com');
$scope->has('mail.from.address');                       // true, also for a stored null
$scope->all();                                          // ['mail.from.address' => 'branch@example.com', ...]
$scope->forget('mail.from.address');                    // no-op when not stored
```

- Keys match exactly: after `set('mail.from', [...])`, `has('mail.from.address')` is false. `all()` is flat and sorted by key.
- A key is dotted with no empty segment: `''`, `mail.`, `.mail` and `mail..from` throw `InvalidArgumentException`.
- Values: null, bool, int, finite float (`2.0` stays a float), UTF-8 string and arrays of them. Closures, objects, resources, `NAN`, `INF` and invalid UTF-8 throw `Pharaonic\Laravel\DynamicConfig\Exceptions\UnsupportedValueException` (an `InvalidArgumentException`) naming the key, scope and type, never the value.
- `set()` and `forget()` never change the loaded config; the next `load()` sees them.

## Caching

- One cache entry per scope, keyed `pharaonic:dynamic-config:` plus a SHA-1 of connection, table and identifier. A write forgets its scope's entry at once and again when the outermost transaction commits or rolls back.
- Inside an open transaction on the package's connection, reads skip the cache, because the rows may hold uncommitted changes. That includes the transaction `RefreshDatabase` wraps around each test: there reads always go to the database.
- Rows changed with queries, seeders or a database client are not seen while the scope is cached: write through `set()` and `forget()`, or clear the cache.
- With several servers use a shared store (Redis, Memcached), or set a `ttl` with `file` or `array`.

## Events

| Event | When | Properties |
| --- | --- | --- |
| `Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigStored` | after every `set()` commits | `identifier` (`?string`), `key`, `value` |
| `Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigForgotten` | after a `forget()` that deleted a row commits | `identifier`, `key` |

They wait for the outermost commit on the package's connection and are dropped on rollback. `DynamicConfig::withoutEvents(callable)` (`Pharaonic\Laravel\DynamicConfig\DynamicConfig`) silences the changes made in the callback, nests, and returns the callback's result; `events => false` turns them all off. `value` may be a secret: do not log or broadcast it whole.

## Transactions and concurrency

- A global write runs in one transaction and removes duplicate global rows of its key. Outside a transaction, a deadlock or MariaDB's error 1020 runs it again, up to five times with a short random pause. Inside your own `DB::transaction()` the `QueryException` reaches you: retry your transaction, for example with `DB::transaction($callback, 3)`.

## Queue workers and Octane

- A queue worker keeps its config repository between jobs: load scopes in a job middleware that restores `config()->all()` in `finally`.
- Under Octane each request has its own repository; load scopes in a middleware.

## Testing

- Use your normal database tests with `RefreshDatabase`: the transaction it opens around a test does not hold the events back, but reads in it skip the cache. Test caching without a wrapping transaction (`DatabaseMigrations` or `DatabaseTruncation`).
- Fake only the package events, `Event::fake([DynamicConfigStored::class])`, then `Event::assertDispatched(DynamicConfigStored::class)`.
- Assert the resolved value with `config()` after `load()`, and stored values with the scope's `get()`.
- Assert on exception classes, not messages: they are translated (`dynamic-config::exceptions.*`).
