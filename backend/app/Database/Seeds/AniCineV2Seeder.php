<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;

/**
 * Seeder Data Operasional AniCine v2.3 (khusus db_anitrack — schema anitrack)
 *
 * Mengisi data operasional secara idempoten selaras dengan kondisi database aktif
 * tanpa menyentuh `db_bioskop` milik partner:
 * 1. Akun demo Admin (`adminsuper@anicine.id`, profil & avatar bawaan, Lv. 6 Supreme Being)
 *    dan Member (`user@anicine.local`) dengan hash BCRYPT.
 * 2. Pemetaan dinamis awal 5 anime layar lebar pada `anitrack.anime_cinema_map`
 *    (variasi status `NOW_SHOWING` & `UPCOMING`).
 * 3. Contoh watchlist awal (4 judul) untuk akun Member demo agar view `v_user_stats`,
 *    `fn_user_status_summary`, dan perhitungan XP langsung akurat.
 * 4. 16 tautan platform streaming legal resmi pada `anitrack.anime_streaming_link`.
 * 5. Rekalkulasi otomatis XP/Level via `anitrack.fn_recalc_user_xp()` & sinkronisasi sequence.
 *
 * Catatan: Tabel `anitrack.anime_review` sengaja dibiarkan bersih (kosong) seperti pada
 * database aktif produksi agar ulasan komunitas murni berasal dari kontribusi pengguna.
 */
class AniCineV2Seeder extends BasePostgresSeeder
{
    /**
     * Grup koneksi target (default -> db_anitrack).
     *
     * @var non-empty-string
     */
    protected $DBGroup = 'default';

    /**
     * Menjalankan pengisian akun demo, pemetaan anime tayang, watchlist, dan tautan legal.
     */
    public function run(): void
    {
        if (is_cli() && ! $this->silent) {
            CLI::write('[AniCineV2Seeder] Mengisi data operasional v2.3 pada db_anitrack...', 'yellow');
        }

        $this->db->transException(true)->transStart();

        // Set konteks audit & RLS agar perubahan dari seeder tercatat rapi sebagai 'seeder'
        $this->db->query("SELECT set_config('app.user_id', 'seeder', true)");
        $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

        $adminUserId = $this->seedDemoAccount(
            'Admin',
            'adminsuper@anicine.id',
            'Admin#AniCine2026',
            'admin',
            'Male',
            'Medan, Sumatera Utara',
            '2006-06-06',
            '/uploads/avatars/avatar_2_9aa2eb2c46fab92e.jpg',
            'Patuhi Perintah Admin.'
        );

        $memberUserId = $this->seedDemoAccount(
            'brian_member',
            'user@anicine.local',
            'User#AniCine2026',
            'user',
            'Male',
            'Medan, Sumatera Utara',
            '2004-08-20'
        );

        $this->seedDemoAccount(
            'AdminTester',
            'tester@anicine.local',
            'Tester#AniCine2026',
            'admin_tester',
            'Male',
            'Medan, Sumatera Utara',
            '2000-01-01',
            null,
            'Akun peninjau resmi AniCine (Mode Hanya Baca untuk demo dan evaluasi).'
        );

        $this->seedAnimeCinemaMappings();
        $this->seedDemoWatchlist($memberUserId);
        $this->seedLegalStreamingLinks();

        // Hitung ulang XP & Level kedua akun demo secara atomik (Admin otomatis Lv. 6 Supreme Being)
        $this->db->query('SELECT * FROM anitrack.fn_recalc_user_xp(?)', [$adminUserId]);
        $this->db->query('SELECT * FROM anitrack.fn_recalc_user_xp(?)', [$memberUserId]);

        // Sinkronisasi sequence serial agar INSERT registrasi/tautan/pemetaan baru tidak bentrok
        $this->syncSerialSequence('anitrack.app_user', 'user_id', 1);
        $this->syncSerialSequence('anitrack.anime_cinema_map', 'map_id', 1);
        $this->syncSerialSequence('anitrack.anime_streaming_link', 'link_id', 1);

        $this->db->transComplete();

        if (is_cli() && ! $this->silent) {
            CLI::write("  - Akun Admin demo  : adminsuper@anicine.id / Admin#AniCine2026 (user_id: {$adminUserId})", 'green');
            CLI::write("  - Akun Member demo : user@anicine.local / User#AniCine2026 (user_id: {$memberUserId})", 'green');
            CLI::write('  - Pemetaan anime_cinema_map, watchlist, tautan legal, & XP selesai disinkronkan.', 'green');
        }
    }

