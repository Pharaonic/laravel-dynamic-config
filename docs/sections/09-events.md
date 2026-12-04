## Events

The package dispatches an event for every change it makes, once the change is committed.

| Event | Dispatched |
| --- | --- |
| `Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigStored` | After every successful `set()`, also when the value is unchanged (`set()` always writes the row). |
| `Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigForgotten` | After a `forget()` that deleted a stored key. Forgetting a key that is not stored dispatches nothing. |

Both carry the scope's `identifier` (`null` for the global scope, `{morph class}:{key}` for a model) and the `key`; `DynamicConfigStored` also carries the stored `value`.

```php title="app/Providers/EventServiceProvider.php"
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigStored;

Event::listen(function (DynamicConfigStored $event) {
    logger()->info('Dynamic config changed', [
        'scope' => $event->identifier ?? 'global',
        'key' => $event->key,
    ]);
});
```

:::warning Values can be secrets
`DynamicConfigStored::$value` is the stored value itself, such as an API key. Don't log or broadcast it as a whole.
:::

### After the commit

Inside a database transaction on the package's connection, the event waits for the outermost transaction to commit. A rolled-back change dispatches nothing, including a change committed by an inner transaction whose outer transaction then rolls back.

```php
DB::transaction(function () {
    Config::dynamic('branch-12')->set('mail.from.address', 'branch@example.com');
    // nothing dispatched yet
});
// DynamicConfigStored is dispatched here
```

### Tests with RefreshDatabase

`RefreshDatabase` runs each test inside a transaction that it opens without Laravel's transaction events and never commits. The package does not count it: the events of a test are dispatched as if it were not there, right after a change made outside the test's own transactions, and when the test's outermost `DB::transaction()` commits otherwise. So `Event::assertDispatched()` sees them. Reads inside that transaction still go to the database, not the cache (see [Caching](#caching)).

```php
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigStored;

class DynamicConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_change_dispatches_its_event(): void
    {
        Event::fake([DynamicConfigStored::class]);

        Config::dynamic('branch-12')->set('mail.from.address', 'branch@example.com');

        Event::assertDispatched(DynamicConfigStored::class);
    }
}
```

### Turning events off

Set `events` to `false` (`DYNAMIC_CONFIG_EVENTS=false`) to dispatch none. To silence one block of changes, such as a seeder or an import, wrap it in `withoutEvents()`, which returns the callback's result:

```php
use Pharaonic\Laravel\DynamicConfig\DynamicConfig;

DynamicConfig::withoutEvents(function () {
    foreach ($defaults as $key => $value) {
        Config::dynamic()->set($key, $value);
    }
});
```

Scopes nest, and events come back when the callback ends, even when it throws. Whether a change dispatches is decided when it is made: a change made inside `withoutEvents()` stays silent when its transaction commits after the callback has returned. Only the package's own events are affected; Laravel's and other packages' events are dispatched as usual.
