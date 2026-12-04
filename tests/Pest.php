<?php

declare(strict_types=1);

use Pharaonic\Laravel\DynamicConfig\Tests\RefreshDatabaseTestCase;
use Pharaonic\Laravel\DynamicConfig\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');
uses(RefreshDatabaseTestCase::class)->in('RefreshDatabase');