    /**
     * Membuat akun demo secara idempoten berdasarkan email/username tanpa menimpa akun eksisting.
     */
    private function seedDemoAccount(
        string $username,
        string $email,
        string $plainPassword,
        string $role,
        string $gender,
        string $location,
        string $birthDate,
        ?string $avatarUrl = null,
        ?string $bio = null
    ): int {
        $existing = $this->db->query(
            'SELECT user_id FROM anitrack.app_user WHERE lower(email) = lower(?) OR lower(username) = lower(?) LIMIT 1',
            [$email, $username]
        )->getRowArray();

        if ($existing !== null) {
            return (int) $existing['user_id'];
        }

        $passwordHash = password_hash($plainPassword, PASSWORD_BCRYPT);

        $inserted = $this->db->query(
            <<<'SQL'
                INSERT INTO anitrack.app_user (
                    username, email, password_hash, role, gender, location, birth_date, avatar_url, bio, is_active
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, true)
                RETURNING user_id
            SQL,
            [$username, $email, $passwordHash, $role, $gender, $location, $birthDate, $avatarUrl, $bio]
        )->getRowArray();

        return (int) $inserted['user_id'];
    }

    /**
     * Mengisi 5 pemetaan awal anime <-> movie bioskop Medan secara dinamis.
     */
    private function seedAnimeCinemaMappings(): void
    {
        $mappings = [
            [
                'anime_id'         => 32281,
                'cinema_movie_id'  => 372058,
                'screening_status' => 'NOW_SHOWING',
                'is_featured'      => true,
                'release_note'     => 'Tayang spesial di Delipark XXI & IMAX Medan.',
            ],
            [
                'anime_id'         => 28851,
                'cinema_movie_id'  => 378064,
                'screening_status' => 'NOW_SHOWING',
                'is_featured'      => true,
                'release_note'     => 'Penayangan reguler di Centre Point XXI Medan.',
            ],
            [
                'anime_id'         => 199,
                'cinema_movie_id'  => 129,
                'screening_status' => 'NOW_SHOWING',
                'is_featured'      => true,
                'release_note'     => 'Festival Studio Ghibli di Sun Plaza Cinepolis VIP Medan.',
            ],
            [
                'anime_id'         => 21469,
                'cinema_movie_id'  => 266396,
                'screening_status' => 'NOW_SHOWING',
                'is_featured'      => false,
                'release_note'     => 'Tayang akhir pekan keluarga di Manhattan XXI Medan.',
            ],
            [
                'anime_id'         => 31490,
                'cinema_movie_id'  => 376044,
                'screening_status' => 'UPCOMING',
                'is_featured'      => false,
                'release_note'     => 'Segera tayang di Ringroad City Walks XXI Medan.',
            ],
        ];

        foreach ($mappings as $item) {
            // Pastikan anime_id tersedia di anitrack.anime sebelum memetakan
            $animeExists = $this->db->query(
                'SELECT 1 FROM anitrack.anime WHERE anime_id = ? LIMIT 1',
                [$item['anime_id']]
            )->getRow();

            if ($animeExists === null) {
                continue;
            }

            $this->db->query(
                <<<'SQL'
                    INSERT INTO anitrack.anime_cinema_map (
                        anime_id, cinema_movie_id, screening_status, is_featured, release_note
                    )
                    VALUES (?, ?, ?, ?, ?)
                    ON CONFLICT (anime_id) DO NOTHING
                SQL,
                [
                    $item['anime_id'],
                    $item['cinema_movie_id'],
                    $item['screening_status'],
                    $item['is_featured'] ? 'true' : 'false',
                    $item['release_note'],
                ]
            );
        }
    }

