<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;

/**
 * Seeder Data Awal AniCine v2.0 (khusus db_anitrack — schema anitrack)
 *
 * Mengisi data operasional v2.0 secara idempoten tanpa menyentuh db_bioskop milik partner:
 * 1. Akun demo Admin (`admin@anicine.local`) dan Member (`user@anicine.local`) dengan hash BCRYPT.
 * 2. Pemetaan dinamis awal 5 anime layar lebar pada `anitrack.anime_cinema_map`
 *    (menggantikan array hardcode PHP, dengan variasi status `NOW_SHOWING` & `UPCOMING`).
 * 3. Contoh watchlist awal untuk akun Member demo agar view `v_user_stats` & `fn_user_status_summary`
 *    langsung memiliki data uji.
 */
class AniCineV2Seeder extends Seeder
{
    /**
     * Grup koneksi target (default -> db_anitrack).
     *
     * @var non-empty-string
     */
    protected $DBGroup = 'default';

    /**
     * Menjalankan pengisian akun demo, pemetaan anime tayang, dan sample watchlist.
     */
    public function run(): void
    {
        if (is_cli() && ! $this->silent) {
            CLI::write('[AniCineV2Seeder] Mengisi data awal v2.0 pada db_anitrack...', 'yellow');
        }

        $this->db->transException(true)->transStart();

        // Set konteks audit agar perubahan dari seeder tercatat rapi sebagai 'seeder'
        $this->db->query("SELECT set_config('app.user_id', 'seeder', true)");
        $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

        $adminUserId  = $this->seedDemoAccount(
            'admin_anicine',
            'admin@anicine.local',
            'Admin#AniCine2026',
            'admin',
            'Male',
            'Medan, Sumatera Utara',
            '2002-05-15'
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

        $this->seedAnimeCinemaMappings();
        $this->seedDemoWatchlist($memberUserId);
        $this->seedLegalStreamingLinks();
        $this->seedDemoReviews($adminUserId, $memberUserId);

        $this->db->transComplete();

        if (is_cli() && ! $this->silent) {
            CLI::write("  - Akun Admin demo  : admin@anicine.local / Admin#AniCine2026 (user_id: {$adminUserId})", 'green');
            CLI::write("  - Akun Member demo : user@anicine.local / User#AniCine2026 (user_id: {$memberUserId})", 'green');
            CLI::write('  - Pemetaan anime_cinema_map, watchlist, tautan legal, & ulasan demo selesai disinkronkan.', 'green');
        }
    }

    /**
     * Membuat atau memperbarui akun demo secara idempoten berdasarkan email/username.
     */
    private function seedDemoAccount(
        string $username,
        string $email,
        string $plainPassword,
        string $role,
        string $gender,
        string $location,
        string $birthDate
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
                    username, email, password_hash, role, gender, location, birth_date, is_active
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, true)
                RETURNING user_id
            SQL,
            [$username, $email, $passwordHash, $role, $gender, $location, $birthDate]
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

    /**
     * Mengisi ulasan komunitas awal agar halaman detail anime & moderasi admin memiliki data uji.
     */
    private function seedDemoReviews(int $adminUserId, int $memberUserId): void
    {
        $reviews = [
            [
                'user_id'    => $memberUserId,
                'anime_id'   => 32281,
                'rating'     => 10,
                'title'      => 'Visual dan musik RADWIMPS yang tak lekang oleh waktu',
                'body'       => 'Menonton ulang Kimi no Na wa. di layar lebar benar-benar memberikan pengalaman berbeda. Detail langit senja dan transisi adegan Taki serta Mitsuha sangat memukau, ditambah skor musik yang emosional dari awal hingga akhir.',
                'is_spoiler' => false,
            ],
            [
                'user_id'    => $adminUserId,
                'anime_id'   => 32281,
                'rating'     => 9,
                'title'      => 'Cerita lintas waktu yang rapi dan menyentuh',
                'body'       => 'Bagian twist perbedaan waktu tiga tahun dan upaya menyelamatkan warga Itomori tetap terasa menegangkan meski sudah tahu akhir ceritanya. Wajib tonton bagi penikmat film animasi Jepang.',
                'is_spoiler' => true,
            ],
            [
                'user_id'    => $memberUserId,
                'anime_id'   => 28851,
                'rating'     => 9,
                'title'      => 'Drama penebusan diri yang jujur dan kuat',
                'body'       => 'Kyoto Animation menyajikan karakterisasi Shouya dan Shouko dengan sangat peka. Simbol tanda silang pada wajah orang-orang di sekitar Shouya menjadi metafora visual kecemasan sosial yang cerdas.',
                'is_spoiler' => false,
            ],
            [
                'user_id'    => $memberUserId,
                'anime_id'   => 5114,
                'rating'     => 10,
                'title'      => 'Standar emas anime aksi dan petualangan',
                'body'       => 'Alur cerita Fullmetal Alchemist: Brotherhood sangat solid tanpa episode pengisi yang membosankan. Setiap karakter sampingan mendapat porsi pengembangan dan penutup yang memuaskan.',
                'is_spoiler' => false,
            ],
        ];

        $touchedAnimeIds = [];

        foreach ($reviews as $review) {
            $animeExists = $this->db->query(
                'SELECT 1 FROM anitrack.anime WHERE anime_id = ? LIMIT 1',
                [$review['anime_id']]
            )->getRow();

            if ($animeExists === null) {
                continue;
            }

            $this->db->query(
                <<<'SQL'
                    INSERT INTO anitrack.anime_review (
                        user_id, anime_id, rating, title, body, is_spoiler
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON CONFLICT (user_id, anime_id) DO NOTHING
                SQL,
                [
                    $review['user_id'],
                    $review['anime_id'],
                    $review['rating'],
                    $review['title'],
                    $review['body'],
                    $review['is_spoiler'] ? 'true' : 'false',
                ]
            );

            $touchedAnimeIds[$review['anime_id']] = true;
        }

        // Hitung ulang skor komunitas secara atomik melalui fungsi PL/pgSQL
        foreach (array_keys($touchedAnimeIds) as $animeId) {
            $this->db->query('SELECT * FROM anitrack.fn_recalc_anime_community_score(?)', [$animeId]);
        }
    }
}
