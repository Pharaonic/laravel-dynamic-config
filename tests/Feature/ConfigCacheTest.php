<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

// Testbench loads its own skeleton configuration and ignores a cached file, so
// these tests run the package against the file config:cache writes instead.

/**
 * @param  array<string, mixed>  $config
 * @return array<string, mixed>
 */
function cacheDynamicConfig(array $config): array
{
    $path = (string) tempnam(sys_get_temp_dir(), 'dynamic-config');

    try {
        // What config:cache writes to bootstrap/cache/config.php.
        file_put_contents($path, '<?php return '.var_export($config, true).';'.PHP_EOL);

        return require $path;
    } finally {
        @unlink($path);
    }
}

it('keeps the package configuration identical through config:cache', function () {
    $config = $this->app['config']->all();

    $cached = cacheDynamicConfig($config);

    expect($cached['pharaonic']['dynamic-config'])->toBe(config('pharaonic.dynamic-config'));
});

it('works from the configuration config:cache writes', function () {
    $config = cacheDynamicConfig($this->app['config']->all());
    $config['pharaonic']['dynamic-config']['table'] = 'cached_settings';
    $config['pharaonic']['dynamic-config']['cache']['ttl'] = 60;

    // A cached application gets the whole array at once, without the provider's merge.
    $this->app->instance('config', new Illuminate\Config\Repository($config));
    Config::clearResolvedInstances();
    DB::purge();

    // The migration reads the cached table name.
    $this->artisan('migrate:fresh')->assertExitCode(0);

    Config::dynamic()->set('app.foo', 'bar');
    Config::dynamic()->load();

    expect(config('app.foo'))->toBe('bar')
        ->and(DB::table('cached_settings')->count())->toBe(1)
        ->and($this->countQueries(fn () => Config::dynamic()->all()))->toBe(0);

    Config::dynamic()->forget('app.foo');

    expect($this->countQueries(fn () => Config::dynamic()->all()))->toBe(1);
});
