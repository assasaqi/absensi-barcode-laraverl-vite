<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'npsn',
        'address',
        'logo_path',
        'principal_name',
        'principal_nip',
        'timezone',
        'operational_days',
        'scan_cooldown_minutes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operational_days' => 'array',
            'scan_cooldown_minutes' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrFail();
    }
}
