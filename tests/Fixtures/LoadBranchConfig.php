<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\DynamicConfig\Tests\Fixtures;

use Illuminate\Support\Facades\Config;

/**
 * The job middleware of docs/sections/09-long-running-processes.md.
 */
final class LoadBranchConfig
{
    public function handle(object $job, callable $next): void
    {
        $config = config();
        $original = $config->all();

        try {
            Config::dynamic()->load();
            Config::dynamic($job->branch)->load();

            $next($job);
        } finally {
            foreach (array_diff_key($config->all(), $original) as $key => $value) {
                unset($config[$key]);
            }

            $config->set($original);
        }
    }
}
