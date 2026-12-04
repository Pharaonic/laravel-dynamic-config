<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\DynamicConfig\Tests;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase as Orchestra;
use Pharaonic\Laravel\DynamicConfig\DynamicConfigServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    /**
     * @param  \Illuminate\Foundation\Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            DynamicConfigServiceProvider::class,
        ];
    }

    /**
     * @param  \Illuminate\Foundation\Application  $app
     */
    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', self::connection());
        $app['config']->set('cache.default', 'array');
        $app['config']->set('cache.stores.array', ['driver' => 'array', 'serialize' => true]);
        $app['config']->set('cache.stores.secondary', ['driver' => 'array', 'serialize' => true]);
    }

    /**
     * The test connection: SQLite in memory, or the server named by
     * DYNAMIC_CONFIG_TEST_DB (mysql, mariadb or pgsql), as CI runs it.
     *
     * @return array<string, mixed>
     */
    public static function connection(): array
    {
        $engine = self::engine();

        if ($engine === 'sqlite') {
            return ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        }

        $env = fn (string $key, string $default): string => getenv('DYNAMIC_CONFIG_TEST_DB_'.$key) ?: $default;

        return [
            'driver' => $engine === 'mariadb' ? 'mysql' : $engine,
            'host' => $env('HOST', '127.0.0.1'),
            'port' => $env('PORT', $engine === 'pgsql' ? '5432' : '3306'),
            'database' => $env('DATABASE', 'dynamic_config'),
            'username' => $env('USERNAME', $engine === 'pgsql' ? 'postgres' : 'root'),
            'password' => $env('PASSWORD', ''),
            'charset' => $engine === 'pgsql' ? 'utf8' : 'utf8mb4',
            'collation' => $engine === 'pgsql' ? null : 'utf8mb4_unicode_ci',
            'prefix' => '',
            'schema' => 'public',
        ];
    }

    public static function engine(): string
    {
        return getenv('DYNAMIC_CONFIG_TEST_DB') ?: 'sqlite';
    }

    /**
     * After-commit cache invalidation and events need real commits, so a test
     * is never wrapped in a transaction.
     */
    public function refreshDatabase(): void
    {
        if ($this->usingInMemoryDatabase()) {
            $this->refreshInMemoryDatabase();

            return;
        }

        $this->artisan('migrate:fresh');
    }

    /**
     * Count the queries the callback runs against the configured table.
     */
    protected function countQueries(callable $callback): int
    {
        $count = 0;
        $table = (string) config('pharaonic.dynamic-config.table');

        DB::listen(function (QueryExecuted $query) use (&$count, $table): void {
            if (str_contains($query->sql, $table)) {
                $count++;
            }
        });

        $callback();

        return $count;
    }
}
