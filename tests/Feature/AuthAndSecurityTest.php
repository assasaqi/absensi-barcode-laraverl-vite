<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_is_redirected_to_login_and_receives_security_headers(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');

        $loginPage = $this->get('/login');
        $loginPage->assertOk();
        $loginPage->assertHeader('X-Frame-Options', 'DENY');
        $loginPage->assertHeader('X-Content-Type-Options', 'nosniff');
        $loginPage->assertHeader('Permissions-Policy', 'camera=(self), geolocation=(), microphone=()');
        $this->assertStringContainsString("default-src 'self'", (string) $loginPage->headers->get('Content-Security-Policy'));
    }

    public function test_role_based_login_redirects_and_logout_clears_site_data(): void
    {
        $adminLogin = $this->post('/login', [
            'username' => '50202062186002',
            'password' => 'demo1234',
        ]);
        $adminLogin->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $logout = $this->post('/logout');
        $logout->assertRedirect('/login');
        $logout->assertHeader('Clear-Site-Data', '"cache", "storage"');
        $this->assertGuest();

        $piketLogin = $this->post('/login', [
            'username' => 'piket',
            'password' => 'demo1234',
        ]);
        $piketLogin->assertRedirect('/kiosk');

        $this->post('/logout');

        $guruLogin = $this->post('/login', [
            'username' => '199002082018012007',
            'password' => 'demo1234',
        ]);
        $guruLogin->assertRedirect('/guru');
    }

    public function test_kiosk_exit_verification_accepts_pin_or_password_and_rejects_invalid(): void
    {
        $this->post('/login', [
            'username' => 'piket',
            'password' => 'demo1234',
        ]);

        $this->postJson('/kiosk/verify-exit', ['credential' => '9999'])
            ->assertStatus(422)
            ->assertJson(['ok' => false]);

        $this->postJson('/kiosk/verify-exit', ['credential' => '1234'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->postJson('/kiosk/verify-exit', ['credential' => 'demo1234'])
            ->assertOk()
            ->assertJson(['ok' => true]);
    }
}
