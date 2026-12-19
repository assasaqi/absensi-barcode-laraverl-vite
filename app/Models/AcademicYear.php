<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class AcademicYear extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'semester',
        'start_date',
        'end_date',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    private const CACHE_KEY = 'academic_year.current';

    public static function current(): ?self
    {
        $cached = Cache::get(self::CACHE_KEY);

        // Cache plain attributes (not the Eloquent object) because Laravel's
        // cache.serializable_classes hardening rejects object unserialization.
        if (! is_array($cached) || ! array_key_exists('attributes', $cached)) {
            $year = static::query()->where('is_active', true)->first()
                ?? static::query()->orderByDesc('id')->first();
            Cache::forever(self::CACHE_KEY, ['attributes' => $year?->getRawOriginal()]);

            return $year;
        }

        if ($cached['attributes'] === null) {
            return null;
        }

        $year = new static;
        $year->setRawAttributes($cached['attributes'], true);
        $year->exists = true;

        return $year;
    }

    public static function forgetCurrentCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        SchoolClass::bumpHomeroomCacheVersion();
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCurrentCache());
        static::deleted(fn () => static::forgetCurrentCache());
    }
}
