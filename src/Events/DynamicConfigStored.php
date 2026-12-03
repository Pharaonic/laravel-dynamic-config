<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\DynamicConfig\Events;

/**
 * A value was stored in a scope by set(). Dispatched once per call, after the
 * outermost transaction of the change commits, also when the value is unchanged
 * (set() always writes the row). Never dispatched for a rolled-back change.
 *
 * The identifier is null for the global scope, and "{morph class}:{key}" for
 * a model scope. Not dispatched inside DynamicConfig::withoutEvents() or when
 * the `events` option is off.
 */
final class DynamicConfigStored
{
    public function __construct(
        public ?string $identifier,
        public string $key,
        public mixed $value,
    ) {
    }
}
