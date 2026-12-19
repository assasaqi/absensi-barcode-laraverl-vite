<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
