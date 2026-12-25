<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QrCardImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_download_teacher_qr_card_as_jpg(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $teacher = Teacher::query()->where('is_active', true)->orderBy('name')->firstOrFail();

        $response = $this->actingAs($admin)->get("/teachers/{$teacher->id}/qr-card.jpg");

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/jpeg');
        $disposition = strtolower((string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('.jpg', $disposition);

        $content = (string) $response->getContent();
        $this->assertStringStartsWith("\xFF\xD8\xFF", $content);

        $info = getimagesizefromstring($content);
        $this->assertIsArray($info);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertGreaterThan(800, $info[0]);
        $this->assertGreaterThan(500, $info[1]);
    }

    public function test_admin_can_download_student_qr_card_as_jpg(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $student = Student::query()->where('is_active', true)->orderBy('name')->firstOrFail();

        $response = $this->actingAs($admin)->get("/students/{$student->id}/qr-card.jpg");

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/jpeg');
        $disposition = strtolower((string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('kartu-qr-siswa-', $disposition);
        $this->assertStringContainsString('.jpg', $disposition);

        $content = (string) $response->getContent();
        $this->assertStringStartsWith("\xFF\xD8\xFF", $content);

        $info = getimagesizefromstring($content);
        $this->assertIsArray($info);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
    }

    public function test_teacher_qr_card_jpg_is_forbidden_for_non_admin_roles(): void
    {
        $teacher = Teacher::query()->where('is_active', true)->firstOrFail();
        $student = Student::query()->where('is_active', true)->firstOrFail();
        $piket = User::query()->where('role', 'piket')->firstOrFail();
        $wali = User::query()->where('role', 'wali_kelas')->firstOrFail();

        $this->actingAs($piket)->get("/teachers/{$teacher->id}/qr-card.jpg")->assertForbidden();
        $this->actingAs($piket)->get("/students/{$student->id}/qr-card.jpg")->assertForbidden();
        $this->actingAs($wali)->get("/teachers/{$teacher->id}/qr-card.jpg")->assertForbidden();
        $this->actingAs($wali)->get("/students/{$student->id}/qr-card.jpg")->assertForbidden();
    }

    public function test_guru_can_view_and_download_own_qr_card_as_jpg_and_png(): void
    {
        $guru = User::query()->where('role', 'guru')->firstOrFail();
        $teacher = Teacher::query()->findOrFail($guru->teacher_id);

        $this->actingAs($guru)
            ->get('/kartu-qr-saya')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('GuruCardPage')
                ->where('teacher.id', $teacher->id)
                ->where('teacher.name', $teacher->name)
                ->where('teacher.qrToken', ''));

        $jpg = $this->actingAs($guru)->get('/kartu-qr-saya/jpg?download=1');
        $jpg->assertOk();
        $jpg->assertHeader('Content-Type', 'image/jpeg');
        $jpgDisposition = strtolower((string) $jpg->headers->get('Content-Disposition'));
        $this->assertStringContainsString('attachment', $jpgDisposition);
        $this->assertStringContainsString('kartu-qr-guru-', $jpgDisposition);
        $this->assertStringContainsString('.jpg', $jpgDisposition);
        $jpgContent = (string) $jpg->getContent();
        $this->assertStringStartsWith("\xFF\xD8\xFF", $jpgContent);
        $jpgInfo = getimagesizefromstring($jpgContent);
        $this->assertIsArray($jpgInfo);
        $this->assertSame(IMAGETYPE_JPEG, $jpgInfo[2]);
        $this->assertGreaterThan(800, $jpgInfo[0]);
        $this->assertGreaterThan(500, $jpgInfo[1]);

        $png = $this->actingAs($guru)->get('/kartu-qr-saya/png?download=1');
        $png->assertOk();
        $png->assertHeader('Content-Type', 'image/png');
        $pngDisposition = strtolower((string) $png->headers->get('Content-Disposition'));
        $this->assertStringContainsString('attachment', $pngDisposition);
        $this->assertStringContainsString('kartu-qr-guru-', $pngDisposition);
        $this->assertStringContainsString('.png', $pngDisposition);
        $pngContent = (string) $png->getContent();
        $this->assertStringStartsWith("\x89PNG\r\n\x1A\n", $pngContent);
        $pngInfo = getimagesizefromstring($pngContent);
        $this->assertIsArray($pngInfo);
        $this->assertSame(IMAGETYPE_PNG, $pngInfo[2]);
        $this->assertGreaterThan(800, $pngInfo[0]);
        $this->assertGreaterThan(500, $pngInfo[1]);

        $inline = $this->actingAs($guru)->get('/kartu-qr-saya/png');
        $inline->assertOk();
        $inline->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('inline', strtolower((string) $inline->headers->get('Content-Disposition')));

        $this->actingAs($guru)->get('/kartu-qr-saya/gif')->assertNotFound();
    }

    public function test_my_qr_card_is_scoped_to_own_teacher_and_restricted_by_role(): void
    {
        $guru = User::query()->where('role', 'guru')->firstOrFail();
        $otherTeacher = Teacher::query()->where('id', '!=', $guru->teacher_id)->firstOrFail();

        $html = (string) $this->actingAs($guru)->get('/kartu-qr-saya')->assertOk()->getContent();
        $this->assertStringNotContainsString('TCH-', $html);
        $this->assertStringNotContainsString($otherTeacher->name, $html);
        $this->assertStringNotContainsString($otherTeacher->qr_token, $html);

        $wali = User::query()->where('role', 'wali_kelas')->firstOrFail();
        $this->actingAs($wali)
            ->get('/kartu-qr-saya')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('GuruCardPage')
                ->where('teacher.id', $wali->teacher_id));
        $this->actingAs($wali)->get('/kartu-qr-saya/jpg')->assertOk();

        $piket = User::query()->where('role', 'piket')->firstOrFail();
        $admin = User::query()->where('role', 'admin')->firstOrFail();

        $this->actingAs($piket)->get('/kartu-qr-saya')->assertForbidden();
        $this->actingAs($piket)->get('/kartu-qr-saya/png')->assertForbidden();
        $this->actingAs($admin)->get('/kartu-qr-saya')->assertForbidden();
        $this->actingAs($admin)->get('/kartu-qr-saya/jpg')->assertForbidden();

        $unlinked = User::create([
            'name' => 'Guru Tanpa Data',
            'username' => 'guru-tanpa-data-'.uniqid(),
            'password' => Hash::make('demo1234'),
            'role' => 'guru',
            'teacher_id' => null,
            'is_active' => true,
        ]);

        $this->actingAs($unlinked)->get('/kartu-qr-saya')->assertForbidden();
        $this->actingAs($unlinked)->get('/kartu-qr-saya/png')->assertForbidden();
    }
}
