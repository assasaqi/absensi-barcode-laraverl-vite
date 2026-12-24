<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class AttendanceRule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'target_type',
        'day_of_week',
        'check_in_time',
        'late_tolerance_minutes',
        'check_in_cutoff_time',
        'check_out_start_time',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'late_tolerance_minutes' => 'integer',
        ];
    }

    public static function resolveFor(string $targetType, int $dayOfWeekIso): ?self
    {
        return self::query()
            ->where('target_type', $targetType)
            ->where('day_of_week', $dayOfWeekIso)
            ->first()
            ?? self::query()
                ->where('target_type', $targetType)
                ->whereNull('day_of_week')
                ->first();
    }

    public static function normalizeTimeHis(string $time): string
    {
        $trimmed = trim($time);

        return strlen($trimmed) === 5 ? "{$trimmed}:00" : $trimmed;
    }

    public static function isActionWindowLocked(
        string $date,
        string $targetType,
        ?SchoolSetting $setting = null,
        ?CarbonImmutable $nowOverride = null,
    ): bool {
        $setting ??= SchoolSetting::current();
        $timezone = $setting->timezone ?: 'Asia/Jakarta';
        $now = ($nowOverride ?? CarbonImmutable::now($timezone))->setTimezone($timezone);
        $today = $now->toDateString();

        if ($date < $today) {
            return true;
        }

        if ($date > $today) {
            return false;
        }

        $dateObj = CarbonImmutable::parse($date, $timezone);
        $rule = self::resolveFor($targetType, $dateObj->dayOfWeekIso);
        if (! $rule) {
            return false;
        }

        $checkOutStartTime = self::normalizeTimeHis($rule->check_out_start_time);

        return $now->format('H:i:s') >= $checkOutStartTime;
    }
}
