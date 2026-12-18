<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\GenerateAlpaService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AttendanceActionController extends Controller
{
    public function storeManual(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $today = CarbonImmutable::now($setting->timezone ?: 'Asia/Jakarta')->toDateString();

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'attendable_type' => ['required', Rule::in(['teacher', 'student'])],
            'attendable_id' => ['required', 'integer'],
            'status' => ['required', Rule::in(['sakit', 'izin', 'dinas', 'alpa'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($user->role === 'wali_kelas') {
            if ($validated['attendable_type'] !== 'student') {
                abort(403, 'Wali kelas hanya dapat menginput absensi siswa perwaliannya.');
            }
            if (! in_array($validated['status'], ['sakit', 'izin'], true)) {
                abort(403, 'Wali kelas hanya berwenang menginput status Sakit atau Izin.');
            }
        }

        if ($user->role === 'piket' && $validated['date'] !== $today) {
            abort(403, 'Petugas piket hanya dapat menginput ketidakhadiran untuk hari berjalan.');
        }

        if ($validated['status'] === 'dinas' && $validated['attendable_type'] !== 'teacher') {
            return back()->withErrors([
                'status' => 'Status Dinas Luar hanya berlaku untuk Guru.',
            ]);
        }

        if ($validated['attendable_type'] === 'teacher') {
            $entity = Teacher::query()->findOrFail($validated['attendable_id']);
        } else {
            $entity = Student::query()->findOrFail($validated['attendable_id']);
            if ($user->role === 'wali_kelas') {
                $allowedClassIds = $user->activeHomeroomClassIds();
                if (! in_array((int) $entity->class_id, $allowedClassIds, true)) {
                    abort(403, 'Siswa bukan anggota kelas perwalian Anda pada tahun ajaran aktif.');
                }
            }
        }

        if (! $entity->is_active) {
            return back()->with('error', "{$entity->name} berstatus nonaktif.");
        }

        if (in_array($validated['status'], ['sakit', 'izin', 'dinas'], true) && trim((string) ($validated['notes'] ?? '')) === '') {
            return back()->withErrors([
                'notes' => 'Catatan wajib diisi untuk status Sakit, Izin, atau Dinas Luar.',
            ]);
        }

        $existing = Attendance::query()
            ->whereDate('date', $validated['date'])
            ->where('attendable_type', $validated['attendable_type'])
            ->where('attendable_id', $validated['attendable_id'])
            ->first();

        if ($existing) {
            return back()->with('error', "{$entity->name} sudah memiliki catatan absensi ({$existing->status}) pada tanggal {$validated['date']}. Gunakan koreksi admin jika ingin mengubah.");
        }

        DB::transaction(function () use ($validated, $user): void {
            $attendance = Attendance::create([
                'date' => $validated['date'],
                'attendable_type' => $validated['attendable_type'],
                'attendable_id' => $validated['attendable_id'],
                'status' => $validated['status'],
                'notes' => $validated['notes'] ?? null,
                'recorded_by' => $user->id,
            ]);

            AttendanceLog::create([
                'attendance_id' => $attendance->id,
                'actor_id' => $user->id,
                'action' => 'manual_create',
                'old_values' => null,
                'new_values' => [
                    'status' => $validated['status'],
                    'notes' => $validated['notes'] ?? null,
                ],
                'reason' => ($validated['reason'] ?? null) ?: 'Input ketidakhadiran manual',
                'created_at' => CarbonImmutable::now(),
            ]);
        });

        return back()->with('success', "Status {$validated['status']} untuk {$entity->name} berhasil disimpan.");
    }

    public function updateCorrection(Request $request, Attendance $attendance): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'status' => ['required', Rule::in(['hadir', 'terlambat', 'sakit', 'izin', 'dinas', 'alpa'])],
            'check_in' => ['nullable', 'string', 'max:8'],
            'check_out' => ['nullable', 'string', 'max:8'],
            'notes' => [
                'nullable',
                'string',
                'max:500',
                Rule::requiredIf(fn () => in_array($request->input('status'), ['sakit', 'izin', 'dinas'], true)),
            ],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'Alasan koreksi wajib diisi untuk jejak audit.',
            'notes.required' => 'Catatan wajib diisi untuk status Sakit, Izin, atau Dinas Luar.',
        ]);

        if ($validated['status'] === 'dinas' && $attendance->attendable_type !== 'teacher') {
            return back()->withErrors([
                'status' => 'Status Dinas Luar hanya berlaku untuk Guru.',
            ]);
        }

        DB::transaction(function () use ($attendance, $validated, $user): void {
            $oldValues = [
                'status' => $attendance->status,
                'checkIn' => $attendance->check_in,
                'checkOut' => $attendance->check_out,
                'notes' => $attendance->notes,
            ];

            $attendance->update([
                'status' => $validated['status'],
                'check_in' => $validated['check_in'] ?: null,
                'check_out' => $validated['check_out'] ?: null,
                'notes' => $validated['notes'] ?? null,
                'updated_by' => $user->id,
            ]);

            AttendanceLog::create([
                'attendance_id' => $attendance->id,
                'actor_id' => $user->id,
                'action' => 'admin_correction',
                'old_values' => $oldValues,
                'new_values' => [
                    'status' => $attendance->status,
                    'checkIn' => $attendance->check_in,
                    'checkOut' => $attendance->check_out,
                    'notes' => $attendance->notes,
                ],
                'reason' => $validated['reason'],
                'created_at' => CarbonImmutable::now(),
            ]);
        });

        return back()->with('success', 'Koreksi data kehadiran berhasil disimpan dan dicatat ke Audit Log.');
    }

    public function updateNotes(Request $request, Attendance $attendance): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'notes.max' => 'Catatan maksimal 500 karakter.',
        ]);

        $notes = trim((string) ($validated['notes'] ?? ''));

        if (in_array($attendance->status, ['sakit', 'izin', 'dinas'], true) && $notes === '') {
            $statusLabel = match ($attendance->status) {
                'sakit' => 'Sakit',
                'izin' => 'Izin',
                'dinas' => 'Dinas Luar',
                default => ucfirst($attendance->status),
            };

            return back()->withErrors([
                'notes' => "Catatan wajib diisi untuk status {$statusLabel}.",
            ]);
        }

        if ($notes === ($attendance->notes ?? '')) {
            return back();
        }

        DB::transaction(function () use ($attendance, $notes, $user): void {
            $oldNotes = $attendance->notes;

            $attendance->update([
                'notes' => $notes !== '' ? $notes : null,
                'updated_by' => $user->id,
            ]);

            AttendanceLog::create([
                'attendance_id' => $attendance->id,
                'actor_id' => $user->id,
                'action' => 'admin_correction',
                'old_values' => ['notes' => $oldNotes],
                'new_values' => ['notes' => $notes !== '' ? $notes : null],
                'reason' => 'Edit catatan kehadiran',
                'created_at' => CarbonImmutable::now(),
            ]);
        });

        return back()->with('success', 'Catatan kehadiran berhasil disimpan.');
    }

    public function generateAbsent(Request $request, GenerateAlpaService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $setting = SchoolSetting::current();
        $today = CarbonImmutable::now($setting->timezone ?: 'Asia/Jakarta')->toDateString();

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $targetDate = $validated['date'] ?? $today;
        if ($user->role === 'piket' && $targetDate !== $today) {
            abort(403, 'Petugas piket hanya dapat menutup buku harian untuk tanggal hari ini.');
        }

        $result = $service->generateForDate($targetDate, $user->id);

        if ($result['skipped']) {
            return back()->with('warning', "[{$result['date']}] {$result['reason']}");
        }

        return back()->with('success', "Berhasil menandai {$result['createdCount']} personel tanpa catatan sebagai Alpa pada {$result['date']}.");
    }
}
