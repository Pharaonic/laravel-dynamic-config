<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\DynamicConfig\Events;

/**
 * A stored key was deleted from a scope by forget(). Dispatched after the
 * outermost transaction of the change commits, and only when a row was
 * deleted: forgetting a key that is not stored dispatches nothing.
 *
 * The identifier is null for the global scope, and "{morph class}:{key}" for
 * a model scope. Not dispatched inside DynamicConfig::withoutEvents() or when
 * the `events` option is off.
 */
final class DynamicConfigForgotten
{
    public function __construct(
        public ?string $identifier,
        public string $key,
    ) {
    }
}
