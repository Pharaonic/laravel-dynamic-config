# Changelog

All notable changes to this project are documented here.

## 9.1.1 - Unreleased

### Changed

- Docs: in tests that use `RefreshDatabase`, reads go to the database, not the cache, because they skip the cache inside any open transaction, the test's own included. The caching and events docs say so.

### Fixed

- In an application's tests that use `RefreshDatabase`, `DynamicConfigStored` and `DynamicConfigForgotten` waited for the transaction it opens around each test, which never commits, so `Event::fake()` never saw them. That transaction no longer counts: the events are dispatched as if it were not there.

## 9.1.0 - 2026-12-04

### Added

- `DynamicConfigStored` and `DynamicConfigForgotten` events, dispatched after the outermost commit of each `set()` and of each `forget()` that deleted a row, never for a rolled-back change.
- The `events` option (`DYNAMIC_CONFIG_EVENTS`, on by default) and `DynamicConfig::withoutEvents()`.
- English and Arabic exception messages under `dynamic-config::exceptions`, in the current locale, published with the `dynamic-config-translations` and `pharaonic-translations` tags.
- An upgrade guide and an events section in the documentation.

### Changed

- `set()` and `forget()` dispatch the new events by default.
- Reads skip the cache while the package's connection has an open transaction.
- A global write runs in one transaction, removes every duplicate global row of its key, and runs again (outside a caller transaction) after a deadlock or MariaDB 11.6+ error 1020.
- The CI workflow follows the staged Pharaonic build with SHA-pinned actions, and the suite also runs on MySQL 8.4, MariaDB 11 and PostgreSQL 16.

### Fixed

- A value written in a transaction that rolled back, or read by another process before the commit, could be served from the cache until the next write. The scope's cache entry is now forgotten again when the transaction commits or rolls back.
- A failed global write could leave a partial change outside a transaction.
- `composer audit` failed on PHP 8.0: `symfony/http-kernel` joins the Laravel 9 framework-tree advisories that have no fixed release within the line.

### Compatibility

- Requires `illuminate/cache`, `illuminate/container`, `illuminate/events` and `illuminate/translation` ^9.33, which every Laravel application already has.
- No public name, configuration key or English message changed. Set `events` to `false` to keep 9.0's behavior of dispatching nothing.

## 9.0.0 - 2026-11-04

### Added

- `Config::dynamic(string|Model|null $identifier)` on Laravel's config repository, returning the global scope (null), one named scope, or the scope of one saved Eloquent model (stored as `{morph class}:{key}`).
- `load()`, `get()`, `has()`, `set()`, `forget()` and `all()` on a scope.
- The `dynamic_configs` migration and the `pharaonic.dynamic-config` configuration (connection, table, cache).

### Compatibility

- Laravel 9.33 or later on PHP 8.0, 8.1 or 8.2. Laravel 9.24 is the first release whose config repository accepts macros, and 9.33 the first that requires a Carbon release working on PHP 8.2.
