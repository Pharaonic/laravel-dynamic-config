<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Pharaonic\Laravel\DynamicConfig\Tests\Fixtures\LoadBranchConfig;

beforeEach(function () {
    config(['mail.from' => ['address' => 'default@example.com', 'name' => 'My App']]);
});

it('runs the README example', function () {
    Config::dynamic()->set('mail.from.address', 'global@example.com');
    Config::dynamic('branch-12')->set('mail.from.address', 'branch@example.com');

    Config::dynamic()->load();
    Config::dynamic('branch-12')->load();

    expect(config('mail.from.address'))->toBe('branch@example.com');
});

it('isolates consecutive jobs with the documented job middleware', function () {
    Config::dynamic()->set('mail.from.name', 'Global');
    Config::dynamic('branch-1')->set('mail.from.address', 'one@example.com');
    Config::dynamic('branch-1')->set('branch.only', true);
    $before = config()->all();

    $seen = [];
    $job = function (object $job) use (&$seen): void {
        $seen[] = [$job->branch, config('mail.from'), config('branch.only')];
    };

    (new LoadBranchConfig())->handle((object) ['branch' => 'branch-1'], $job);
    (new LoadBranchConfig())->handle((object) ['branch' => 'branch-2'], $job);

    expect($seen)->toBe([
        ['branch-1', ['address' => 'one@example.com', 'name' => 'Global'], true],
        ['branch-2', ['address' => 'default@example.com', 'name' => 'Global'], null],
    ])->and(config('mail.from'))->toBe($before['mail']['from'])
        ->and(config('branch.only'))->toBeNull();
});

it('restores the configuration when the job throws', function () {
    Config::dynamic('branch-1')->set('mail.from.address', 'one@example.com');

    try {
        (new LoadBranchConfig())->handle((object) ['branch' => 'branch-1'], function () {
            throw new RuntimeException('job failed');
        });
    } catch (RuntimeException) {
    }

    expect(config('mail.from.address'))->toBe('default@example.com');
});

it('saves a settings form the documented way', function () {
    $scope = Config::dynamic('branch-12');
    $scope->set('mail.from.name', 'Old name');

    $data = ['from_address' => 'branch@example.com', 'from_name' => ''];

    foreach (['mail.from.address' => 'from_address', 'mail.from.name' => 'from_name'] as $key => $field) {
        if (filled($data[$field] ?? null)) {
            $scope->set($key, $data[$field]);
        } else {
            $scope->forget($key);
        }
    }

    Config::dynamic('branch-12')->load();

    expect($scope->all())->toBe(['mail.from.address' => 'branch@example.com'])
        ->and(config('mail.from'))->toBe(['address' => 'branch@example.com', 'name' => 'My App']);
});

it('copies a scope with all()', function () {
    Config::dynamic('branch-12')->set('mail.from.address', 'branch@example.com');
    Config::dynamic('branch-12')->set('app.flags', ['a' => true]);

    foreach (Config::dynamic('branch-12')->all() as $key => $value) {
        Config::dynamic('branch-13')->set($key, $value);
    }

    expect(Config::dynamic('branch-13')->all())->toBe(Config::dynamic('branch-12')->all());
});
