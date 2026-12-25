<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class AppRelease
{
    public const VERSION = '1.3.5';

    public const RELEASED_AT = '25 Desember 2026';

    public const TITLE = 'Pembaruan Tersedia';

    public const SUMMARY = '';

    public const ACK_COOKIE_NAME = 'presensiqr_seen_release';

    /** @var list<string> */
    public const FEATURES = [
        'Pengaturan Google reCAPTCHA v2 pada Profil Madrasah untuk keamanan login',
        'Versi aplikasi tampil di halaman login & status update tersimpan antar sesi',
        'Akses kalender guru, Waka Kurikulum & tombol geser mobile',
    ];

    /**
     * Dibaca langsung dari kode aplikasi (bukan `config()` yang bisa tertahan
     * oleh `bootstrap/cache/config.php` setelah unggah ZIP di cPanel).
     *
     * @return array{version: string, seenVersion: ?string, releasedAt: string, title: string, summary: string, features: list<string>}
     */
    public static function payload(?Request $request = null): array
    {
        return [
            'version' => self::VERSION,
            'seenVersion' => self::seenVersionFor($request),
            'releasedAt' => self::RELEASED_AT,
            'title' => self::TITLE,
            'summary' => self::SUMMARY,
            'features' => self::FEATURES,
        ];
    }

    public static function seenVersionFor(?Request $request): ?string
    {
        $user = $request?->user();
        if (! $user instanceof User) {
            return null;
        }

        $cached = Cache::get(self::cacheKey((int) $user->id));
        $fromCache = is_string($cached) && $cached !== '' ? $cached : null;

        $cookieMap = self::decodeCookieMap($request?->cookie(self::ACK_COOKIE_NAME));
        $fromCookie = $cookieMap[(string) $user->id] ?? null;

        return self::maxVersion($fromCache, $fromCookie);
    }

    public static function recordAcknowledgment(User $user, ?Request $request, string $version): SymfonyCookie
    {
        $cleanVersion = trim($version);
        $userIdKey = (string) $user->id;
        $nextSeen = self::maxVersion(
            self::seenVersionFor($request),
            $cleanVersion,
        ) ?? $cleanVersion;

        Cache::forever(self::cacheKey((int) $user->id), $nextSeen);

        $cookieMap = self::decodeCookieMap($request?->cookie(self::ACK_COOKIE_NAME));
        $cookieMap[$userIdKey] = $nextSeen;
        if (count($cookieMap) > 10) {
            $cookieMap = array_slice($cookieMap, -10, 10, true);
        }

        return Cookie::forever(
            self::ACK_COOKIE_NAME,
            json_encode($cookieMap, JSON_UNESCAPED_SLASHES) ?: '{}',
        );
    }

    private static function cacheKey(int $userId): string
    {
        return "app_release_seen:u{$userId}";
    }

    /**
     * @return array<string, string>
     */
    private static function decodeCookieMap(mixed $raw): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $key => $val) {
            if (is_string($val) && $val !== '') {
                $result[(string) $key] = $val;
            }
        }

        return $result;
    }

    private static function maxVersion(?string $a, ?string $b): ?string
    {
        if ($a === null || $a === '') {
            return ($b !== null && $b !== '') ? $b : null;
        }
        if ($b === null || $b === '') {
            return $a;
        }

        return version_compare($a, $b, '>=') ? $a : $b;
    }
}
