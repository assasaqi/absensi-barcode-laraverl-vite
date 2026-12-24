<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\AttendanceRule;
use App\Models\Holiday;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeachingSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AttendanceScanService
{
    /**
     * Evaluate and persist a QR scan according to the 10-step attendance state machine.
     *
     * @return array<string, mixed>
     */
    public function processScan(string $rawToken, ?User $actor = null, ?CarbonImmutable $nowOverride = null): array
    {
        $token = trim($rawToken);
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $now = ($nowOverride ?? CarbonImmutable::now($timezone))->setTimezone($timezone);
        $dbNow = $now->setTimezone(config('app.timezone', 'UTC'));
        $today = $now->toDateString();
        $currentTime = $now->format('H:i:s');
        $dayOfWeek = $now->dayOfWeekIso; // 1 (Mon) .. 7 (Sun)

        // Step 1: Identify entity by QR token
        $teacher = Teacher::query()->where('qr_token', $token)->first();
        $student = $teacher ? null : Student::query()->with('schoolClass')->where('qr_token', $token)->first();

        if (! $teacher && ! $student) {
            return $this->errorResult(
                404,
                'INVALID_TOKEN',
                'err',
                'QR Tidak Dikenali',
                'Kartu QR tidak terdaftar di data madrasah.',
                $currentTime
            );
        }

        $entity = $teacher ?? $student;
        $entityType = $teacher ? 'teacher' : 'student';
        $entityRoleLabel = $teacher
            ? $teacher->positionLabel()
            : ('Siswa'.($student->schoolClass?->name ? ' · '.$student->schoolClass->name : ''));

        // Step 2: Verify active status
        if (! $entity->is_active) {
            return $this->errorResult(
                403,
                'INACTIVE_ENTITY',
                'err',
                'Akun Nonaktif',
                'Akun ini nonaktif. Hubungi admin madrasah.',
                $currentTime,
                $entity->name,
                $entityRoleLabel,
                $entityType
            );
        }

        // Step 3: Holiday & operational day & attendance rule check
        $holiday = Holiday::query()->activeOn($today)->first();
        if ($holiday) {
            return $this->errorResult(
                422,
                'HOLIDAY',
                'err',
                'Hari Libur',
                "Madrasah libur: {$holiday->name}.",
                $currentTime,
                $entity->name,
                $entityRoleLabel,
                $entityType
            );
        }

        $operationalDays = array_map('intval', $setting->operational_days ?? [1, 2, 3, 4, 5]);
        if (! in_array($dayOfWeek, $operationalDays, true)) {
            return $this->errorResult(
                422,
                'NON_OPERATIONAL_DAY',
                'err',
                'Bukan Hari Madrasah',
                'Presensi tidak dibuka hari ini.',
                $currentTime,
                $entity->name,
                $entityRoleLabel,
                $entityType
            );
        }

        $rule = AttendanceRule::query()
            ->where('target_type', $entityType)
            ->where('day_of_week', $dayOfWeek)
            ->first()
            ?? AttendanceRule::query()
                ->where('target_type', $entityType)
                ->whereNull('day_of_week')
                ->first();

        if (! $rule) {
            return $this->errorResult(
                422,
                'RULE_NOT_FOUND',
                'err',
                'Jam Presensi Belum Diatur',
                'Jam presensi belum diatur. Hubungi admin madrasah.',
                $currentTime,
                $entity->name,
                $entityRoleLabel,
                $entityType
            );
        }

        // Step 3b: Guru hanya dapat melakukan presensi jika memiliki jadwal mengajar pada hari ini.
        if ($teacher && ! TeachingSchedule::query()
            ->where('teacher_id', $teacher->id)
            ->where('day_of_week', $dayOfWeek)
            ->exists()) {
            return $this->errorResult(
                422,
                'NO_TEACHING_SCHEDULE',
                'warn',
                'Tidak Ada Jadwal Mengajar',
                'Guru ini tidak memiliki jadwal mengajar hari ini. Presensi tidak dapat dicatat.',
                $currentTime,
                $entity->name,
                $entityRoleLabel,
                $entityType
            );
        }

        // Steps 4-10 inside transaction with row-level lock
        return DB::transaction(function () use (
            $entity,
            $entityType,
            $entityRoleLabel,
            $today,
            $now,
            $dbNow,
            $currentTime,
            $rule,
            $setting,
            $actor
        ): array {
            /** @var Attendance|null $existing */
            $existing = Attendance::query()
                ->where('date', $today)
                ->where('attendable_type', $entityType)
                ->where('attendable_id', $entity->id)
                ->lockForUpdate()
                ->first();

            // Step 4: Conflict with Sakit / Izin / Dinas
            if ($existing && in_array($existing->status, ['sakit', 'izin', 'dinas'], true)) {
                return $this->errorResult(
                    409,
                    'STATUS_CONFLICT',
                    'warn',
                    'Sudah Tercatat '.ucfirst($existing->status),
                    'Status kehadiran hari ini sudah diisi. Hubungi admin untuk mengubah.',
                    $currentTime,
                    $entity->name,
                    $entityRoleLabel,
                    $entityType,
                    $existing->status
                );
            }

            // Step 5: Check-in (no record OR alpa override)
            if (! $existing || $existing->status === 'alpa') {
                $checkInStart = $this->normalizeHis($rule->check_in_time);
                if ($currentTime < $checkInStart) {
                    return $this->errorResult(
                        422,
                        'BEFORE_CHECKIN_TIME',
                        'warn',
                        'Belum Waktunya Absen Masuk',
                        "Absen masuk dibuka mulai pukul {$rule->check_in_time}.",
                        $currentTime,
                        $entity->name,
                        $entityRoleLabel,
                        $entityType
                    );
                }

                $cutoffTime = $this->normalizeHis($rule->check_in_cutoff_time);
                if ($currentTime > $cutoffTime) {
                    return $this->errorResult(
                        422,
                        'CUTOFF_EXCEEDED',
                        'err',
                        'Melewati Batas Absen Masuk',
                        "Absen masuk ditutup pukul {$rule->check_in_cutoff_time}.",
                        $currentTime,
                        $entity->name,
                        $entityRoleLabel,
                        $entityType
                    );
                }

                $deadline = $this->addMinutesToTime($rule->check_in_time, $rule->late_tolerance_minutes);
                $newStatus = $currentTime <= $deadline ? 'hadir' : 'terlambat';
                $overrodeAlpa = false;

                if ($existing && $existing->status === 'alpa') {
                    $overrodeAlpa = true;
                    $oldValues = [
                        'status' => $existing->status,
                        'check_in' => $existing->check_in,
                        'notes' => $existing->notes,
                    ];

                    $existing->update([
                        'check_in' => $currentTime,
                        'last_scanned_at' => $dbNow,
                        'status' => $newStatus,
                        'notes' => $existing->notes ?: 'Hadir (menggantikan status Alpa otomatis)',
                        'recorded_by' => $existing->recorded_by ?? $actor?->id,
                        'updated_by' => $actor?->id,
                    ]);

                    AttendanceLog::create([
                        'attendance_id' => $existing->id,
                        'actor_id' => $actor?->id,
                        'action' => 'alpa_override',
                        'old_values' => $oldValues,
                        'new_values' => [
                            'status' => $newStatus,
                            'check_in' => $currentTime,
                        ],
                        'reason' => 'Override otomatis saat pemindaian QR',
                        'created_at' => $dbNow,
                    ]);
                } else {
                    Attendance::create([
                        'date' => $today,
                        'attendable_type' => $entityType,
                        'attendable_id' => $entity->id,
                        'check_in' => $currentTime,
                        'check_out' => null,
                        'last_scanned_at' => $dbNow,
                        'status' => $newStatus,
                        'notes' => null,
                        'recorded_by' => $actor?->id,
                    ]);
                }

                $headline = $newStatus === 'hadir' ? 'Presensi Masuk Berhasil' : 'Presensi Masuk Terlambat';
                $message = $overrodeAlpa
                    ? "Tercatat {$newStatus}, menggantikan status Alpa."
                    : 'Kehadiran berhasil dicatat.';

                return [
                    'ok' => true,
                    'httpStatus' => 200,
                    'code' => 'CHECK_IN_SUCCESS',
                    'tone' => $newStatus === 'terlambat' ? 'warn' : 'ok',
                    'headline' => $headline,
                    'message' => $message,
                    'actionType' => 'check_in',
                    'entityName' => $entity->name,
                    'entityRoleLabel' => $entityRoleLabel,
                    'entityType' => $entityType,
                    'scanTime' => $currentTime,
                    'status' => $newStatus,
                ];
            }

            // Step 6: Cooldown check
            if ($existing->last_scanned_at) {
                $elapsedMinutes = $existing->last_scanned_at->diffInMinutes($dbNow, false);
                $cooldown = max(0, (int) $setting->scan_cooldown_minutes);
                if ($elapsedMinutes < $cooldown) {
                    $remaining = max(1, (int) ceil($cooldown - $elapsedMinutes));

                    return $this->errorResult(
                        429,
                        'COOLDOWN_ACTIVE',
                        'warn',
                        'Tunggu Sebentar',
                        "Baru saja memindai QR. Tunggu {$remaining} menit lagi.",
                        $currentTime,
                        $entity->name,
                        $entityRoleLabel,
                        $entityType,
                        $existing->status
                    );
                }
            }

            // Step 7: Already checked out
            if ($existing->check_out !== null) {
                return $this->errorResult(
                    409,
                    'ALREADY_CHECKED_OUT',
                    'warn',
                    'Sudah Absen Pulang',
                    'Absen pulang sudah tercatat pukul '.substr((string) $existing->check_out, 0, 5).'.',
                    $currentTime,
                    $entity->name,
                    $entityRoleLabel,
                    $entityType,
                    $existing->status
                );
            }

            // Step 8: Before check-out start time
            $checkOutStart = $this->normalizeHis($rule->check_out_start_time);
            if ($currentTime < $checkOutStart) {
                return $this->errorResult(
                    422,
                    'BEFORE_CHECKOUT_TIME',
                    'warn',
                    'Belum Waktunya Pulang',
                    "Absen pulang dibuka mulai pukul {$rule->check_out_start_time}.",
                    $currentTime,
                    $entity->name,
                    $entityRoleLabel,
                    $entityType,
                    $existing->status
                );
            }

            // Step 9: Record check-out
            $existing->update([
                'check_out' => $currentTime,
                'last_scanned_at' => $dbNow,
                'updated_by' => $actor?->id,
            ]);

            return [
                'ok' => true,
                'httpStatus' => 200,
                'code' => 'CHECK_OUT_SUCCESS',
                'tone' => 'info',
                'headline' => 'Presensi Pulang Berhasil',
                'message' => 'Absen pulang berhasil dicatat.',
                'actionType' => 'check_out',
                'entityName' => $entity->name,
                'entityRoleLabel' => $entityRoleLabel,
                'entityType' => $entityType,
                'scanTime' => $currentTime,
                'status' => $existing->status,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function errorResult(
        int $httpStatus,
        string $code,
        string $tone,
        string $headline,
        string $message,
        string $scanTime,
        ?string $entityName = null,
        ?string $entityRoleLabel = null,
        ?string $entityType = null,
        ?string $status = null,
    ): array {
        return array_filter([
            'ok' => false,
            'httpStatus' => $httpStatus,
            'code' => $code,
            'tone' => $tone,
            'headline' => $headline,
            'message' => $message,
            'scanTime' => $scanTime,
            'entityName' => $entityName,
            'entityRoleLabel' => $entityRoleLabel,
            'entityType' => $entityType,
            'status' => $status,
        ], fn ($value) => $value !== null);
    }

    private function normalizeHis(string $hhmm): string
    {
        $parts = explode(':', trim($hhmm));
        $h = str_pad($parts[0] ?? '00', 2, '0', STR_PAD_LEFT);
        $m = str_pad($parts[1] ?? '00', 2, '0', STR_PAD_LEFT);
        $s = str_pad($parts[2] ?? '00', 2, '0', STR_PAD_LEFT);

        return "{$h}:{$m}:{$s}";
    }

    private function addMinutesToTime(string $hhmm, int $minutesToAdd): string
    {
        $parts = explode(':', trim($hhmm));
        $totalMinutes = ((int) ($parts[0] ?? 0) * 60) + (int) ($parts[1] ?? 0) + $minutesToAdd;
        $h = str_pad((string) intdiv($totalMinutes, 60), 2, '0', STR_PAD_LEFT);
        $m = str_pad((string) ($totalMinutes % 60), 2, '0', STR_PAD_LEFT);

        return "{$h}:{$m}:59";
    }
}