    /**
     * Mengisi contoh watchlist awal untuk akun member demo.
     */
    private function seedDemoWatchlist(int $memberUserId): void
    {
        $entries = [
            ['anime_id' => 32281, 'status_id' => 2, 'watched_episodes' => 1, 'score' => 10], // Kimi no Na wa. (Completed)
            ['anime_id' => 28851, 'status_id' => 2, 'watched_episodes' => 1, 'score' => 9],  // Koe no Katachi (Completed)
            ['anime_id' => 20,    'status_id' => 1, 'watched_episodes' => 45, 'score' => 8], // Naruto (Watching)
            ['anime_id' => 31490, 'status_id' => 6, 'watched_episodes' => 0, 'score' => 0],  // One Piece Film: Gold (Plan to Watch)
        ];

        foreach ($entries as $entry) {
            $animeExists = $this->db->query(
                'SELECT 1 FROM anitrack.anime WHERE anime_id = ? LIMIT 1',
                [$entry['anime_id']]
            )->getRow();

            if ($animeExists === null) {
                continue;
            }

            $this->db->query(
                <<<'SQL'
                    INSERT INTO anitrack.user_anime_list (
                        user_id, anime_id, status_id, watched_episodes, score
                    )
                    VALUES (?, ?, ?, ?, ?)
                    ON CONFLICT (user_id, anime_id) DO NOTHING
                SQL,
                [
                    $memberUserId,
                    $entry['anime_id'],
                    $entry['status_id'],
                    $entry['watched_episodes'],
                    $entry['score'],
                ]
            );
        }
    }

