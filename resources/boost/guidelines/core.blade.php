## Laravel Dynamic Config (pharaonic/laravel-dynamic-config)

Stores configuration values in a database table, globally, per identifier or per Eloquent model, and merges them into Laravel's config repository when the application calls `load()`. The `dynamic-config-development` skill holds the full API, caching, events and testing; it is a Boost 2 addition, and Boost 1, the release for Laravel 10, installs this guideline only.

### Conventions

- Every call starts with `Config::dynamic($identifier)` (or `config()->dynamic()`): no argument or `null` is the global scope, a non-empty string a named scope, a saved model the scope `{morph class}:{key}`. Register a morph map before storing model scopes.
- Nothing loads automatically. Load the scopes a request or job needs where it starts (a middleware or job middleware), in order: the scope loaded last wins. Loading a named scope never loads the global scope.
- `load()` merges into the config repository: associative arrays merge recursively, scalars and lists replace. Read the final value with `config()` or `Config::get()`, never with the scope.
- A scope's `get()`, `has()` and `all()` read only that scope's stored values by exact key. `set()` and `forget()` change the database and the scope's cache entry, never the loaded config: the change is seen on the next `load()`. Reads skip the cache inside any open transaction, so tests using `RefreshDatabase` always read the database.
- Values are null, bool, int, finite float, UTF-8 string and arrays of them; anything else throws `UnsupportedValueException` before writing.
- `DynamicConfigStored` and `DynamicConfigForgotten` are dispatched after the outermost commit, dropped on rollback. Turn them off with `pharaonic.dynamic-config.events` or `DynamicConfig::withoutEvents(fn () => ...)`.
- In queue workers, restore the configuration after each job: a loaded scope stays loaded for the next job.

### Main features

@verbatim
<code-snippet name="Store, load and read" lang="php">
use Illuminate\Support\Facades\Config;

Config::dynamic()->set('mail.from.address', 'global@example.com');
Config::dynamic('branch-12')->set('mail.from.address', 'branch@example.com');
Config::dynamic($branch)->set('services.mailgun', ['domain' => 'branch.example.com']);

Config::dynamic()->load();            // config files < global
Config::dynamic('branch-12')->load(); // < branch-12, loaded last, wins

config('mail.from.address'); // "branch@example.com"
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Stored values of one scope" lang="php">
$scope = Config::dynamic('branch-12');

$scope->get('mail.from.address', 'fallback@example.com'); // stored value or default
$scope->has('mail.from.address');                         // a stored null counts
$scope->all();                                            // flat, keyed by dotted key
$scope->forget('mail.from.address');
</code-snippet>
@endverbatim
