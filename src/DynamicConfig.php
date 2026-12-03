<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\DynamicConfig;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;
use Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigForgotten;
use Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigStored;
use Pharaonic\Laravel\DynamicConfig\Exceptions\UnsupportedValueException;
use Pharaonic\Laravel\DynamicConfig\Support\Transactions;

/**
 * The persisted values of one dynamic config scope: the global scope
 * (identifier null), one named identifier, or one saved model, stored as the
 * identifier "{morph class}:{key}". Returned by Config::dynamic().
 *
 * get(), has() and all() read only this scope's stored values; load() merges
 * them into the config repository, where config() reads the final value.
 */
final class DynamicConfig
{
    /**
     * Open withoutEvents() scopes. Every scope restores it when it ends,
     * so nothing carries over to a later request or job.
     */
    private static int $eventsSuppressed = 0;

    /**
     * How many times a global write runs when competing writers conflict.
     */
    private const GLOBAL_WRITE_ATTEMPTS = 5;

    private ?string $identifier;

    /**
     * @internal Use Config::dynamic($identifier).
     */
    public function __construct(string|Model|null $identifier = null)
    {
        if ($identifier instanceof Model) {
            $key = $identifier->getKey();

            if (! $identifier->exists || (! is_int($key) && (! is_string($key) || $key === ''))) {
                throw new InvalidArgumentException(self::message('invalid_model', ['model' => $identifier::class]));
            }

            $identifier = $identifier->getMorphClass().':'.$key;
        }

        if ($identifier === '') {
            throw new InvalidArgumentException(self::message('invalid_identifier'));
        }

        $this->identifier = $identifier;
    }

    /**
     * Run the callback without dispatching DynamicConfigStored or
     * DynamicConfigForgotten for the changes it makes, and return its result.
     * Scopes nest, and the previous state comes back even when the callback
     * throws. A change made inside the scope stays silent when its transaction
     * commits after the scope has ended.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public static function withoutEvents(callable $callback): mixed
    {
        self::$eventsSuppressed++;

        try {
            return $callback();
        } finally {
            self::$eventsSuppressed--;
        }
    }

    /**
     * Merge this scope's values into the config repository. Associative
     * arrays merge recursively into the current value; scalars and lists
     * replace it. A later load() wins over an earlier one.
     */
    public function load(): void
    {
        foreach ($this->all() as $key => $value) {
            $current = Config::get((string) $key);

            Config::set((string) $key, self::isMergeable($value) && is_array($current) ? self::merge($current, $value) : $value);
        }
    }

    /**
     * The value stored for the key in this scope, without falling back to
     * other scopes or to the config files.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $values = $this->all();

        return array_key_exists($key, $values) ? $values[$key] : value($default);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    /**
     * Store the value for the key in this scope. The config repository only
     * changes on the next load().
     *
     * @throws UnsupportedValueException
     */
    public function set(string $key, mixed $value): void
    {
        if ($key === '' || in_array('', explode('.', $key), true)) {
            throw new InvalidArgumentException(self::message('invalid_key', ['key' => $key]));
        }

        $this->ensureSupported($key, $value);

        $row = [
            'value' => json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR),
            'updated_at' => $now = Carbon::now(),
        ];

        if ($this->identifier !== null) {
            $this->table()->upsert(
                [['identifier' => $this->identifier, 'key' => $key, 'created_at' => $now] + $row],
                ['identifier', 'key'],
                ['value', 'updated_at'],
            );
        } else {
            $this->storeGlobal($key, $row + ['created_at' => $now]);
        }

