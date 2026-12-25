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
        'piket_location_enabled',
        'location_latitude',
        'location_longitude',
        'location_radius_meters',
        'recaptcha_enabled',
        'recaptcha_site_key',
        'recaptcha_secret_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operational_days' => 'array',
            'scan_cooldown_minutes' => 'integer',
            'piket_location_enabled' => 'boolean',
            'location_latitude' => 'float',
            'location_longitude' => 'float',
            'location_radius_meters' => 'integer',
            'recaptcha_enabled' => 'boolean',
            'recaptcha_secret_key' => 'encrypted',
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

    public function hasConfiguredLocation(): bool
    {
        return $this->location_latitude !== null && $this->location_longitude !== null;
    }

    public function hasConfiguredRecaptcha(): bool
    {
        return filled($this->recaptcha_site_key) && filled($this->recaptcha_secret_key);
    }

    public function isRecaptchaActive(): bool
    {
        return (bool) ($this->recaptcha_enabled ?? false) && $this->hasConfiguredRecaptcha();
    }

    public function distanceMetersTo(float $latitude, float $longitude): ?float
    {
        if (! $this->hasConfiguredLocation()) {
            return null;
        }

        $earthRadiusMeters = 6371000.0;
        $latFrom = deg2rad((float) $this->location_latitude);
        $lngFrom = deg2rad((float) $this->location_longitude);
        $latTo = deg2rad($latitude);
        $lngTo = deg2rad($longitude);

        $latDelta = $latTo - $latFrom;
        $lngDelta = $lngTo - $lngFrom;

        $angle = 2 * asin(sqrt(
            sin($latDelta / 2) ** 2 +
            cos($latFrom) * cos($latTo) * (sin($lngDelta / 2) ** 2)
        ));

        return $angle * $earthRadiusMeters;
    }

    /**
     * Verifies whether an actor is allowed to record attendance from the given GPS coordinates.
     *
     * @return array{code: string, message: string, distanceMeters?: int, radiusMeters?: int}|null
     */
    public function verifyActorLocation(?User $actor, mixed $latitude, mixed $longitude): ?array
    {
        if (! $actor || $actor->role !== 'piket' || ! ($this->piket_location_enabled ?? false)) {
            return null;
        }

        if (! $this->hasConfiguredLocation()) {
            return [
                'code' => 'LOCATION_NOT_CONFIGURED',
                'message' => 'Lokasi madrasah belum dikonfigurasi. Hubungi Super Admin untuk mengatur koordinat lokasi di Pengaturan.',
            ];
        }

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return [
                'code' => 'LOCATION_REQUIRED',
                'message' => 'Lokasi GPS wajib diaktifkan untuk Petugas Piket sebelum mencatat presensi.',
            ];
        }

        $lat = (float) $latitude;
        $lng = (float) $longitude;

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return [
                'code' => 'LOCATION_REQUIRED',
                'message' => 'Koordinat lokasi GPS tidak valid.',
            ];
        }

        $distance = (int) round((float) $this->distanceMetersTo($lat, $lng));
        $radius = max(10, (int) ($this->location_radius_meters ?: 100));

        if ($distance > $radius) {
            return [
                'code' => 'LOCATION_OUT_OF_RANGE',
                'distanceMeters' => $distance,
                'radiusMeters' => $radius,
                'message' => "Lokasi Anda berada {$distance} m dari titik madrasah (batas radius {$radius} m). Petugas Piket hanya dapat mencatat presensi di area madrasah.",
            ];
        }

        return null;
    }
}
