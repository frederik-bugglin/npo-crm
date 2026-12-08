<?php

namespace Tests;

use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The current organisation is static and would otherwise leak from one test into the next.
        Organisation::setzeAktuelle(null);
        // Feature tests check data and responses, not the built frontend.
        $this->withoutVite();
    }

    /** A user of a separate organisation, independent of who is logged in. */
    protected function fremderBenutzer(): User
    {
        return User::factory()->create(['organisation_id' => Organisation::factory()]);
    }
}
