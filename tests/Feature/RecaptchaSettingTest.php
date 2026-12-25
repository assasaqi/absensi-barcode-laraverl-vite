<?php

namespace Tests\Feature;

use App\Models\SchoolSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RecaptchaSettingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
    }

    public function test_admin_can_configure_google_recaptcha_and_secret_is_never_leaked_on_login(): void
    {
        $this->actingAs($this->admin)
            ->get('/settings/school')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SettingsPage')
                ->where('initialTab', 'school')
                ->where('recaptchaConfig.enabled', false)
                ->where('recaptchaConfig.siteKey', '')
                ->where('recaptchaConfig.secretKey', ''));

        // Enabling without keys must fail validation
        $this->actingAs($this->admin)
            ->put('/settings/school', [
                'section' => 'recaptcha',
                'recaptcha_enabled' => true,
                'recaptcha_site_key' => '',
                'recaptcha_secret_key' => '',
            ])
            ->assertSessionHasErrors(['recaptcha_site_key', 'recaptcha_secret_key']);

        // Save valid site key & secret key
        $this->actingAs($this->admin)
            ->put('/settings/school', [
                'section' => 'recaptcha',
                'recaptcha_enabled' => true,
                'recaptcha_site_key' => '6LfIfIAuAAAAADGW3TP02xtGZKbuv-u2tZlhVpTs',
                'recaptcha_secret_key' => '6LfIfIAuAAAAAORwkMqHMxNprLpxx69v8nhk-Mmi',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $setting = SchoolSetting::current()->fresh();
        $this->assertTrue($setting->isRecaptchaActive());
        $this->assertSame('6LfIfIAuAAAAADGW3TP02xtGZKbuv-u2tZlhVpTs', $setting->recaptcha_site_key);
        $this->assertSame('6LfIfIAuAAAAAORwkMqHMxNprLpxx69v8nhk-Mmi', $setting->recaptcha_secret_key);

        // Non-admin cannot open security settings
        $guru = User::query()->where('role', 'guru')->firstOrFail();
        $this->actingAs($guru)->get('/settings/security')->assertForbidden();

        // Guest login page only gets public siteKey and never secretKey
        auth()->logout();
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('LoginPage')
                ->where('schoolSetting.recaptchaEnabled', true)
                ->where('schoolSetting.recaptchaSiteKey', '6LfIfIAuAAAAADGW3TP02xtGZKbuv-u2tZlhVpTs')
                ->missing('schoolSetting.recaptchaSecretKey')
                ->missing('recaptchaConfig'));
    }

    public function test_login_requires_valid_google_recaptcha_token_when_enabled(): void
    {
        $setting = SchoolSetting::current();
        $setting->update([
            'recaptcha_enabled' => true,
            'recaptcha_site_key' => 'site-key-123',
            'recaptcha_secret_key' => 'secret-key-456',
        ]);

        // Missing token rejected
        $this->post('/login', [
            'username' => $this->admin->username,
            'password' => 'demo1234',
        ])->assertSessionHasErrors('recaptcha_token');
        $this->assertGuest();

        // Invalid vs valid token verified by Google siteverify
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => function (\Illuminate\Http\Client\Request $request) {
                return Http::response([
                    'success' => $request['response'] === 'valid-token'
                        && $request['secret'] === 'secret-key-456',
                ], 200);
            },
        ]);

        $this->post('/login', [
            'username' => $this->admin->username,
            'password' => 'demo1234',
            'recaptcha_token' => 'bad-token',
        ])->assertSessionHasErrors('recaptcha_token');
        $this->assertGuest();

        $this->post('/login', [
            'username' => $this->admin->username,
            'password' => 'demo1234',
            'recaptcha_token' => 'valid-token',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->admin);
    }
}
