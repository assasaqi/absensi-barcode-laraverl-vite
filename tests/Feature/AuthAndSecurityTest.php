<?php

namespace Tests\Feature;

use App\Models\User;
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
        $loginPage->assertHeader('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');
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
        $piketLogin->assertRedirect('/dashboard');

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

    public function test_kiosk_exit_restricts_roles_and_rate_limits_attempts(): void
    {
        $guru = User::query()->where('role', 'guru')->firstOrFail();

        // Guru tidak berwenang memanggil endpoint keluar Kiosk
        $this->actingAs($guru)
            ->postJson('/kiosk/verify-exit', ['credential' => 'demo1234'])
            ->assertForbidden();

        // Petugas piket dibatasi maksimal 5 percobaan per menit
        $piket = User::query()->where('role', 'piket')->firstOrFail();
        $this->actingAs($piket);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/kiosk/verify-exit', ['credential' => '0000'])
                ->assertStatus(422);
        }

        $this->postJson('/kiosk/verify-exit', ['credential' => '1234'])
            ->assertStatus(429);
    }

    public function test_deactivated_user_session_is_invalidated_without_redirect_loop(): void
    {
        $piket = User::query()->where('role', 'piket')->firstOrFail();
        $this->actingAs($piket);

        $piket->update(['is_active' => false]);

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();

        // Setelah sesi dibersihkan, halaman login dapat dibuka langsung tanpa redirect loop
        $this->get('/login')->assertOk();
    }
}
