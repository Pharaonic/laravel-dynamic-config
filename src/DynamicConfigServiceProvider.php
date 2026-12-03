<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\DynamicConfig;

use Illuminate\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\DynamicConfig\Support\Transactions;

final class DynamicConfigServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/dynamic-config.php', 'pharaonic.dynamic-config');

        $this->app->singleton(Transactions::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'dynamic-config');

        // Cache invalidation and events wait for the outermost commit of the
        // connection that stores the values.
        Event::listen(TransactionBeginning::class, fn (TransactionBeginning $event) => Transactions::instance()->began($event));
        Event::listen(TransactionCommitted::class, fn (TransactionCommitted $event) => Transactions::instance()->committed($event));
        Event::listen(TransactionRolledBack::class, fn (TransactionRolledBack $event) => Transactions::instance()->rolledBack($event));

        Repository::macro('dynamic', fn (string|Model|null $identifier = null): DynamicConfig => new DynamicConfig($identifier));

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/dynamic-config.php' => $this->app->configPath('pharaonic/dynamic-config.php'),
            ], ['pharaonic', 'laravel-dynamic-config', 'pharaonic-config', 'dynamic-config-config']);

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], ['pharaonic', 'laravel-dynamic-config', 'pharaonic-migrations', 'dynamic-config-migrations']);

            $this->publishes([
                __DIR__.'/../resources/lang' => lang_path('vendor/dynamic-config'),
            ], ['pharaonic', 'laravel-dynamic-config', 'pharaonic-translations', 'dynamic-config-translations']);
        }
    }
}
