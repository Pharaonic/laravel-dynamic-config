<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\DynamicConfig\DynamicConfigServiceProvider;
use Pharaonic\Laravel\DynamicConfig\Exceptions\UnsupportedValueException;

function dynamicConfigMessage(callable $callback): string
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return $exception->getMessage();
    }

    test()->fail('No exception was thrown.');
}

it('has every message in English and Arabic', function () {
    $en = require __DIR__.'/../../resources/lang/en/exceptions.php';
    $ar = require __DIR__.'/../../resources/lang/ar/exceptions.php';

    expect(array_keys($ar))->toBe(array_keys($en));

    foreach ($en as $key => $message) {
        preg_match_all('/:[a-z]+/', $message, $english);
        preg_match_all('/:[a-z]+/', $ar[$key], $arabic);

        expect($arabic[0])->toEqualCanonicalizing($english[0]);
    }
});

it('throws in the current locale', function () {
    app()->setLocale('ar');

    expect(dynamicConfigMessage(fn () => Config::dynamic('')))->toBe('يجب أن يكون معرّف الإعدادات الديناميكية null أو نصًا غير فارغ أو نموذجًا محفوظًا.')
        ->and(dynamicConfigMessage(fn () => Config::dynamic('branch-12')->set('mail.', 'x')))->toContain('[mail.]')
        ->and(dynamicConfigMessage(fn () => Config::dynamic('branch-12')->set('app.foo', new stdClass())))->toContain('[app.foo]')->toContain('[branch-12]')->toContain('[stdClass]');

    app()->setLocale('en');

    expect(dynamicConfigMessage(fn () => Config::dynamic('')))->toBe('The dynamic config identifier must be null, a non-empty string or a saved model.');
});

it('uses the application override of a message', function () {
    app('translator')->addLines(['exceptions.invalid_identifier' => 'Custom identifier message.'], 'en', 'dynamic-config');

    expect(dynamicConfigMessage(fn () => Config::dynamic('')))->toBe('Custom identifier message.');
});

it('does not replace placeholders inside the values', function () {
    $exception = new UnsupportedValueException('app.:type', 'Closure', 'tenant:key');

    expect($exception->getMessage())->toStartWith('The dynamic config [app.:type] of the [tenant:key] scope cannot store a value of type [Closure]');
});

it('publishes the translations', function (string $tag) {
    expect(ServiceProvider::pathsToPublish(DynamicConfigServiceProvider::class, $tag))
        ->toContain(lang_path('vendor/dynamic-config'));
})->with(['pharaonic', 'laravel-dynamic-config', 'pharaonic-translations', 'dynamic-config-translations']);