        $this->changed(new DynamicConfigStored($this->identifier, $key, $value));
    }

    /**
     * Store a global key. The global scope takes several statements, so they
     * run in one transaction: the package's own, or the caller's when one is
     * open, without a savepoint.
     *
     * @param  array{value: string, updated_at: Carbon, created_at: Carbon}  $row
     */
    private function storeGlobal(string $key, array $row): void
    {
        $connection = $this->connection();

        // MariaDB 11.6+ (error 1020) and a deadlock roll the whole transaction
        // back, savepoints included. Inside the caller's transaction the error
        // goes to the caller, who owns that transaction and its retry.
        if ($connection->transactionLevel() > 0) {
            $this->writeGlobal($key, $row);

            return;
        }

        // Writers creating the same global key at once can deadlock on MySQL
        // and MariaDB, and MariaDB 11.6+ refuses (error 1020) to change a row
        // another transaction committed after this one's first plain read. A
        // new run starts from a fresh read and finds the row the other wrote.
        for ($attempt = 1; ; $attempt++) {
            try {
                $connection->transaction(fn () => $this->writeGlobal($key, $row));

                return;
            } catch (QueryException $exception) {
                if ($attempt >= self::GLOBAL_WRITE_ATTEMPTS || ! $this->isWriteConflict($exception)) {
                    throw $exception;
                }

                usleep(random_int(1000, 5000) * $attempt);
            }
        }
    }

    /**
     * A deadlock, a serialization failure or MariaDB's error 1020, told from
     * the driver's error info only: the exception message also holds the SQL
     * bindings, which are the caller's keys and values.
     */
    private function isWriteConflict(QueryException $exception): bool
    {
        $error = is_array($exception->errorInfo) ? $exception->errorInfo : [];
        $state = $error[0] ?? null;
        $code = $error[1] ?? null;

        $connection = $this->connection();

        if ($connection instanceof Connection && $connection->getDriverName() === 'mysql') {
            // 1213: deadlock; 1020: record changed since the snapshot (MariaDB 11.6+).
            return is_numeric($code) && in_array((int) $code, [1020, 1213], true);
        }

        // 40001: serialization failure; 40P01: PostgreSQL deadlock.
        return in_array($state, ['40001', '40P01'], true);
    }

    /**
     * @param  array{value: string, updated_at: Carbon, created_at: Carbon}  $row
     */
    private function writeGlobal(string $key, array $row): void
    {
        $values = ['value' => $row['value'], 'updated_at' => $row['updated_at']];

        // MySQL counts changed rows only, so an unchanged value updates none.
        if ($this->scope()->where('key', $key)->update($values) === 0 && ! $this->scope()->where('key', $key)->exists()) {
            $this->table()->insertGetId(['identifier' => null, 'key' => $key] + $row);
        }

        // A unique index does not stop two NULL identifiers sharing a key, and
        // concurrent first writes can each insert a row. Keep only the newest;
        // until then, reads let the newest row win.
        $newest = $this->scope()->where('key', $key)->max('id');

        if (is_numeric($newest)) {
            $this->scope()->where('key', $key)->where('id', '<', $newest)->delete();
        }
    }

    /**
     * Delete the key from this scope. Other scopes and the config files keep
     * their values. Forgetting a key that is not stored does nothing.
     */
    public function forget(string $key): void
    {
        if ($this->scope()->where('key', $key)->delete() > 0) {
            $this->changed(new DynamicConfigForgotten($this->identifier, $key));
        }
    }

    /**
     * Every value stored in this scope, keyed by its dotted key, in key order.
     *
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        // Inside a transaction the rows may hold changes that are not committed
        // yet, which must neither be served to nor stored for other processes.
        if (! $this->setting('cache.enabled') || $this->connection()->transactionLevel() > 0) {
            return $this->fetch();
        }

        $ttl = $this->setting('cache.ttl');

        /** @var array<array-key, mixed> */
        return $this->store()->remember($this->cacheKey(), is_numeric($ttl) ? (int) $ttl : null, fn (): array => $this->fetch());
    }

    /**
     * @return array<array-key, mixed>
     */
    private function fetch(): array
    {
        // Ordered by id, so the newest row wins while a concurrent duplicate
        // of a global key still exists. String key order puts a parent key
        // before its children, so load() sets "mail" before "mail.from.address".
        return $this->scope()->orderBy('id')->pluck('value', 'key')
            ->map(fn (mixed $value): mixed => is_string($value) ? json_decode($value, true, 512, JSON_THROW_ON_ERROR) : null)
            ->sortKeys(SORT_STRING)
            ->all();
    }

    private function ensureSupported(string $key, mixed $value): void
    {
        if (is_array($value)) {
            foreach ($value as $nested => $item) {
                $this->ensureSupported("{$key}.{$nested}", $item);
            }

            return;
        }

        $type = match (true) {
            is_float($value) && ! is_finite($value) => 'non-finite float',
            is_string($value) && preg_match('//u', $value) !== 1 => 'non-UTF-8 string',
            $value === null, is_scalar($value) => null,
            default => get_debug_type($value),
        };

        if ($type !== null) {
            throw new UnsupportedValueException($key, $type, $this->identifier);
        }
    }

    /**
     * @phpstan-assert-if-true array<array-key, mixed> $value
     */
    private static function isMergeable(mixed $value): bool
    {
        return is_array($value) && Arr::isAssoc($value);
    }

    /**
     * @param  array<array-key, mixed>  $base
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function merge(array $base, array $values): array
    {
        foreach ($values as $key => $value) {
            $current = $base[$key] ?? null;

            $base[$key] = self::isMergeable($value) && is_array($current) ? self::merge($current, $value) : $value;
        }

        return $base;
    }

    /**
     * Forget the scope's cache entry now and once the change's transaction
     * ends, and dispatch the event once it commits. Whether the event is
     * dispatched is decided now, inside any withoutEvents() scope.
     */
    private function changed(DynamicConfigStored|DynamicConfigForgotten $event): void
    {
        $connection = $this->connection();
        $dispatch = self::$eventsSuppressed === 0 && (bool) $this->setting('events');
        $cache = $this->setting('cache.enabled') ? [$this->store(), $this->cacheKey()] : null;

        $forget = static function () use ($cache): void {
            if ($cache !== null) {
                $cache[0]->forget($cache[1]);
            }
        };

        $forget();

        $transactions = Transactions::instance();
        $transactions->afterRollback($connection, $forget);
        $transactions->afterCommit($connection, static function () use ($forget, $dispatch, $event): void {
            $forget();

            if ($dispatch) {
                Event::dispatch($event);
            }
        });
    }

    private function connection(): ConnectionInterface
    {
        $connection = $this->setting('connection');

        return DB::connection(is_string($connection) ? $connection : null);
    }

    private function table(): Builder
    {
        $table = $this->setting('table');

        return $this->connection()->table(is_string($table) ? $table : 'dynamic_configs');
    }

    private function scope(): Builder
    {
        return $this->identifier === null
            ? $this->table()->whereNull('identifier')
            : $this->table()->where('identifier', $this->identifier);
    }

    private function store(): CacheRepository
    {
        $store = $this->setting('cache.store');

        return Cache::store(is_string($store) ? $store : null);
    }

    private function cacheKey(): string
    {
        // Hashing the connection, table and identifier keeps "global" apart
        // from an identifier named "global" and keeps keys store-safe.
        return 'pharaonic:dynamic-config:'.sha1((string) json_encode([
            $this->setting('connection'),
            $this->setting('table'),
            $this->identifier,
        ]));
    }

    private function setting(string $key): mixed
    {
        return Config::get("pharaonic.dynamic-config.{$key}");
    }

    /**
     * A translated exception message. Values are put in with strtr(), in one
     * pass, so a placeholder inside a value is never replaced again.
     *
     * @param  array<string, string>  $replace
     */
    private static function message(string $key, array $replace = []): string
    {
        $message = Lang::get("dynamic-config::exceptions.{$key}");
        $message = is_string($message) ? $message : $key;

        $placeholders = [];

        foreach ($replace as $name => $value) {
            $placeholders[":{$name}"] = $value;
        }

        return strtr($message, $placeholders);
    }
}
