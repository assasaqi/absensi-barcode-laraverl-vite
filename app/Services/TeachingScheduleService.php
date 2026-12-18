<?php

namespace App\Services;

use App\Models\TeachingSchedule;
use Carbon\CarbonImmutable;

class TeachingScheduleService
{
    /**
     * Ambil ID guru lokal aktif yang memiliki jadwal mengajar pada hari dari tanggal tersebut.
     *
     * @return list<int>
     */
    public function scheduledTeacherIds(CarbonImmutable $date): array
    {
        return TeachingSchedule::query()
            ->where('day_of_week', $date->dayOfWeekIso)
            ->whereHas('teacher', fn ($query) => $query->where('is_active', true))
            ->distinct()
            ->pluck('teacher_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }
}
