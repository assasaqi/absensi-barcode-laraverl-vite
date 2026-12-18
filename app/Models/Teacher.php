<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Teacher extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'nip',
        'nuptk',
        'name',
        'position',
        'phone',
        'photo_path',
        'qr_token',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Teacher $teacher): void {
            if (empty($teacher->qr_token)) {
                $teacher->qr_token = 'TCH-'.Str::uuid()->toString();
            }
        });
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function homeroomClasses(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'homeroom_teacher_id');
    }

    public function attendances(): MorphMany
    {
        return $this->morphMany(Attendance::class, 'attendable');
    }
}
