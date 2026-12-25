<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppReleaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_receive_shared_app_release_and_json_endpoint(): void
    {
        $this->seed(DatabaseSeeder::class);
        $guru = User::query()->where('role', 'guru')->firstOrFail();

        $this->actingAs($guru)
            ->get('/guru')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('appRelease.version', config('release.version'))
                ->where('appRelease.title', config('release.title'))
                ->has('appRelease.features', count((array) config('release.features'))));

        $response = $this->actingAs($guru)->getJson('/api/app-release');
        $response
            ->assertOk()
            ->assertJson([
                'version' => config('release.version'),
                'releasedAt' => config('release.released_at'),
                'title' => config('release.title'),
                'summary' => config('release.summary'),
                'features' => config('release.features'),
            ]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        auth()->logout();
        $this->getJson('/api/app-release')->assertUnauthorized();
        $this->postJson('/api/app-release/ack', ['version' => '1.3.3'])->assertUnauthorized();
    }

    public function test_acknowledged_release_persists_across_logout_and_relogin_per_user(): void
    {
        $this->seed(DatabaseSeeder::class);
        $guru = User::query()->where('role', 'guru')->firstOrFail();
        $wali = User::query()->where('role', 'wali_kelas')->firstOrFail();

        $this->actingAs($guru)
            ->postJson('/api/app-release/ack', ['version' => config('release.version')])
            ->assertOk()
            ->assertJson(['seenVersion' => config('release.version')])
            ->assertCookie(\App\Support\AppRelease::ACK_COOKIE_NAME);

        // Logout membersihkan sesi (termasuk Clear-Site-Data storage), tetapi server & user tetap mengingat versi.
        $this->post('/logout')->assertHeader('Clear-Site-Data', '"cache", "storage"');

        // Login kembali sebagai guru yang sama: seenVersion tetap terbaca.
        $this->actingAs($guru)
            ->get('/guru')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('appRelease.version', config('release.version'))
                ->where('appRelease.seenVersion', config('release.version')));

        // Pengguna lain (wali kelas) yang belum klik Perbarui tetap menerima seenVersion null.
        $this->actingAs($wali)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('appRelease.version', config('release.version'))
                ->where('appRelease.seenVersion', null));
    }
}
