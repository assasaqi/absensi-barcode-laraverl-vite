<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class SchoolClass extends Model
{
    protected $table = 'classes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'academic_year_id',
        'name',
        'level',
        'homeroom_teacher_id',
    ];

    public static function bumpHomeroomCacheVersion(): void
    {
        $version = (int) Cache::get('school_structure.version', 1);

        Cache::forever('school_structure.version', $version + 1);
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::bumpHomeroomCacheVersion());
        static::deleted(fn () => static::bumpHomeroomCacheVersion());
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function homeroomTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'homeroom_teacher_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'class_id');
    }
}
