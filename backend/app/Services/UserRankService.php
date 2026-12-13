<?php

namespace App\Services;

/**
 * UserRankService
 * Sumber kebenaran tunggal (Single Source of Truth) untuk sistem 6 tingkatan gelar
 * dan perhitungan progres XP pengguna AniCine:
 *
 * Lv. 1 (0–49 XP)    : Mortal
 * Lv. 2 (50–129 XP)  : Apostle
 * Lv. 3 (130–249 XP) : Demigod
 * Lv. 4 (250–449 XP) : Monarch
 * Lv. 5 (450–749 XP) : Celestial
 * Lv. 6 (750+ XP)    : Supreme Being (otomatis untuk seluruh akun Admin)
 */
class UserRankService
{
    /**
     * Email akun admin utama (pendiri) yang menyandang gelar eksklusif Lv. 10.
     */
    public const FOUNDER_EMAIL = 'adminsuper@anicine.id';

    /**
     * Gelar eksklusif tersembunyi khusus 1 akun pendiri (tidak ditampilkan di panduan XP publik).
     *
     * @var array{level: int, key: string, title: string, min_xp: int, next_xp: null}
     */
    public const FOUNDER_TIER = [
        'level'   => 10,
        'key'     => 'eternal_sovereign',
        'title'   => 'Eternal Sovereign',
        'min_xp'  => 0,
        'next_xp' => null,
    ];

    /**
     * Definisi 6 tingkatan gelar publik urut dari Lv. 1 hingga Lv. 6.
     *
     * @var list<array{level: int, key: string, title: string, min_xp: int, next_xp: int|null}>
     */
    public const TIERS = [
        ['level' => 1, 'key' => 'mortal',        'title' => 'Mortal',        'min_xp' => 0,   'next_xp' => 50],
        ['level' => 2, 'key' => 'apostle',       'title' => 'Apostle',       'min_xp' => 50,  'next_xp' => 130],
        ['level' => 3, 'key' => 'demigod',       'title' => 'Demigod',       'min_xp' => 130, 'next_xp' => 250],
        ['level' => 4, 'key' => 'monarch',       'title' => 'Monarch',       'min_xp' => 250, 'next_xp' => 450],
        ['level' => 5, 'key' => 'celestial',     'title' => 'Celestial',     'min_xp' => 450, 'next_xp' => 750],
        ['level' => 6, 'key' => 'supreme_being', 'title' => 'Supreme Being', 'min_xp' => 750, 'next_xp' => null],
    ];

    /**
     * Menghitung detail gelar, ambang XP berikutnya, dan persentase progres berdasarkan XP & role.
     *
     * @return array{
     *   level: int,
     *   rank_key: string,
     *   rank_title: string,
     *   xp: int,
     *   min_xp: int,
     *   next_level_xp: int|null,
     *   xp_to_next: int,
     *   progress_percent: int,
     *   is_max_rank: bool,
     *   is_exclusive: bool
     * }
     */
    public static function resolve(int $xp, string $role = 'user', ?int $storedLevel = null, ?string $email = null): array
    {
        $xp = max(0, $xp);

        // Gelar eksklusif Lv. 10 Eternal Sovereign hanya untuk 1 akun admin utama (pendiri)
        $isFounder = ($role === 'admin') && (
            $storedLevel === 10
            || ($email !== null && strtolower(trim($email)) === self::FOUNDER_EMAIL)
        );
        if ($isFounder) {
            return [
                'level'            => self::FOUNDER_TIER['level'],
                'rank_key'         => self::FOUNDER_TIER['key'],
                'rank_title'       => self::FOUNDER_TIER['title'],
                'xp'               => $xp,
                'min_xp'           => 0,
                'next_level_xp'    => null,
                'xp_to_next'       => 0,
                'progress_percent' => 100,
                'is_max_rank'      => true,
                'is_exclusive'     => true,
            ];
        }

        // Akun Admin lain & Admin Tester menyandang gelar tertinggi publik (Lv. 6 Supreme Being)
        if ($role === 'admin' || $role === 'admin_tester') {
            $top = self::TIERS[5];

            return [
                'level'            => 6,
                'rank_key'         => $top['key'],
                'rank_title'       => $top['title'],
                'xp'               => $xp,
                'min_xp'           => $top['min_xp'],
                'next_level_xp'    => null,
                'xp_to_next'       => 0,
                'progress_percent' => 100,
                'is_max_rank'      => true,
                'is_exclusive'     => false,
            ];
        }

        // Tentukan tier aktif berdasarkan XP (fallback ke storedLevel bila valid)
        $activeTier = self::TIERS[0];
        foreach (self::TIERS as $tier) {
            if ($xp >= $tier['min_xp']) {
                $activeTier = $tier;
            }
        }

        if ($storedLevel !== null && $storedLevel >= 1 && $storedLevel <= 6 && $storedLevel > $activeTier['level']) {
            $activeTier = self::TIERS[$storedLevel - 1];
        }

        $nextXp = $activeTier['next_xp'];
        if ($nextXp === null) {
            return [
                'level'            => $activeTier['level'],
                'rank_key'         => $activeTier['key'],
                'rank_title'       => $activeTier['title'],
                'xp'               => $xp,
                'min_xp'           => $activeTier['min_xp'],
                'next_level_xp'    => null,
                'xp_to_next'       => 0,
                'progress_percent' => 100,
                'is_max_rank'      => true,
                'is_exclusive'     => false,
            ];
        }

        $span    = max(1, $nextXp - $activeTier['min_xp']);
        $gained  = max(0, $xp - $activeTier['min_xp']);
        $percent = min(100, (int) round(($gained / $span) * 100));

        return [
            'level'            => $activeTier['level'],
            'rank_key'         => $activeTier['key'],
            'rank_title'       => $activeTier['title'],
            'xp'               => $xp,
            'min_xp'           => $activeTier['min_xp'],
            'next_level_xp'    => $nextXp,
            'xp_to_next'       => max(0, $nextXp - $xp),
            'progress_percent' => $percent,
            'is_max_rank'      => false,
            'is_exclusive'     => false,
        ];
    }

    /**
     * Mengembalikan seluruh daftar 6 tingkatan gelar untuk ditampilkan pada panduan profil.
     *
     * @return list<array{level: int, key: string, title: string, min_xp: int, next_xp: int|null}>
     */
    public static function allTiers(): array
    {
        return self::TIERS;
    }
}
