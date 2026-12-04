<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\DynamicConfig\Tests\TestCase;

function dynamicConfigCacheKey(?string $identifier): string
{
    return 'pharaonic:dynamic-config:'.sha1((string) json_encode([null, 'dynamic_configs', $identifier]));
}

it('does not serve a rolled-back value read inside the transaction', function (?string $identifier) {
    Config::dynamic($identifier)->set('app.foo', 'committed');

    DB::beginTransaction();
    Config::dynamic($identifier)->set('app.foo', 'rolled-back');

    expect(Config::dynamic($identifier)->get('app.foo'))->toBe('rolled-back');

    DB::rollBack();

    expect(Config::dynamic($identifier)->get('app.foo'))->toBe('committed');
})->with(['global' => [null], 'named' => ['branch-12']]);

it('neither reads nor fills the cache inside a transaction', function () {
    Config::dynamic('branch-12')->set('app.foo', 'bar');
    Config::dynamic('branch-12')->all();

    DB::beginTransaction();

    expect($this->countQueries(fn () => Config::dynamic('branch-12')->all()))->toBe(1);

    Cache::forget(dynamicConfigCacheKey('branch-12'));
    Config::dynamic('branch-12')->all();

    expect(Cache::get(dynamicConfigCacheKey('branch-12')))->toBeNull();

    DB::commit();

    expect($this->countQueries(fn () => Config::dynamic('branch-12')->all()))->toBe(1)
        ->and($this->countQueries(fn () => Config::dynamic('branch-12')->all()))->toBe(0);
});

it('forgets an entry cached by another process before the commit', function (?string $identifier) {
    Config::dynamic($identifier)->set('app.foo', 'old');

    DB::transaction(function () use ($identifier) {
        Config::dynamic($identifier)->set('app.foo', 'new');

        // Another process reads the committed row while this transaction is open.
        Cache::forever(dynamicConfigCacheKey($identifier), ['app.foo' => 'old']);
    });

    expect(Config::dynamic($identifier)->get('app.foo'))->toBe('new');
})->with(['global' => [null], 'named' => ['branch-12']]);

it('forgets an entry cached during a transaction that rolls back', function () {
    Config::dynamic()->set('app.foo', 'committed');

    DB::beginTransaction();
    Config::dynamic()->forget('app.foo');
    Cache::forever(dynamicConfigCacheKey(null), ['app.foo' => 'stale']);
    DB::rollBack();

    expect(Config::dynamic()->get('app.foo'))->toBe('committed');
});

it('waits for the outermost commit', function () {
    Config::dynamic()->set('app.foo', 'committed');

    DB::beginTransaction();
    DB::transaction(fn () => Config::dynamic()->set('app.foo', 'inner'));
    Cache::forever(dynamicConfigCacheKey(null), ['app.foo' => 'stale']);
    DB::rollBack();

    expect(Config::dynamic()->get('app.foo'))->toBe('committed')
        ->and(DB::table('dynamic_configs')->count())->toBe(1);
});

it('keeps the outer change when an inner transaction rolls back', function () {
    DB::transaction(function () {
        Config::dynamic()->set('app.outer', true);

        try {
            DB::transaction(function () {
                Config::dynamic()->set('app.inner', true);

                throw new RuntimeException('inner');
            });
        } catch (RuntimeException) {
        }
    });

    expect(Config::dynamic()->all())->toBe(['app.outer' => true]);
});

it('writes a global key in one transaction of its own', function () {
    $began = 0;
    Event::listen(TransactionBeginning::class, function () use (&$began) {
        $began++;
    });

    Config::dynamic()->set('app.foo', 'one');
    Config::dynamic()->set('app.foo', 'one');
    Config::dynamic()->set('app.foo', 'two');
    Config::dynamic('branch-12')->set('app.foo', 'named');

    expect($began)->toBe(3)
        ->and(Config::dynamic()->get('app.foo'))->toBe('two')
        ->and(DB::table('dynamic_configs')->whereNull('identifier')->count())->toBe(1);
});

