<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\AttendanceRule;
use App\Models\CalendarEvent;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;

class AttendanceSerializer
{
    /** @return array<string, mixed> */
    public static function academicYear(AcademicYear $year): array
    {
        return [
            'id' => (int) $year->id,
            'name' => $year->name,
            'semester' => $year->semester,
            'startDate' => $year->start_date?->format('Y-m-d') ?? '',
            'endDate' => $year->end_date?->format('Y-m-d') ?? '',
            'isActive' => (bool) $year->is_active,
        ];
    }

    /** @return array<string, mixed> */
    public static function classroom(SchoolClass $classroom): array
    {
        return [
            'id' => (int) $classroom->id,
            'academicYearId' => (int) $classroom->academic_year_id,
            'name' => $classroom->name,
            'level' => $classroom->level,
            'homeroomTeacherId' => $classroom->homeroom_teacher_id ? (int) $classroom->homeroom_teacher_id : null,
            'homeroomTeacherName' => $classroom->relationLoaded('homeroomTeacher')
                ? $classroom->homeroomTeacher?->name
                : null,
            'homeroomTeacherNip' => $classroom->relationLoaded('homeroomTeacher')
                ? ($classroom->homeroomTeacher?->nip ?: null)
                : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function teacher(
        Teacher $teacher,
        bool $includeQrToken = true,
        bool $includeAccount = false,
        bool $includeContact = true,
    ): array {
        $data = [
            'id' => (int) $teacher->id,
            'nip' => $teacher->nip ?? '',
            'nuptk' => $includeContact ? ($teacher->nuptk ?? '') : '',
            'name' => $teacher->name,
            'position' => $teacher->positionLabel(),
            'additionalTasks' => $teacher->additionalTaskLabels(),
            'phone' => $includeContact ? ($teacher->phone ?? '') : '',
            'qrToken' => $includeQrToken ? $teacher->qr_token : '',
            'isActive' => (bool) $teacher->is_active,
        ];

        if ($includeAccount) {
            $account = $teacher->relationLoaded('user') ? $teacher->user : null;
            $data['account'] = $account ? [
                'userId' => (int) $account->id,
                'username' => $account->username,
                'role' => $account->role,
                'hasKioskPin' => (bool) $account->kiosk_pin_hash,
                'isActive' => (bool) $account->is_active,
            ] : null;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function student(
        Student $student,
        bool $includeQrToken = true,
        bool $includeContact = true,
    ): array {
        return [
            'id' => (int) $student->id,
            'nisn' => $student->nisn ?? '',
            'nis' => $includeContact ? ($student->nis ?? '') : '',
            'name' => $student->name,
            'gender' => $student->gender,
            'classId' => (int) $student->class_id,
            'parentPhone' => $includeContact ? ($student->parent_phone ?? '') : '',
            'qrToken' => $includeQrToken ? $student->qr_token : '',
            'isActive' => (bool) $student->is_active,
        ];
    }

    /** @return array<string, mixed> */
    public static function user(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->role,
            'teacherId' => $user->teacher_id ? (int) $user->teacher_id : null,
            'hasKioskPin' => (bool) $user->kiosk_pin_hash,
            'isActive' => (bool) $user->is_active,
        ];
    }

    /** @return array<string, mixed> */
    public static function rule(AttendanceRule $rule): array
    {
        return [
            'id' => (int) $rule->id,
            'targetType' => $rule->target_type,
            'dayOfWeek' => $rule->day_of_week !== null ? (int) $rule->day_of_week : null,
            'checkInTime' => $rule->check_in_time,
            'lateToleranceMinutes' => (int) $rule->late_tolerance_minutes,
            'checkInCutoffTime' => $rule->check_in_cutoff_time,
            'checkOutStartTime' => $rule->check_out_start_time,
        ];
    }

    /** @return array<string, mixed> */
    public static function holiday(Holiday $holiday): array
    {
        return [
            'id' => (int) $holiday->id,
            'date' => $holiday->date?->format('Y-m-d') ?? '',
            'endDate' => $holiday->end_date?->format('Y-m-d') ?? $holiday->date?->format('Y-m-d') ?? '',
            'name' => $holiday->name,
            'description' => $holiday->description ?? '',
            'isNational' => (bool) $holiday->is_national,
        ];
    }

    /** @return array<string, mixed> */
    public static function calendarEvent(CalendarEvent $event): array
    {
        return [
            'id' => (int) $event->id,
            'startDate' => $event->start_date?->format('Y-m-d') ?? '',
            'endDate' => $event->end_date?->format('Y-m-d') ?? $event->start_date?->format('Y-m-d') ?? '',
            'title' => $event->title,
            'category' => $event->category,
            'description' => $event->description ?? '',
            'source' => $event->source ?? '',
            'academicYear' => $event->academic_year ?? '',
        ];
    }

    /**
     * Compact payload for list, polling, and report screens that only need
     * the attendance value itself (without audit/scanner metadata).
     *
     * @return array<string, mixed>
     */
    public static function attendanceSummary(Attendance $attendance): array
    {
        return [
            'id' => (int) $attendance->id,
            'date' => $attendance->date?->format('Y-m-d') ?? '',
            'attendableType' => $attendance->attendable_type,
            'attendableId' => (int) $attendance->attendable_id,
            'checkIn' => $attendance->check_in,
            'checkOut' => $attendance->check_out,
            'status' => $attendance->status,
            'notes' => $attendance->notes ?? '',
        ];
    }

    /** @return array<string, mixed> */
    public static function attendance(Attendance $attendance): array
    {
        return [
            'id' => (int) $attendance->id,
            'date' => $attendance->date?->format('Y-m-d') ?? '',
            'attendableType' => $attendance->attendable_type,
            'attendableId' => (int) $attendance->attendable_id,
            'checkIn' => $attendance->check_in,
            'checkOut' => $attendance->check_out,
            'lastScannedAt' => $attendance->last_scanned_at?->toIso8601String(),
            'status' => $attendance->status,
            'notes' => $attendance->notes ?? '',
            'recordedBy' => $attendance->recorded_by ? (int) $attendance->recorded_by : null,
            'updatedBy' => $attendance->updated_by ? (int) $attendance->updated_by : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function log(AttendanceLog $log): array
    {
        return [
            'id' => (int) $log->id,
            'attendanceId' => (int) $log->attendance_id,
            'actorId' => $log->actor_id ? (int) $log->actor_id : null,
            'actorName' => $log->actor?->name ?? 'Sistem Otomatis',
            'action' => $log->action,
            'oldValues' => $log->old_values,
            'newValues' => $log->new_values,
            'reason' => $log->reason ?? '',
            'createdAt' => $log->created_at?->toIso8601String() ?? '',
        ];
    }
}
