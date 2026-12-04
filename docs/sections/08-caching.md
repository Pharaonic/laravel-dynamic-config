## Caching

Each scope is read from the database once and kept in the cache as a single entry. `load()`, `get()`, `has()` and `all()` all read that entry, so a request that loads two scopes queries the database at most twice, and not at all once both scopes are cached.

After `load()`, `config()` reads Laravel's config repository in memory and never queries the database.

### Invalidation

`set()` and `forget()` forget the cache entry of their own scope. Other scopes stay cached, and nothing else in your cache is touched.

```php
Config::dynamic('branch-12')->set('mail.from.address', 'branch@example.com');
// the "branch-12" entry is forgotten; the global entry is kept
```

### Transactions

A write inside a database transaction on the package's connection forgets the entry when it runs and once more when the outermost transaction commits or rolls back, so no other process keeps a value read before the commit, and no rolled-back value is served afterwards.

While a transaction is open on that connection, `load()`, `get()`, `has()` and `all()` read the database and neither read nor fill the cache, so they see the transaction's own changes and never share uncommitted ones.

:::info Tests with RefreshDatabase
`RefreshDatabase` runs each test inside a transaction that it never commits, and reads skip the cache while any transaction is open on the package's connection, that one included. So in those tests `load()`, `get()`, `has()` and `all()` always query the database and never fill the cache. This is deliberate: inside a transaction the rows may hold changes that are not committed, and the cache must never keep or share them. To test cache behavior, use a test that is not wrapped in a transaction, such as one with `DatabaseMigrations` or `DatabaseTruncation`.
:::

:::info Another connection
When `connection` points at a different connection than your transaction's, the package's writes are not part of your transaction: they commit at once, and the cache is forgotten right away.
:::

:::warning Direct database changes
A row you change with a query, a seeder or a database client is not seen while its scope is cached. Write through `set()` and `forget()`, or clear the cache after changing rows directly.
:::

### Options

| Option | Effect |
| --- | --- |
| `cache.enabled` | `false` reads the database on every `load()`, `get()`, `has()` and `all()`. |
| `cache.store` | The store that holds the entries, such as `redis`. `null` uses the default store. |
| `cache.ttl` | Seconds before an entry expires on its own. `null` keeps it until the scope is written. |

### Cache keys

An entry's key is `pharaonic:dynamic-config:` followed by a SHA-1 hash of the connection, the table and the identifier. The global scope and an identifier named `global` never share an entry, and a changed connection or table never reads an old entry.

:::tip Shared cache, several servers
Use a shared store such as Redis or Memcached when several servers serve the same application, so a write on one server invalidates the entry for all of them. With the `file` or `array` store, set a `ttl`.
:::
