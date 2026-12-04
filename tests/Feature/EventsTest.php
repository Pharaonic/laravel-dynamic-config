<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\DynamicConfig\DynamicConfig;
use Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigForgotten;
use Pharaonic\Laravel\DynamicConfig\Events\DynamicConfigStored;
use Pharaonic\Laravel\DynamicConfig\Tests\Fixtures\Branch;

beforeEach(function () {
    Event::fake([DynamicConfigStored::class, DynamicConfigForgotten::class]);
});

afterEach(function () {
    Relation::morphMap([], false);
});

it('dispatches DynamicConfigStored once per set()', function (?string $identifier) {
    Config::dynamic($identifier)->set('mail.from', ['address' => 'a@example.com']);
    Config::dynamic($identifier)->set('mail.from', ['address' => 'a@example.com']);

    Event::assertDispatchedTimes(DynamicConfigStored::class, 2);
    Event::assertDispatched(DynamicConfigStored::class, fn (DynamicConfigStored $event) => $event->identifier === $identifier
        && $event->key === 'mail.from'
        && $event->value === ['address' => 'a@example.com']);
})->with(['global' => [null], 'named' => ['branch-12']]);

it('names a model scope by its identifier', function () {
    Relation::morphMap(['branch' => Branch::class]);

    Config::dynamic((new Branch())->newFromBuilder(['id' => 12]))->set('app.foo', 'bar');

    Event::assertDispatched(DynamicConfigStored::class, fn (DynamicConfigStored $event) => $event->identifier === 'branch:12');
});

it('dispatches DynamicConfigForgotten only when a row is deleted', function (?string $identifier) {
    Config::dynamic($identifier)->forget('app.foo');

    Event::assertNotDispatched(DynamicConfigForgotten::class);

    Config::dynamic($identifier)->set('app.foo', 'bar');
    Config::dynamic($identifier)->forget('app.foo');

    Event::assertDispatchedTimes(DynamicConfigForgotten::class, 1);
    Event::assertDispatched(DynamicConfigForgotten::class, fn (DynamicConfigForgotten $event) => $event->identifier === $identifier && $event->key === 'app.foo');
})->with(['global' => [null], 'named' => ['branch-12']]);

it('dispatches nothing for a rejected value', function () {
    try {
        Config::dynamic()->set('app.foo', new stdClass());
    } catch (InvalidArgumentException) {
    }

    Event::assertNothingDispatched();
});

it('dispatches after the outermost commit', function () {
    DB::transaction(function () {
        DB::transaction(fn () => Config::dynamic()->set('app.foo', 'bar'));

        Event::assertNotDispatched(DynamicConfigStored::class);
    });

    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
});

it('dispatches nothing for a rolled-back change', function () {
    Config::dynamic()->set('app.foo', 'bar');

    DB::beginTransaction();
    Config::dynamic()->set('app.foo', 'baz');
    Config::dynamic()->forget('app.foo');
    DB::rollBack();

    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
    Event::assertNotDispatched(DynamicConfigForgotten::class);
});

it('dispatches nothing when an inner commit is followed by an outer rollback', function () {
    DB::beginTransaction();
    DB::transaction(fn () => Config::dynamic('branch-12')->set('app.foo', 'bar'));
    DB::rollBack();

    Event::assertNothingDispatched();

    // A later commit does not run what the rolled-back transaction registered.
    DB::transaction(fn () => Config::dynamic('branch-12')->set('app.foo', 'later'));

    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
    Event::assertDispatched(DynamicConfigStored::class, fn (DynamicConfigStored $event) => $event->value === 'later');
});

it('dispatches nothing when the events option is off', function () {
    config(['pharaonic.dynamic-config.events' => false]);

    Config::dynamic()->set('app.foo', 'bar');
    Config::dynamic()->forget('app.foo');

    Event::assertNothingDispatched();
});

it('suppresses events inside withoutEvents() and returns the callback result', function () {
    $result = DynamicConfig::withoutEvents(function () {
        Config::dynamic()->set('app.foo', 'bar');
        Config::dynamic()->forget('app.foo');

        return 'done';
    });

    Config::dynamic()->set('app.after', true);

    expect($result)->toBe('done');
    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
    Event::assertNotDispatched(DynamicConfigForgotten::class);
});

it('nests withoutEvents() scopes', function () {
    DynamicConfig::withoutEvents(function () {
        DynamicConfig::withoutEvents(fn () => Config::dynamic()->set('app.inner', true));

        Config::dynamic()->set('app.outer', true);
    });

    Event::assertNothingDispatched();
});

it('restores events when the callback throws', function () {
    try {
        DynamicConfig::withoutEvents(function () {
            Config::dynamic()->set('app.foo', 'bar');

            throw new RuntimeException('failed');
        });
    } catch (RuntimeException) {
    }

    Config::dynamic()->set('app.next', true);

    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
    Event::assertDispatched(DynamicConfigStored::class, fn (DynamicConfigStored $event) => $event->key === 'app.next');
});

it('keeps a suppressed change silent when its transaction commits later', function () {
    DB::beginTransaction();
    DynamicConfig::withoutEvents(fn () => Config::dynamic()->set('app.silent', true));
    Config::dynamic()->set('app.loud', true);
    DB::commit();

    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
    Event::assertDispatched(DynamicConfigStored::class, fn (DynamicConfigStored $event) => $event->key === 'app.loud');
});

it('leaves Laravel and other events alone', function () {
    Event::fake();
    $dispatched = [];
    Event::listen('custom.event', function () use (&$dispatched) {
        $dispatched[] = true;
    });

    DynamicConfig::withoutEvents(function () {
        Event::dispatch('custom.event');
        Config::dynamic()->set('app.foo', 'bar');
    });

    Event::assertDispatched('custom.event');
    Event::assertNotDispatched(DynamicConfigStored::class);
});

it('isolates consecutive operations of one worker', function () {
    DynamicConfig::withoutEvents(fn () => Config::dynamic()->set('job.one', true));

    DB::beginTransaction();
    Config::dynamic()->set('job.two', true);
    DB::rollBack();

    Config::dynamic()->set('job.three', true);

    Event::assertDispatchedTimes(DynamicConfigStored::class, 1);
    Event::assertDispatched(DynamicConfigStored::class, fn (DynamicConfigStored $event) => $event->key === 'job.three');
});
