## Configuration

The configuration lives under the `pharaonic.dynamic-config` key. Every option has a sensible default, so most applications never publish it.

```php title="config/pharaonic/dynamic-config.php"
return [
    'connection' => env('DYNAMIC_CONFIG_CONNECTION'),

    'table' => env('DYNAMIC_CONFIG_TABLE', 'dynamic_configs'),

    'events' => env('DYNAMIC_CONFIG_EVENTS', true),

    'cache' => [
        'enabled' => env('DYNAMIC_CONFIG_CACHE', true),
        'store' => env('DYNAMIC_CONFIG_CACHE_STORE'),
        'ttl' => null,
    ],
];
```

### Options

| Key | Environment variable | Default | Description |
| --- | --- | --- | --- |
| `connection` | `DYNAMIC_CONFIG_CONNECTION` | `null` | The database connection that stores the values. `null` uses the default connection. |
| `table` | `DYNAMIC_CONFIG_TABLE` | `dynamic_configs` | The table that stores the values. The migration creates it under this name. |
| `events` | `DYNAMIC_CONFIG_EVENTS` | `true` | Dispatch `DynamicConfigStored` and `DynamicConfigForgotten` after each change commits. See [Events](#events). |
| `cache.enabled` | `DYNAMIC_CONFIG_CACHE` | `true` | Cache each scope's values. Set it to `false` to read the database on every call. |
| `cache.store` | `DYNAMIC_CONFIG_CACHE_STORE` | `null` | The cache store to use. `null` uses the default store. |
| `cache.ttl` | none | `null` | Seconds a cached scope lives. `null` keeps it until the scope is written. |

:::tip Central database
In a multi-database application, point `connection` at the central connection so every tenant's scope lives in one table.
:::

### The table

The migration creates one row per key and scope:

| Column | Type | Description |
| --- | --- | --- |
| `id` | big integer | Primary key. |
| `identifier` | nullable string (255) | `null` for the global scope, otherwise the scope's identifier. |
| `key` | string (255) | The dotted config key, such as `mail.from.address`. |
| `value` | long text | The value, encoded as JSON. |
| `created_at`, `updated_at` | timestamps | When the key was first stored and last changed. |

A unique index covers `identifier` and `key`. The package also keeps global keys unique on databases that let several `NULL` identifiers share a key: a global write deletes older rows of the same key, and reads let the newest row win until then.

Identifiers and keys are stored as they are, without trimming or changing case, and hold up to 255 characters. Comparison follows the column's collation: on MySQL and MariaDB, the usual `utf8mb4_unicode_ci` compares without case, so `app.Name` and `app.name`, or `Branch-1` and `branch-1`, are the same row there and different rows on PostgreSQL and SQLite. Keep identifiers and keys in one consistent case.

### Translations

Exception messages are translated with Laravel's localization, in English and Arabic, under the `dynamic-config` namespace, and follow the application's current locale. Publish them to change the wording or add a language:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=dynamic-config-translations
```

The files are published to `lang/vendor/dynamic-config`.
