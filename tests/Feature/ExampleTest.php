<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_renders_dashboard_for_guest_without_exposing_qr_tokens(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->get('/');

        $response->assertOk();
        $this->assertStringContainsString('DashboardPage', (string) $response->getContent());
        $this->assertStringNotContainsString('TCH-', (string) $response->getContent());
        $this->assertStringNotContainsString('STD-', (string) $response->getContent());
    }
}
