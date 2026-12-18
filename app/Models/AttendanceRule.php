<?php

namespace App\Models;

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
}
