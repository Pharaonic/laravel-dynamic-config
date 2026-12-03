<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\DynamicConfig\Exceptions;

use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;

/**
 * Thrown when a value cannot be stored as dynamic config. The message names
 * the key, the identifier and the type, never the value itself, in the
 * application's current locale.
 */
final class UnsupportedValueException extends InvalidArgumentException
{
    public function __construct(string $key, string $type, ?string $identifier)
    {
        $message = Lang::get($identifier === null
            ? 'dynamic-config::exceptions.unsupported_global_value'
            : 'dynamic-config::exceptions.unsupported_value');

        // strtr() puts the values in one pass, so a placeholder inside a value
        // is never replaced again.
        parent::__construct(strtr(is_string($message) ? $message : 'dynamic-config::exceptions.unsupported_value', [
            ':key' => $key,
            ':identifier' => (string) $identifier,
            ':type' => $type,
        ]));
    }
}
