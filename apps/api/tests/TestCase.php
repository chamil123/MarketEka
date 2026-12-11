<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Catalogue\Actions\CatalogueCache;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * With RefreshDatabase, the database is migrated and seeded once per test process, then each
     * test runs in a transaction that is rolled back. The seed is the reference data every
     * environment has (categories, places, Billing's products), so tests see the real catalogue. Staff roles and
     * their grants are inserted by their migration.
     */
    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    protected function setUp(): void
    {
        // Each test has a new cache store: the catalogue version read by an earlier test is not its.
        CatalogueCache::forgetVersion();

        parent::setUp();

        // Back-office pages render their root view without a Vite build.
        $this->withoutVite();
    }
}
