<?php

declare(strict_types=1);

namespace Tests;

use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;

/** Tables are made by the owner login. Tests run with the website's limited login. */
abstract class DatabaseTestCase extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return ['--database' => 'owner', '--drop-views' => true];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function context(): CompanyContext
    {
        return app(CompanyContext::class);
    }
}
