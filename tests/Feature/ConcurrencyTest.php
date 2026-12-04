<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\DynamicConfig\Tests\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

it('keeps one row per key when processes write the same keys at once', function () {
    if (TestCase::engine() === 'sqlite') {
        $this->markTestSkipped('Competing writers need a database server.');
    }

    $start = sys_get_temp_dir().'/dynamic-config-race-'.bin2hex(random_bytes(6));
    $env = ['DYNAMIC_CONFIG_RACE_START' => $start];

    foreach (['', '_HOST', '_PORT', '_DATABASE', '_USERNAME', '_PASSWORD'] as $suffix) {
        if (($value = getenv('DYNAMIC_CONFIG_TEST_DB'.$suffix)) !== false) {
            $env['DYNAMIC_CONFIG_TEST_DB'.$suffix] = $value;
        }
    }

    $processes = [];

    foreach (range(1, 4) as $number) {
        $process = new Process([(string) (new PhpExecutableFinder())->find(), __DIR__.'/../Fixtures/write-concurrently.php', (string) $number, '25'], null, $env);
        $process->setTimeout(120);
        $process->start();
        $processes[] = $process;
    }

    usleep(500000);
    touch($start);

    try {
        foreach ($processes as $process) {
            $process->wait();

            expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput())
                ->and($process->getOutput())->toBe('ok', $process->getErrorOutput());
        }
    } finally {
        @unlink($start);
    }

    expect(DB::table('dynamic_configs')->whereNull('identifier')->where('key', 'race.global')->count())->toBe(1)
        ->and(DB::table('dynamic_configs')->where('identifier', 'branch-12')->where('key', 'race.named')->count())->toBe(1)
        ->and(Config::dynamic()->get('race.global'))->toEndWith('-24')
        ->and(Config::dynamic('branch-12')->get('race.named'))->toEndWith('-24');
});
