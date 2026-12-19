<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;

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

    private const CACHE_KEY = 'school_setting.current';

    public static function currentOrNull(): ?self
    {
        $cached = Cache::get(self::CACHE_KEY);

        // Cache plain attributes (not the Eloquent object) because Laravel's
        // cache.serializable_classes hardening rejects object unserialization.
        if (! is_array($cached) || ! array_key_exists('attributes', $cached)) {
            $setting = static::query()->first();
            Cache::forever(self::CACHE_KEY, ['attributes' => $setting?->getRawOriginal()]);

            return $setting;
        }

        if ($cached['attributes'] === null) {
            return null;
        }

        $setting = new static;
        $setting->setRawAttributes($cached['attributes'], true);
        $setting->exists = true;

        return $setting;
    }

    public static function current(): self
    {
        return static::currentOrNull() ?? throw (new ModelNotFoundException)->setModel(static::class);
    }

    public static function forgetCurrentCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCurrentCache());
        static::deleted(fn () => static::forgetCurrentCache());
    }
}