    /**
     * Mengisi tautan platform streaming legal untuk judul anime populer di katalog `db_anitrack`.
     */
    private function seedLegalStreamingLinks(): void
    {
        $links = [
            // Kimi no Na wa. (32281)
            [
                'anime_id'      => 32281,
                'platform_name' => 'Crunchyroll',
                'watch_url'     => 'https://www.crunchyroll.com/series/G9VHN9P43/your-name',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Subtitle Indonesia & Jepang tersedia.',
            ],
            [
                'anime_id'      => 32281,
                'platform_name' => 'Netflix',
                'watch_url'     => 'https://www.netflix.com/title/80161371',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Kualitas Full HD dengan audio orisinal.',
            ],
            // Koe no Katachi (28851)
            [
                'anime_id'      => 28851,
                'platform_name' => 'Netflix',
                'watch_url'     => 'https://www.netflix.com/title/80223226',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Tersedia subtitle Bahasa Indonesia.',
            ],
            // Sen to Chihiro no Kamikakushi / Spirited Away (199)
            [
                'anime_id'      => 199,
                'platform_name' => 'Netflix',
                'watch_url'     => 'https://www.netflix.com/title/60023642',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Katalog resmi Studio Ghibli Indonesia.',
            ],
            // Fullmetal Alchemist: Brotherhood (5114)
            [
                'anime_id'      => 5114,
                'platform_name' => 'Netflix',
                'watch_url'     => 'https://www.netflix.com/title/70204981',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Lengkap 64 episode.',
            ],
            [
                'anime_id'      => 5114,
                'platform_name' => 'Crunchyroll',
                'watch_url'     => 'https://www.crunchyroll.com/series/GRGGPG93R/fullmetal-alchemist-brotherhood',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Tersedia audio Jepang & Inggris.',
            ],
            // Shingeki no Kyojin / Attack on Titan (16498)
            [
                'anime_id'      => 16498,
                'platform_name' => 'Bstation',
                'watch_url'     => 'https://www.bilibili.tv/id/search-result?q=Attack%20on%20Titan',
                'access_type'   => 'FREEMIUM',
                'region'        => 'ID',
                'note'          => 'Lisensi resmi Muse Asia / Indonesia.',
            ],
            [
                'anime_id'      => 16498,
                'platform_name' => 'Netflix',
                'watch_url'     => 'https://www.netflix.com/title/70299043',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Musim 1 hingga Final Season.',
            ],
            [
                'anime_id'      => 16498,
                'platform_name' => 'iQIYI',
                'watch_url'     => 'https://www.iq.com/search?query=Attack%20on%20Titan',
                'access_type'   => 'FREEMIUM',
                'region'        => 'ID',
                'note'          => 'Tersedia subtitle Bahasa Indonesia.',
            ],
            // One Punch Man (30276)
            [
                'anime_id'      => 30276,
                'platform_name' => 'Muse Indonesia',
                'watch_url'     => 'https://www.youtube.com/@MuseIndonesia/search?query=One%20Punch%20Man',
                'access_type'   => 'FREE',
                'region'        => 'ID',
                'note'          => 'Gratis resmi di kanal YouTube Muse Indonesia.',
            ],
            [
                'anime_id'      => 30276,
                'platform_name' => 'Netflix',
                'watch_url'     => 'https://www.netflix.com/title/80117291',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Streaming HD bebas iklan.',
            ],
            // Naruto (20)
            [
                'anime_id'      => 20,
                'platform_name' => 'Bstation',
                'watch_url'     => 'https://www.bilibili.tv/id/search-result?q=Naruto',
                'access_type'   => 'FREEMIUM',
                'region'        => 'ID',
                'note'          => 'Tersedia subtitle Bahasa Indonesia.',
            ],
            [
                'anime_id'      => 20,
                'platform_name' => 'Netflix',
                'watch_url'     => 'https://www.netflix.com/title/70205012',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Lengkap seluruh musim Naruto klasik.',
            ],
            // Steins;Gate (9253)
            [
                'anime_id'      => 9253,
                'platform_name' => 'Crunchyroll',
                'watch_url'     => 'https://www.crunchyroll.com/series/GYWE7W5GY/steinsgate',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Streaming resmi resolusi HD.',
            ],
            // Code Geass (1575)
            [
                'anime_id'      => 1575,
                'platform_name' => 'Netflix',
                'watch_url'     => 'https://www.netflix.com/title/80065146',
                'access_type'   => 'SUBSCRIPTION',
                'region'        => 'ID',
                'note'          => 'Tersedia musim 1 & 2.',
            ],
            // Sword Art Online (11757)
            [
                'anime_id'      => 11757,
                'platform_name' => 'Muse Indonesia',
                'watch_url'     => 'https://www.youtube.com/@MuseIndonesia/search?query=Sword%20Art%20Online',
                'access_type'   => 'FREE',
                'region'        => 'ID',
                'note'          => 'Lisensi resmi Muse Indonesia.',
            ],
        ];

        foreach ($links as $item) {
            $animeExists = $this->db->query(
                'SELECT 1 FROM anitrack.anime WHERE anime_id = ? LIMIT 1',
                [$item['anime_id']]
            )->getRow();

            if ($animeExists === null) {
                continue;
            }

            $this->db->query(
                <<<'SQL'
                    INSERT INTO anitrack.anime_streaming_link (
                        anime_id, platform_name, watch_url, access_type, region, note
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON CONFLICT (anime_id, platform_name) DO NOTHING
                SQL,
                [
                    $item['anime_id'],
                    $item['platform_name'],
                    $item['watch_url'],
                    $item['access_type'],
                    $item['region'],
                    $item['note'],
                ]
            );
        }
    }
}
