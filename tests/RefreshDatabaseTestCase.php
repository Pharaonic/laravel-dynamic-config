<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\DynamicConfig\Tests;

/**
 * A test that runs like an application's test with RefreshDatabase: inside a
 * transaction that is opened without Laravel's transaction events and never
 * committed.
 */
abstract class RefreshDatabaseTestCase extends TestCase
{
    /**
     * The tables are migrated before the test transaction opens, as an
     * application's are, then RefreshDatabase opens it.
     */
    public function refreshDatabase(): void
    {
        parent::refreshDatabase();

        $this->beginDatabaseTransaction();
    }
}