it('rolls the whole global write back when a statement fails', function () {
    DB::table('dynamic_configs')->insert(['identifier' => null, 'key' => 'app.foo', 'value' => '"older"']);
    DB::table('dynamic_configs')->update(['value' => '"older"']);
    DB::table('dynamic_configs')->insert(['identifier' => null, 'key' => 'app.bar', 'value' => '"kept"']);

    DB::listen(function (QueryExecuted $query) {
        if (str_starts_with(strtolower($query->sql), 'delete')) {
            throw new RuntimeException('delete failed');
        }
    });

    expect(fn () => Config::dynamic()->set('app.baz', 'new'))->toThrow(RuntimeException::class, 'delete failed');

    expect(DB::table('dynamic_configs')->where('key', 'app.baz')->count())->toBe(0);
});

/**
 * Make the first insert of a global key fail with the given driver error.
 *
 * @param  array{0: string, 1: int, 2: string}  $errorInfo
 */
function failFirstGlobalInsertWith(array $errorInfo): void
{
    $failed = false;

    DB::listen(function (QueryExecuted $query) use (&$failed, $errorInfo) {
        if (! $failed && str_starts_with(strtolower($query->sql), 'insert')) {
            $failed = true;
            $pdo = new PDOException("SQLSTATE[{$errorInfo[0]}]: {$errorInfo[1]} {$errorInfo[2]}");
            $pdo->errorInfo = $errorInfo;

            throw new QueryException($query->connectionName, $query->sql, $query->bindings, $pdo);
        }
    });
}

/**
 * The error MariaDB 11.6+ raises for a row that changed after the transaction's
 * first plain read, or the deadlock MySQL and MariaDB raise, as their driver
 * reports it on this engine's connection.
 */
function failFirstGlobalInsertWithRecordChanged(): void
{
    DB::connection()->getDriverName() === 'mysql'
        ? failFirstGlobalInsertWith(['HY000', 1020, "Record has changed since last read in table 'dynamic_configs'"])
        : failFirstGlobalInsertWith(['40001', 7, 'ERROR:  could not serialize access due to concurrent update']);
}

it('runs a global write again after a write conflict', function () {
    failFirstGlobalInsertWithRecordChanged();

    Config::dynamic()->set('app.foo', 'bar');

    expect(Config::dynamic()->get('app.foo'))->toBe('bar')
        ->and(DB::table('dynamic_configs')->count())->toBe(1);
});

it('leaves a write conflict to the caller inside its transaction', function () {
    failFirstGlobalInsertWithRecordChanged();
    $began = 0;
    Event::listen(TransactionBeginning::class, function () use (&$began) {
        $began++;
    });

    DB::beginTransaction();

    try {
        Config::dynamic()->set('app.foo', 'bar');
        test()->fail('No exception was thrown.');
    } catch (QueryException $exception) {
        expect($exception->errorInfo[0])->toBeIn(['HY000', '40001']);
    } finally {
        DB::rollBack();
    }

    // No savepoint: MariaDB discards savepoints with the transaction it rolls back.
    expect($began)->toBe(1)
        ->and(DB::table('dynamic_configs')->count())->toBe(0);
});

it('does not retry an error whose SQL bindings only look like a conflict', function () {
    // The exception message holds the bindings: a key or value naming a
    // conflict must not make another error look retryable.
    $inserts = 0;
    DB::listen(function (QueryExecuted $query) use (&$inserts) {
        if (str_starts_with(strtolower($query->sql), 'insert')) {
            $inserts++;
        }
    });
    failFirstGlobalInsertWith(['HY000', 1366, 'Incorrect string value']);

    expect(fn () => Config::dynamic()->set('app.Deadlock found when trying to get lock', 'Record has changed since last read 1020 1213 40001'))
        ->toThrow(QueryException::class, 'Record has changed since last read 1020');

    expect($inserts)->toBe(1)
        ->and(DB::table('dynamic_configs')->count())->toBe(0);
});

