<?php

declare(strict_types=1);

// Started by ConcurrencyTest: boots an application on the test database and
// writes the same keys as the other processes, as fast as it can.

use Illuminate\Support\Facades\Config;
use Orchestra\Testbench\Foundation\Application;
use Pharaonic\Laravel\DynamicConfig\DynamicConfigServiceProvider;
use Pharaonic\Laravel\DynamicConfig\Tests\TestCase;

require __DIR__.'/../../vendor/autoload.php';

[, $process, $writes] = $argv;

$app = Application::create(null, null, ['extra' => ['providers' => [DynamicConfigServiceProvider::class]]]);

$app['config']->set('database.default', 'testing');
$app['config']->set('database.connections.testing', TestCase::connection());
$app['config']->set('pharaonic.dynamic-config.cache.enabled', false);

// Wait for the start signal, so the processes really compete.
while (! file_exists((string) getenv('DYNAMIC_CONFIG_RACE_START'))) {
    usleep(1000);
}

for ($i = 0; $i < (int) $writes; $i++) {
    Config::dynamic()->set('race.global', "{$process}-{$i}");
    Config::dynamic('branch-12')->set('race.named', "{$process}-{$i}");
}

echo 'ok';
