## Troubleshooting

### `config()` still returns the old value after `set()`

`set()` only stores the value. Call `load()` on the scope again, or wait for the next request where your middleware loads it:

```php
Config::dynamic('branch-12')->set('mail.from.address', 'branch@example.com');
Config::dynamic('branch-12')->load();
```

### `get()` returns `null` although `config()` has a value

`get()` reads only what is stored in that one scope, by exact key. It never falls back to the config files or another scope. Read resolved values with `config()`, and pass a default to `get()` when you need one.

### A value changed in the database is not picked up

The scope is cached. Change rows through `set()` and `forget()`, which forget the cache entry, or run `php artisan cache:clear` after changing rows directly. Set `cache.enabled` to `false` while debugging.

### "Table not found" during `php artisan migrate`

Some code calls `load()` while the application boots, before the `dynamic_configs` table exists. Skip loading in the console, or load scopes in a middleware instead of a service provider.

### `Call to undefined method Illuminate\Config\Repository::dynamic()`

The macro is registered when the package's service provider boots. Don't call `Config::dynamic()` from a service provider's `register()` method; use `boot()`, a middleware or later code. If package discovery is disabled in your application, register `Pharaonic\Laravel\DynamicConfig\DynamicConfigServiceProvider` yourself.

### A model's values disappeared after renaming its class

Without a morph map, a model scope is stored under the model's class name. Register a morph map with the old class name as the alias, or update the `identifier` column of the old rows, as shown in [Model scopes](#scopes-and-layering).

### One job sees another job's values

Queue workers keep the config repository between jobs. Restore it when each job ends, as shown in [Long-Running Processes](#long-running-processes).

### `UnsupportedValueException` when saving a value

Only null, booleans, integers, finite floats, UTF-8 strings and arrays of them can be stored. Convert objects to arrays or strings before calling `set()`, such as `$date->toIso8601String()` for a date.

### A deadlock or error 1020 inside your transaction

Writers creating the same global key at once can deadlock on MySQL and MariaDB, and MariaDB 11.6+ refuses (error 1020, "Record has changed since last read") to change a row another transaction committed after your transaction's first plain read. The database then rolls your whole transaction back, so the package cannot retry inside it: run your transaction again, for example with `DB::transaction($callback, 3)`. Outside a transaction the package retries on its own.

### Changes on one server are not seen on another

Every server has its own cache when the store is `file` or `array`. Use a shared store such as Redis, or set `cache.ttl` so entries expire.