it('reports a real MariaDB 1020 conflict to the caller transaction', function () {
    if (TestCase::engine() !== 'mariadb') {
        $this->markTestSkipped('MariaDB only.');
    }

    config(['database.connections.second' => TestCase::connection()]);
    Config::dynamic()->set('app.seed', true);

    DB::beginTransaction();

    try {
        // A plain read opens the transaction's snapshot.
        Config::dynamic()->all();

        // Another connection inserts a concurrent global row and commits.
        DB::connection('second')->table('dynamic_configs')->insert(['identifier' => null, 'key' => 'app.foo', 'value' => '"other"']);

        $snapshotIsolation = DB::selectOne('select @@innodb_snapshot_isolation as enabled');

        try {
            Config::dynamic()->set('app.foo', 'mine');
        } catch (QueryException $exception) {
            expect($exception->errorInfo[1])->toBe(1020);

            return;
        }

        expect((bool) ($snapshotIsolation->enabled ?? false))->toBeFalse();
    } finally {
        DB::rollBack();
        DB::connection('second')->table('dynamic_configs')->delete();
    }
});

/**
 * Make the next inserts of a global key fail with these driver errors, one
 * each. The returned object counts the inserts tried.
 *
 * @param  list<array{0: string, 1: int, 2: string}>  $errors
 * @return ArrayObject<string, int>
 */
function failGlobalInsertsWith(array $errors): ArrayObject
{
    $inserts = new ArrayObject(['count' => 0]);

    DB::listen(function (QueryExecuted $query) use (&$errors, $inserts) {
        if (! str_starts_with(strtolower($query->sql), 'insert')) {
            return;
        }

        $inserts['count']++;
        $errorInfo = array_shift($errors);

        if ($errorInfo !== null) {
            $pdo = new PDOException("SQLSTATE[{$errorInfo[0]}]: {$errorInfo[1]} {$errorInfo[2]}");
            $pdo->errorInfo = $errorInfo;

            throw new QueryException($query->connectionName, $query->sql, $query->bindings, $pdo);
        }
    });

    return $inserts;
}

/**
 * MariaDB's error 1020, or a serialization failure, as this engine's driver reports it.
 *
 * @return array{0: string, 1: int, 2: string}
 */
function recordChangedError(): array
{
    return DB::connection()->getDriverName() === 'mysql'
        ? ['HY000', 1020, "Record has changed since last read in table 'dynamic_configs'"]
        : ['40001', 7, 'ERROR:  could not serialize access due to concurrent update'];
}

/**
 * A deadlock, as this engine's driver reports it.
 *
 * @return array{0: string, 1: int, 2: string}
 */
function deadlockError(): array
{
    return DB::connection()->getDriverName() === 'mysql'
        ? ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction']
        : ['40P01', 7, 'ERROR:  deadlock detected'];
}

it('runs a global write at most five times', function () {
    $inserts = failGlobalInsertsWith(array_fill(0, 5, recordChangedError()));

    try {
        Config::dynamic()->set('app.foo', 'bar');
        test()->fail('No exception was thrown.');
    } catch (QueryException $exception) {
        expect($exception->errorInfo[0])->toBe(recordChangedError()[0]);
    }

    expect($inserts['count'])->toBe(5)
        ->and(DB::transactionLevel())->toBe(0)
        ->and(DB::table('dynamic_configs')->count())->toBe(0);
});

it('stores a global write on its fifth run', function () {
    $inserts = failGlobalInsertsWith(array_fill(0, 4, recordChangedError()));
    $began = 0;
    Event::listen(TransactionBeginning::class, function () use (&$began) {
        $began++;
    });

    Config::dynamic()->set('app.foo', 'bar');

    // One transaction per run: Laravel's transaction() retries nothing itself.
    expect($inserts['count'])->toBe(5)
        ->and($began)->toBe(5)
        ->and(Config::dynamic()->get('app.foo'))->toBe('bar');
});

it('shares one budget between deadlocks and write conflicts', function () {
    $inserts = failGlobalInsertsWith([deadlockError(), recordChangedError(), deadlockError(), recordChangedError(), deadlockError()]);

    expect(fn () => Config::dynamic()->set('app.foo', 'bar'))->toThrow(QueryException::class);

    expect($inserts['count'])->toBe(5)
        ->and(DB::table('dynamic_configs')->count())->toBe(0);
});

it('pauses before running a global write again', function () {
    failGlobalInsertsWith([recordChangedError()]);

    $start = microtime(true);
    Config::dynamic()->set('app.foo', 'bar');

    expect(microtime(true) - $start)->toBeGreaterThanOrEqual(0.001);
});
