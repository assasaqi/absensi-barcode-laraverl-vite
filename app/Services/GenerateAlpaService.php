<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Holiday;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GenerateAlpaService
{
    public function __construct(private readonly TeachingScheduleService $teachingSchedule)
    {
    }

    /**
     * Generate Alpa records for active entities missing attendance on the given date.
     * Uses batch inserts inside a transaction to avoid N+1 inserts on large schools.
     *
     * @return array{date: string, skipped: bool, reason: ?string, createdCount: int}
     */
    public function generateForDate(?string $targetDate = null, ?int $actorId = null): array
    {
        $setting = SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $dateObj = $targetDate
            ? CarbonImmutable::parse($targetDate, $timezone)
            : CarbonImmutable::now($timezone);
        $dateStr = $dateObj->toDateString();

        $holiday = Holiday::query()->whereDate('date', $dateStr)->first();
        if ($holiday) {
            return [
                'date' => $dateStr,
                'skipped' => true,
                'reason' => "Dilewati karena hari libur: {$holiday->name}",
                'createdCount' => 0,
            ];
        }

        $operationalDays = array_map('intval', $setting->operational_days ?? [1, 2, 3, 4, 5]);
        if (! in_array($dateObj->dayOfWeekIso, $operationalDays, true)) {
            return [
                'date' => $dateStr,
                'skipped' => true,
                'reason' => 'Dilewati karena bukan hari operasional sekolah.',
                'createdCount' => 0,
            ];
        }

        try {
            $scheduledTeacherIds = $this->teachingSchedule->scheduledTeacherIds($dateObj);
        } catch (RuntimeException $e) {
            return [
                'date' => $dateStr,
                'skipped' => true,
                'reason' => $e->getMessage(),
                'createdCount' => 0,
            ];
        }

        $createdCount = DB::transaction(function () use ($dateStr, $actorId, $scheduledTeacherIds): int {
            $existingTeachers = Attendance::query()
                ->whereDate('date', $dateStr)
                ->where('attendable_type', 'teacher')
                ->pluck('attendable_id')
                ->all();

            $existingStudents = Attendance::query()
                ->whereDate('date', $dateStr)
                ->where('attendable_type', 'student')
                ->pluck('attendable_id')
                ->all();

            // Guru hanya wajib hadir (dan di-generate Alpa) jika punya jadwal mengajar di hari tersebut.
            $missingTeacherIds = Teacher::query()
                ->where('is_active', true)
                ->whereIn('id', $scheduledTeacherIds)
                ->whereNotIn('id', $existingTeachers)
                ->pluck('id')
                ->all();

            $missingStudentIds = Student::query()
                ->where('is_active', true)
                ->whereNotIn('id', $existingStudents)
                ->pluck('id')
                ->all();

            $nowStr = CarbonImmutable::now()->toDateTimeString();
            $attendanceRows = [];

            foreach ($missingTeacherIds as $teacherId) {
                $attendanceRows[] = [
                    'date' => $dateStr,
                    'attendable_type' => 'teacher',
                    'attendable_id' => $teacherId,
                    'status' => 'alpa',
                    'notes' => 'Generate Alpa otomatis',
                    'recorded_by' => $actorId,
                    'created_at' => $nowStr,
                    'updated_at' => $nowStr,
                ];
            }

            foreach ($missingStudentIds as $studentId) {
                $attendanceRows[] = [
                    'date' => $dateStr,
                    'attendable_type' => 'student',
                    'attendable_id' => $studentId,
                    'status' => 'alpa',
                    'notes' => 'Generate Alpa otomatis',
                    'recorded_by' => $actorId,
                    'created_at' => $nowStr,
                    'updated_at' => $nowStr,
                ];
            }

            if ($attendanceRows === []) {
                return 0;
            }

            foreach (array_chunk($attendanceRows, 500) as $chunk) {
                Attendance::query()->insert($chunk);
            }

            $insertedIds = Attendance::query()
                ->whereDate('date', $dateStr)
                ->where('status', 'alpa')
                ->where(function ($query) use ($missingTeacherIds, $missingStudentIds): void {
                    if ($missingTeacherIds !== []) {
                        $query->orWhere(function ($q) use ($missingTeacherIds): void {
                            $q->where('attendable_type', 'teacher')
                                ->whereIn('attendable_id', $missingTeacherIds);
                        });
                    }
                    if ($missingStudentIds !== []) {
                        $query->orWhere(function ($q) use ($missingStudentIds): void {
                            $q->where('attendable_type', 'student')
                                ->whereIn('attendable_id', $missingStudentIds);
                        });
                    }
                })
                ->pluck('id');

            $newValuesJson = json_encode(['status' => 'alpa'], JSON_THROW_ON_ERROR);
            $logRows = [];
            foreach ($insertedIds as $attendanceId) {
                $logRows[] = [
                    'attendance_id' => $attendanceId,
                    'actor_id' => $actorId,
                    'action' => 'auto_alpa',
                    'old_values' => null,
                    'new_values' => $newValuesJson,
                    'reason' => 'Tutup buku harian tanpa pemindaian atau izin',
                    'created_at' => $nowStr,
                ];
            }

            foreach (array_chunk($logRows, 500) as $chunk) {
                AttendanceLog::query()->insert($chunk);
            }

            return count($attendanceRows);
        });

        return [
            'date' => $dateStr,
            'skipped' => false,
            'reason' => null,
            'createdCount' => $createdCount,
        ];
    }
}
