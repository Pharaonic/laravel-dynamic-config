<?php

declare(strict_types=1);

return [
    'invalid_model' => 'The dynamic config model [:model] must be saved with a string or integer key.',
    'invalid_identifier' => 'The dynamic config identifier must be null, a non-empty string or a saved model.',
    'invalid_key' => 'The dynamic config key [:key] must be a dot-separated key without empty segments.',
    'unsupported_global_value' => 'The dynamic config [:key] of the global scope cannot store a value of type [:type]; only null, bool, int, finite float, UTF-8 string and arrays of them are supported.',
    'unsupported_value' => 'The dynamic config [:key] of the [:identifier] scope cannot store a value of type [:type]; only null, bool, int, finite float, UTF-8 string and arrays of them are supported.',
];
