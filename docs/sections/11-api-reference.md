## API Reference

### Config macro

| Method | Description | Returns |
| --- | --- | --- |
| `Config::dynamic(string\|Model\|null $identifier = null)` | The global scope (`null`), the named scope, or the scope of a saved Eloquent model (`{morph class}:{key}`). Also available as `config()->dynamic()`. Throws `InvalidArgumentException` for an empty identifier or a model that is not saved. | `DynamicConfig` |

### Events control

| Method | Description | Returns |
| --- | --- | --- |
| `DynamicConfig::withoutEvents(callable $callback)` | Runs the callback without dispatching the package's events for the changes it makes, and returns its result. Scopes nest; the previous state comes back even when the callback throws. | `mixed` |

### Scope methods

`Pharaonic\Laravel\DynamicConfig\DynamicConfig`, returned by `Config::dynamic()`.

| Method | Description | Returns |
| --- | --- | --- |
| `load()` | Merges this scope's stored values into the config repository. | `void` |
| `get(string $key, mixed $default = null)` | The value stored for the exact key in this scope, or `$default` (a closure default is called). | `mixed` |
| `has(string $key)` | Whether the exact key is stored in this scope, including a stored `null`. | `bool` |
| `set(string $key, mixed $value)` | Stores the value, also when it is unchanged, forgets this scope's cache entry (again after the transaction ends) and dispatches `DynamicConfigStored` after the commit. Throws `InvalidArgumentException` for an invalid key and `UnsupportedValueException` for an unsupported value. | `void` |
| `forget(string $key)` | Deletes the key from this scope, forgets this scope's cache entry and dispatches `DynamicConfigForgotten` after the commit. A key that is not stored is a no-op: nothing is written, forgotten or dispatched. | `void` |
| `all()` | Every stored key and value of this scope, flat and sorted by key. | `array` |

### Events

| Event | Properties | Dispatched |
| --- | --- | --- |
| `Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigStored` | `?string $identifier`, `string $key`, `mixed $value` | After each `set()` commits. |
| `Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigForgotten` | `?string $identifier`, `string $key` | After a `forget()` that deleted a row commits. |

### Exceptions

| Exception | Thrown when |
| --- | --- |
| `Pharaonic\Laravel\DynamicConfig\Exceptions\UnsupportedValueException` | `set()` receives a closure, object, resource, non-finite float or non-UTF-8 string, even nested in an array. Extends `InvalidArgumentException`. |
| `InvalidArgumentException` | `Config::dynamic('')`, or `set()` with an empty key or a key with an empty segment. |
| `Illuminate\Database\QueryException` | A database error. Inside your own transaction, a deadlock or MariaDB's error 1020 ("Record has changed since last read") on a global write reaches you, because the database rolled your transaction back; outside one, the package runs the write again (up to five times). |

Messages are translated (English and Arabic, `dynamic-config::exceptions`) in the current locale.

### Publish tags

| Tag | Publishes |
| --- | --- |
| `dynamic-config-config` | `config/pharaonic/dynamic-config.php` |
| `dynamic-config-migrations` | The migration into `database/migrations` |
| `dynamic-config-translations` | The English and Arabic messages into `lang/vendor/dynamic-config` |
| `pharaonic-config`, `pharaonic-migrations`, `pharaonic-translations` | The same files, together with other Pharaonic packages' |
| `laravel-dynamic-config`, `pharaonic` | All three |
