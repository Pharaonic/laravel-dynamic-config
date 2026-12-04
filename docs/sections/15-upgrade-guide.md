## Upgrade Guide

### From 12.0 to 12.1

No code changes are needed. Version 12.1 adds features and fixes and keeps every public name and configuration key.

- **Events.** `set()` and `forget()` now dispatch `DynamicConfigStored` and `DynamicConfigForgotten` after the commit. Set `events` to `false` (`DYNAMIC_CONFIG_EVENTS=false`) in a published configuration to keep the old behavior. See [Events](#events).
- **Transactions.** A write inside a database transaction forgets its cache entry again when the transaction ends, and reads inside a transaction skip the cache. A rolled-back value is no longer served from the cache. See [Caching](#caching).
- **Global writes** run in one transaction, retry on deadlocks and MariaDB's error 1020 outside your transaction, and remove duplicate global rows on every write.
- **Translations.** Exception messages follow the current locale (English and Arabic). The English text is unchanged. Publish them with `--tag=dynamic-config-translations`.

A published `config/pharaonic/dynamic-config.php` keeps working; add the `events` key only to change its default.

### Between Laravel lines

Each Laravel major has its own line (9.x, 10.x, …) with the same API. Upgrading Laravel moves Composer to the matching line; no package changes are needed.

### Changelog

Every release is listed in the [changelog](https://github.com/Pharaonic/laravel-dynamic-config/blob/12.x/CHANGELOG.md).
