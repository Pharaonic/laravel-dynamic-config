<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\DynamicConfig\DynamicConfig;
use Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigForgotten;
use Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigStored;
use Pharaonic\Laravel\DynamicConfig\Support\Transactions;

// An application's tests that use RefreshDatabase run inside a transaction
// that never commits; the events still dispatch as if it were not there.

it('runs inside the refresh database transaction', function () {
    expect(DB::transactionLevel())->toBe(1);
});

it('dispatches the events without a transaction of the test', function (?string $identifier) {
    Event::fake([DynamicConfigStored::class, DynamicConfigForgotten::class]);

    Config::dynamic($identifier)->set('app.foo', 'bar');
    Config::dynamic($identifier)->forget('app.foo');

    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
    Event::assertDispatchedTimes(DynamicConfigForgotten::class, 1);
})->with(['global' => [null], 'named' => ['branch-12']]);

it('dispatches before any transaction event', function (?string $identifier) {
    DynamicConfig::withoutEvents(fn () => Config::dynamic($identifier)->set('app.foo', 'bar'));

    // A fresh tracker has seen no transaction event yet, and neither write
    // opens one inside the test transaction: the test's level is recognized
    // by itself.
    app()->forgetInstance(Transactions::class);
    Event::fake([DynamicConfigStored::class, DynamicConfigForgotten::class]);

    Config::dynamic($identifier)->forget('app.foo');
    Config::dynamic($identifier)->set('app.foo', 'baz');

    Event::assertDispatchedTimes(DynamicConfigForgotten::class, 1);
    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
})->with(['global' => [null], 'named' => ['branch-12']]);

it('waits for the outermost commit of the test', function () {
    $levels = [];
    Event::listen(DynamicConfigStored::class, function () use (&$levels) {
        $levels[] = DB::transactionLevel();
    });

    DB::transaction(function () use (&$levels) {
        DB::transaction(function () {
            Config::dynamic('branch-12')->set('app.foo', 'bar');
        });

        expect($levels)->toBe([]);
    });

    expect($levels)->toBe([1]);
});

it('dispatches nothing for a rolled back transaction of the test', function () {
    Event::fake([DynamicConfigStored::class, DynamicConfigForgotten::class]);

    try {
        DB::transaction(function () {
            Config::dynamic('branch-12')->set('app.foo', 'bar');

            throw new RuntimeException('roll back');
        });
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('roll back');
    }

    DB::beginTransaction();
    DB::transaction(function () {
        Config::dynamic()->set('app.foo', 'bar');
    });
    DB::rollBack();

    expect(DB::table('dynamic_configs')->count())->toBe(0);
    Event::assertNotDispatched(DynamicConfigStored::class);
});
