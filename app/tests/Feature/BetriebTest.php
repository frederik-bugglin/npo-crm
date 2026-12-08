<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BetriebTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_cron_url_runs_the_scheduled_tasks_only_with_the_right_token(): void
    {
        config(['app.cron_token' => 'geheim-1234567890']);

        $this->get('/cron/falsch')->assertNotFound();
        $this->assertNull(Cache::get('versand:letzter_lauf'));

        $this->get('/cron/geheim-1234567890')->assertOk();
        $this->assertNotNull(Cache::get('versand:letzter_lauf'));
    }

    public function test_the_cron_url_is_off_without_a_token(): void
    {
        config(['app.cron_token' => '']);

        $this->get('/cron/')->assertNotFound();
        $this->get('/cron/x')->assertNotFound();
    }

    public function test_the_version_comes_from_the_version_file(): void
    {
        $this->assertSame(trim(file_get_contents(base_path('VERSION'))), config('app.version'));
    }
}
