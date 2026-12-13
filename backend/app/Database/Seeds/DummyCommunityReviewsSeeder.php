<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/**
 * Seeder Ulasan Komunitas Dummy AniCine (Khusus 407 Anime Terkurasi)
 *
 * Mengisi data ulasan komunitas yang realistis untuk tepat 407 judul anime
 * dari `Data/anitrack_data.php` (bukan dataset 14 ribuan lokal), dengan ketentuan:
 * - Setiap anime mendapat 10 hingga 15 ulasan berbahasa Indonesia yang bervariasi.
 * - Akun pengulas dummy memiliki sebaran Level 1 sampai Level 4 secara acak
 *   (Mortal, Apostle, Demigod, Monarch) berdasarkan rumus asli `fn_recalc_user_xp()`.
 * - TIDAK ADA akun dummy yang mencapai Level 5 (Celestial, >= 450 XP)
 *   maupun Level 6 (Supreme Being, >= 750 XP).
 * - Aman dijalankan berulang kali (idempoten) dan tidak menyentuh akun/ulasan asli.
 */
class DummyCommunityReviewsSeeder extends BasePostgresSeeder
{
    /**
     * Grup koneksi database target pada app/Config/Database.php.
     *
     * @var non-empty-string
     */
    protected $DBGroup = 'default';

    /**
     * Penanda domain email khusus akun reviewer dummy agar mudah dibedakan & di-rollback.
     */
    public const DUMMY_EMAIL_DOMAIN = '@dummy.anicine.local';

    /**
     * Jumlah minimum & maksimum ulasan per anime.
     */
    private const MIN_REVIEWS_PER_ANIME = 10;
    private const MAX_REVIEWS_PER_ANIME = 15;

    /**
     * Batas aman XP per tier agar setiap akun dummy selalu berada pada level targetnya
     * dan tidak pernah mendekati batas Level 5 (450 XP).
     *
     * @var array<int, array{count: int, minReviews: int, maxReviews: int, maxXp: int}>
     */
    private const LEVEL_TIERS = [
        1 => ['count' => 210, 'minReviews' => 1, 'maxReviews' => 3, 'maxXp' => 45],
        2 => ['count' => 190, 'minReviews' => 4, 'maxReviews' => 7, 'maxXp' => 125],
        3 => ['count' => 140, 'minReviews' => 9, 'maxReviews' => 15, 'maxXp' => 245],
        4 => ['count' => 100, 'minReviews' => 17, 'maxReviews' => 24, 'maxXp' => 415],
    ];

    /**
     * Hash bcrypt satu kali pakai (kata sandi acak non-produksi) agar proses seed super cepat.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    /**
     * Menjalankan pengisian akun dummy, ulasan 407 anime, reaksi bermanfaat,
     * serta rekalkulasi skor komunitas & XP pengguna.
     */
    public function run(): void
    {
        $datasetPath = __DIR__ . '/Data/anitrack_data.php';
        if (! is_file($datasetPath)) {
            throw new RuntimeException('File dataset anitrack_data.php tidak ditemukan.');
        }

        $dataset    = require $datasetPath;
        $animeRows  = $dataset['anime'] ?? [];
        $genreRows  = $dataset['genre'] ?? [];
        $linkRows   = $dataset['anime_genre'] ?? [];

        if ($animeRows === []) {
            return;
        }

        // Petakan metadata 407 anime kurasi (judul, skor referensi, tahun, & daftar genre)
        $genreNamesById = [];
        foreach ($genreRows as $genreRow) {
            $genreNamesById[(int) $genreRow[0]] = (string) $genreRow[1];
        }

        $animeGenresMap = [];
        foreach ($linkRows as $linkRow) {
            $aid = (int) $linkRow[0];
            $gid = (int) $linkRow[1];
            if (isset($genreNamesById[$gid])) {
                $animeGenresMap[$aid][] = $genreNamesById[$gid];
            }
        }

        $curatedAnimeById = [];
        foreach ($animeRows as $animeRow) {
            $animeId = (int) $animeRow[0];
            $curatedAnimeById[$animeId] = [
                'anime_id' => $animeId,
                'title'    => (string) $animeRow[1],
                'score'    => isset($animeRow[13]) && is_numeric($animeRow[13]) ? (float) $animeRow[13] : 7.6,
                'year'     => isset($animeRow[21]) && is_numeric($animeRow[21]) ? (int) $animeRow[21] : null,
                'genres'   => $animeGenresMap[$animeId] ?? ['Anime'],
            ];
        }

        // Pastikan hanya anime yang benar-benar ada pada tabel anitrack.anime yang diproses
        $curatedIds       = array_keys($curatedAnimeById);
        $idListSql        = implode(', ', array_map('intval', $curatedIds));
        $existingDbRows   = $this->db->query(
            "SELECT anime_id FROM anitrack.anime WHERE anime_id IN ({$idListSql}) ORDER BY anime_id ASC"
        )->getResultArray();

        $targetAnimeIds = array_map(static fn (array $r): int => (int) $r['anime_id'], $existingDbRows);
        if ($targetAnimeIds === []) {
            if (is_cli() && ! $this->silent) {
                CLI::write('[DummyCommunityReviewsSeeder] Belum ada anime kurasi pada anitrack.anime, proses dilewati.', 'yellow');
            }
            return;
        }

        if (is_cli() && ! $this->silent) {
            CLI::write(
                sprintf('[DummyCommunityReviewsSeeder] Menyiapkan ulasan komunitas untuk %d anime kurasi...', count($targetAnimeIds)),
                'yellow'
            );
        }

        // Cek apakah sebagian/seluruh 407 anime sudah punya ulasan dummy (idempoten)
        $alreadySeededMap = $this->fetchExistingDummyReviewCounts($targetAnimeIds);
        $animeNeedingSeed = [];
        foreach ($targetAnimeIds as $animeId) {
            if (($alreadySeededMap[$animeId] ?? 0) < self::MIN_REVIEWS_PER_ANIME) {
                $animeNeedingSeed[] = $animeId;
            }
        }

        if ($animeNeedingSeed === []) {
            if (is_cli() && ! $this->silent) {
                CLI::write(
                    sprintf('  - Seluruh %d anime kurasi sudah memiliki >= 10 ulasan dummy. Tidak ada data ganda dibuat.', count($targetAnimeIds)),
                    'green'
                );
            }
            return;
        }

        // Inisialisasi RNG deterministik agar distribusi ulasan & level konsisten di lokal maupun server
        mt_srand(20261213);

        // 1. Tentukan target jumlah ulasan (10..15) per anime yang perlu diisi
        $animeTargets = [];
        $totalNeeded  = 0;
        foreach ($animeNeedingSeed as $animeId) {
            $existingCount          = $alreadySeededMap[$animeId] ?? 0;
            $desiredTotal           = mt_rand(self::MIN_REVIEWS_PER_ANIME, self::MAX_REVIEWS_PER_ANIME);
            $neededForThisAnime     = max(0, $desiredTotal - $existingCount);
            $animeTargets[$animeId] = $neededForThisAnime;
            $totalNeeded           += $neededForThisAnime;
        }

        // 2. Bangun profil 640 akun pengulas dummy dan alokasikan kuota ulasan per akun (Lv. 1..4)
        $dummyProfiles = $this->generateDummyProfiles();
        $userQuotas    = $this->allocateReviewQuotas($dummyProfiles, $totalNeeded);

        $canManageTriggers = $this->canToggleAuditTriggers();
        $triggersDisabled  = false;

        $this->db->transException(true)->transStart();

        try {
            $this->db->query('SET search_path TO anitrack, public;');
            $this->db->query("SELECT set_config('app.user_id', 'seeder', true)");
            $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

            // Nonaktifkan sementara trigger audit agar audit_log tidak dipenuhi ribuan baris seed
            if ($canManageTriggers) {
                $this->db->query('ALTER TABLE anitrack.app_user DISABLE TRIGGER trg_audit_app_user;');
                $this->db->query('ALTER TABLE anitrack.anime_review DISABLE TRIGGER trg_audit_anime_review;');
                $triggersDisabled = true;
            }

            // 3. Sisipkan 640 akun reviewer dummy secara idempoten
            $userRowsToInsert = [];
            foreach ($dummyProfiles as $profile) {
                $userRowsToInsert[] = [
                    $profile['username'],
                    $profile['gender'],
                    $profile['location'],
                    $profile['join_date'],
                    $profile['email'],
                    self::DUMMY_PASSWORD_HASH,
                    'user',
                    true,
                    $profile['bio'],
                    0,
                    1,
                ];
            }

            $insertedUsers = $this->insertBatchIgnoreConflict(
                'anitrack.app_user',
                ['username', 'gender', 'location', 'join_date', 'email', 'password_hash', 'role', 'is_active', 'bio', 'xp', 'level'],
                $userRowsToInsert,
                ['username'],
                120
            );
            $this->logSeedSummary('anitrack.app_user (dummy)', count($userRowsToInsert), $insertedUsers);

            // Ambil ID aktual akun dummy dari database
            $dummyUsersInDb = $this->fetchDummyUsersByEmail();
            $profileByEmail = [];
            foreach ($dummyProfiles as $idx => $profile) {
                $profile['quota']                   = $userQuotas[$idx];
                $profileByEmail[$profile['email']]  = $profile;
            }

            $activeReviewers = [];
            foreach ($dummyUsersInDb as $email => $dbUser) {
                if (! isset($profileByEmail[$email])) {
                    continue;
                }
                $prof              = $profileByEmail[$email];
                $activeReviewers[] = [
                    'user_id'    => (int) $dbUser['user_id'],
                    'username'   => (string) $dbUser['username'],
                    'tier'       => $prof['tier'],
                    'max_xp'     => self::LEVEL_TIERS[$prof['tier']]['maxXp'],
                    'join_date'  => $prof['join_date'],
                    'remaining'  => $prof['quota'],
                ];
            }

            // Ambil pasangan (user_id, anime_id) yang sudah ada agar tidak melanggar UNIQUE
            $existingPairs = $this->fetchExistingReviewPairs($animeNeedingSeed);

            // 4. Pasangkan pengulas dengan 407 anime secara acak & seimbang (10..15 ulasan/anime)
            $reviewInsertRows = [];
            $reviewMetaByKey  = [];

            // Urutkan anime berdasarkan kebutuhan terbanyak dahulu agar alokasi greedy selalu tuntas
            arsort($animeTargets);

            foreach ($animeTargets as $animeId => $neededCount) {
                if ($neededCount <= 0) {
                    continue;
                }

                $selectedReviewerIndices = $this->pickReviewersForAnime(
                    $activeReviewers,
                    $animeId,
                    $neededCount,
                    $existingPairs
                );

                $animeMeta = $curatedAnimeById[$animeId];
                foreach ($selectedReviewerIndices as $revIdx) {
                    $reviewer = $activeReviewers[$revIdx];
                    $userId   = $reviewer['user_id'];

                    $rating    = $this->generateRealisticRating($animeMeta['score']);
                    $content   = $this->generateIndonesianReview($animeMeta, $rating, $userId);
                    $isSpoiler = (mt_rand(1, 100) <= 9);
                    $createdAt = $this->generateReviewTimestamp($reviewer['join_date']);

                    $reviewInsertRows[] = [
                        $userId,
                        $animeId,
                        $rating,
                        $content['title'],
                        $content['body'],
                        $isSpoiler,
                        false,
                        1,
                        $createdAt,
                        $createdAt,
                    ];

                    $activeReviewers[$revIdx]['remaining']--;
                    $existingPairs["{$userId}:{$animeId}"] = true;
                    $reviewMetaByKey["{$userId}:{$animeId}"] = [
                        'author_user_id' => $userId,
                        'author_tier'    => $reviewer['tier'],
                        'author_max_xp'  => $reviewer['max_xp'],
                        'rating'         => $rating,
                    ];
                }
            }

            $insertedReviews = $this->insertBatchIgnoreConflict(
                'anitrack.anime_review',
                ['user_id', 'anime_id', 'rating', 'title', 'body', 'is_spoiler', 'is_hidden', 'version', 'created_at', 'updated_at'],
                $reviewInsertRows,
                ['user_id', 'anime_id'],
                150
            );
            $this->logSeedSummary('anitrack.anime_review (dummy)', count($reviewInsertRows), $insertedReviews);

            // 5. Tambahkan tanda Bermanfaat (review_reaction) secara terbatas & ketat di bawah plafon XP per tier
            $insertedReactions = $this->seedControlledHelpfulReactions($targetAnimeIds, $activeReviewers);
            $this->logSeedSummary('anitrack.review_reaction', $insertedReactions, $insertedReactions);

            // 6. Rekalkulasi skor komunitas 407 anime & XP/Level seluruh akun dummy lewat fungsi PL/pgSQL asli
            $this->recalculateCommunityScores($targetAnimeIds);
            $this->recalculateDummyUsersXp();

            // 7. Sinkronkan sequence ID apabila dijalankan oleh owner/superuser
            if ($canManageTriggers) {
                $this->syncSerialSequence('anitrack.app_user', 'user_id');
                $this->syncSerialSequence('anitrack.anime_review', 'review_id');
            }

            // Aktifkan kembali trigger audit sebelum commit
            if ($triggersDisabled) {
                $this->db->query('ALTER TABLE anitrack.app_user ENABLE TRIGGER trg_audit_app_user;');
                $this->db->query('ALTER TABLE anitrack.anime_review ENABLE TRIGGER trg_audit_anime_review;');
                $triggersDisabled = false;
            }

            $this->db->transComplete();
        } catch (Throwable $e) {
            if ($triggersDisabled) {
                try {
                    $this->db->query('ALTER TABLE anitrack.app_user ENABLE TRIGGER trg_audit_app_user;');
                    $this->db->query('ALTER TABLE anitrack.anime_review ENABLE TRIGGER trg_audit_anime_review;');
                } catch (Throwable $ignored) {
                    // Transaksi akan rollback otomatis oleh PostgreSQL
                }
            }
            throw $e;
        }

        if (is_cli() && ! $this->silent) {
            CLI::write('[DummyCommunityReviewsSeeder] Selesai! Seluruh 407 anime kini memiliki 10-15 ulasan dengan level XP acak Lv.1-Lv.4.', 'green');
        }
    }

    /**
     * Menghapus seluruh data dummy hasil seeder ini beserta rekalkulasi skor anime terkait.
     * Dipakai oleh fungsi `down()` pada migrasi agar rollback bersih 100%.
     */
    public function rollbackDummyData(): void
    {
        $canManageTriggers = $this->canToggleAuditTriggers();
        $triggersDisabled  = false;

        $this->db->transException(true)->transStart();

        try {
            $this->db->query('SET search_path TO anitrack, public;');
            $this->db->query("SELECT set_config('app.user_id', 'migration', true)");
            $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

            // Catat seluruh anime_id yang punya ulasan dari akun dummy
            $affectedRows = $this->db->query(
                <<<'SQL'
                    SELECT DISTINCT r.anime_id
                    FROM anitrack.anime_review r
                    JOIN anitrack.app_user u ON u.user_id = r.user_id
                    WHERE u.email LIKE ?
                SQL,
                ['%' . self::DUMMY_EMAIL_DOMAIN]
            )->getResultArray();

            $affectedAnimeIds = array_map(static fn (array $row): int => (int) $row['anime_id'], $affectedRows);

            if ($canManageTriggers) {
                $this->db->query('ALTER TABLE anitrack.app_user DISABLE TRIGGER trg_audit_app_user;');
                $this->db->query('ALTER TABLE anitrack.anime_review DISABLE TRIGGER trg_audit_anime_review;');
                $triggersDisabled = true;
            }

            // Hapus hanya akun dummy (ON DELETE CASCADE otomatis membersihkan review & reaction miliknya)
            $this->db->query(
                'DELETE FROM anitrack.app_user WHERE email LIKE ?',
                ['%' . self::DUMMY_EMAIL_DOMAIN]
            );

            if ($affectedAnimeIds !== []) {
                $this->recalculateCommunityScores($affectedAnimeIds);
            }

            if ($triggersDisabled) {
                $this->db->query('ALTER TABLE anitrack.app_user ENABLE TRIGGER trg_audit_app_user;');
                $this->db->query('ALTER TABLE anitrack.anime_review ENABLE TRIGGER trg_audit_anime_review;');
                $triggersDisabled = false;
            }

            $this->db->transComplete();
        } catch (Throwable $e) {
            if ($triggersDisabled) {
                try {
                    $this->db->query('ALTER TABLE anitrack.app_user ENABLE TRIGGER trg_audit_app_user;');
                    $this->db->query('ALTER TABLE anitrack.anime_review ENABLE TRIGGER trg_audit_anime_review;');
                } catch (Throwable $ignored) {
                    // Transaksi akan rollback otomatis
                }
            }
            throw $e;
        }
    }

    /**
     * Memeriksa apakah user database aktif memiliki hak untuk menonaktifkan trigger tabel.
     */
    private function canToggleAuditTriggers(): bool
    {
        $row = $this->db->query(
            <<<'SQL'
                SELECT (
                    (SELECT rolsuper FROM pg_roles WHERE rolname = current_user)
                    OR EXISTS (
                        SELECT 1
                        FROM pg_tables
                        WHERE schemaname = 'anitrack'
                          AND tablename = 'anime_review'
                          AND tableowner = current_user
                    )
                ) AS can_toggle
            SQL
        )->getRowArray();

        return isset($row['can_toggle']) && ($row['can_toggle'] === true || $row['can_toggle'] === 't');
    }

    /**
     * Menghitung jumlah ulasan dummy yang sudah ada untuk daftar anime kurasi.
     *
     * @param array<int, int> $animeIds
     * @return array<int, int>
     */
    private function fetchExistingDummyReviewCounts(array $animeIds): array
    {
        $idListSql = implode(', ', array_map('intval', $animeIds));
        $rows      = $this->db->query(
            <<<SQL
                SELECT r.anime_id, COUNT(*) AS cnt
                FROM anitrack.anime_review r
                JOIN anitrack.app_user u ON u.user_id = r.user_id
                WHERE r.anime_id IN ({$idListSql})
                  AND u.email LIKE ?
                GROUP BY r.anime_id
            SQL,
            ['%' . self::DUMMY_EMAIL_DOMAIN]
        )->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['anime_id']] = (int) $row['cnt'];
        }

        return $map;
    }

    /**
     * Mengambil daftar akun dummy yang sudah ada di DB berdasarkan email.
     *
     * @return array<string, array{user_id: int, username: string}>
     */
    private function fetchDummyUsersByEmail(): array
    {
        $rows = $this->db->query(
            'SELECT user_id, username, email FROM anitrack.app_user WHERE email LIKE ? ORDER BY user_id ASC',
            ['%' . self::DUMMY_EMAIL_DOMAIN]
        )->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['email']] = [
                'user_id'  => (int) $row['user_id'],
                'username' => (string) $row['username'],
            ];
        }

        return $map;
    }

    /**
     * Mengambil pasangan `user_id:anime_id` yang sudah ada agar tidak melanggar constraint UNIQUE.
     *
     * @param array<int, int> $animeIds
     * @return array<string, bool>
     */
    private function fetchExistingReviewPairs(array $animeIds): array
    {
        $idListSql = implode(', ', array_map('intval', $animeIds));
        $rows      = $this->db->query(
            "SELECT user_id, anime_id FROM anitrack.anime_review WHERE anime_id IN ({$idListSql})"
        )->getResultArray();

        $pairs = [];
        foreach ($rows as $row) {
            $pairs[((int) $row['user_id']) . ':' . ((int) $row['anime_id'])] = true;
        }

        return $pairs;
    }

    /**
     * Menghasilkan 640 profil akun pengulas komunitas Indonesia yang unik dan natural.
     *
     * @return array<int, array{username: string, email: string, gender: string, location: string, join_date: string, bio: ?string, tier: int}>
     */
    private function generateDummyProfiles(): array
    {
        $firstNamesMale = [
            'raka', 'dimas', 'arif', 'rizky', 'farhan', 'bayu', 'ilham', 'bagas',
            'fajar', 'galih', 'hendra', 'kevin', 'luthfi', 'naufal', 'pandu', 'reza',
            'satria', 'teguh', 'wahyu', 'yusuf', 'aditya', 'bima', 'candra', 'dika',
            'eko', 'fikri', 'gilang', 'hafiz', 'irfan', 'joko', 'kurnia', 'maulana',
            'nico', 'oka', 'pratama', 'rafi', 'sigit', 'taufik', 'vicky', 'wildan',
        ];

        $firstNamesFemale = [
            'nadia', 'siti', 'putri', 'cindy', 'tasya', 'dewi', 'amalia', 'bella',
            'citra', 'dina', 'elsa', 'fitri', 'gita', 'hana', 'indah', 'jessica',
            'karin', 'laras', 'maya', 'nisa', 'olivia', 'puspa', 'qory', 'rachel',
            'salma', 'tiara', 'utami', 'vina', 'wulan', 'yuni', 'zahra', 'aisyah',
            'bunga', 'clara', 'dinda', 'fani', 'intan', 'keisha', 'melati', 'nabila',
        ];

        $suffixes = [
            'wijaya', 'pratama', 'saputra', 'hidayat', 'santoso', 'ramadhan', 'nugroho', 'kusuma',
            'permata', 'lestari', 'siregar', 'nasution', 'harahap', 'lubis', 'sinaga', 'simanjuntak',
            'tampubolon', 'hutabarat', 'situmorang', 'ginting', 'sembiring', 'tarigan', 'panggabean', 'marpaung',
            'kun', 'chan', 'senpai', 'nime', 'sora', 'kuro', 'shiro', 'ryu',
            'ren', 'yuki', 'akira', 'haru', 'medan', 'sumut', 'id', 'archive',
        ];

        $locations = [
            'Medan', 'Medan', 'Medan', 'Medan Johor', 'Medan Selayang', 'Medan Baru',
            'Binjai', 'Deli Serdang', 'Pematangsiantar', 'Tebing Tinggi', 'Lubuk Pakam',
            'Jakarta', 'Bandung', 'Surabaya', 'Yogyakarta', 'Semarang', 'Makassar',
            'Palembang', 'Pekanbaru', 'Padang', 'Batam', 'Denpasar', 'Malang', 'Bogor',
        ];

        $bios = [
            'Penikmat anime klasik sampai rilisan musiman. Suka bahas penulisan karakter dan pacing cerita.',
            'Nonton anime sepulang kerja, paling betah sama genre slice of life dan drama yang hangat.',
            'Kolektor soundtrack anime dan penggemar film layar lebar Jepang di bioskop Medan.',
            'Suka maraton anime pendek 12 episode di akhir pekan sambil ngopi.',
            'Menulis ulasan jujur versi penonton santai, tanpa spoiler berlebihan.',
            'Penggemar animasi studio klasik, aksi koreografi rapi, dan plot twist yang masuk akal.',
            'Sering cari rekomendasi tontonan dari ulasan komunitas sebelum mulai maraton.',
            'Fokus menilai dari kualitas cerita, pengembangan karakter, dan atmosfer musik latarnya.',
            'Anak rantau di Medan yang hobi nonton film anime bareng teman tiap ada penayangan baru.',
            'Suka anime misteri, thriller psikologis, dan sci-fi yang bikin mikir setelah tamat.',
            'Catat tontonan biar gak lupa sudah sampai episode berapa.',
            null,
            null,
        ];

        $profiles      = [];
        $usedUsernames = [];
        $seq           = 1;

        foreach (self::LEVEL_TIERS as $tier => $cfg) {
            for ($i = 0; $i < $cfg['count']; $i++) {
                $isFemale   = (mt_rand(0, 1) === 1);
                $firstPool  = $isFemale ? $firstNamesFemale : $firstNamesMale;
                $firstName  = $firstPool[mt_rand(0, count($firstPool) - 1)];
                $suffix     = $suffixes[mt_rand(0, count($suffixes) - 1)];
                $numTag     = str_pad((string) (($seq * 7 + mt_rand(1, 89)) % 99 + 1), 2, '0', STR_PAD_LEFT);
                $username   = sprintf('%s_%s%s', $firstName, $suffix, $numTag);

                // Pastikan benar-benar unik di antara seluruh 640 akun dummy
                while (isset($usedUsernames[$username])) {
                    $seq++;
                    $username = sprintf('%s_%s%d', $firstName, $suffix, $seq);
                }
                $usedUsernames[$username] = true;

                // Tanggal gabung tersebar realistis antara Jan 2024 hingga Jan 2026
                $joinTs   = mt_rand(strtotime('2024-01-10'), strtotime('2026-01-25'));
                $joinDate = date('Y-m-d', $joinTs);

                $profiles[] = [
                    'username'  => $username,
                    'email'     => $username . self::DUMMY_EMAIL_DOMAIN,
                    'gender'    => $isFemale ? 'Female' : 'Male',
                    'location'  => $locations[mt_rand(0, count($locations) - 1)],
                    'join_date' => $joinDate,
                    'bio'       => $bios[mt_rand(0, count($bios) - 1)],
                    'tier'      => $tier,
                ];

                $seq++;
            }
        }

        return $profiles;
    }

    /**
     * Membagikan total kuota ulasan ke seluruh akun dummy sehingga:
     * - Jumlah kuota seluruh akun == `$totalNeeded`
     * - Setiap akun selalu berada dalam rentang `[minReviews, maxReviews]` tier-nya
     *   (Lv. 1: 1-3, Lv. 2: 4-7, Lv. 3: 9-15, Lv. 4: 17-24) -> MUSTAHIL mencapai Lv. 5/6!
     *
     * @param array<int, array<string, mixed>> $profiles
     * @return array<int, int>
     */
    private function allocateReviewQuotas(array $profiles, int $totalNeeded): array
    {
        $quotas  = [];
        $current = 0;

        // Mulai dengan nilai acak di dalam rentang aman tiap tier
        foreach ($profiles as $idx => $profile) {
            $cfg          = self::LEVEL_TIERS[$profile['tier']];
            $q            = mt_rand($cfg['minReviews'], $cfg['maxReviews']);
            $quotas[$idx] = $q;
            $current     += $q;
        }

        $indices = array_keys($profiles);

        // Sesuaikan naik jika masih kurang dari totalNeeded (tetap <= maxReviews tier)
        $safetyGuard = 0;
        while ($current < $totalNeeded && $safetyGuard < 20000) {
            $safetyGuard++;
            $idx = $indices[mt_rand(0, count($indices) - 1)];
            $max = self::LEVEL_TIERS[$profiles[$idx]['tier']]['maxReviews'];
            if ($quotas[$idx] < $max) {
                $quotas[$idx]++;
                $current++;
            }
        }

        // Sesuaikan turun jika melebihi totalNeeded (tetap >= minReviews tier)
        $safetyGuard = 0;
        while ($current > $totalNeeded && $safetyGuard < 20000) {
            $safetyGuard++;
            $idx = $indices[mt_rand(0, count($indices) - 1)];
            $min = self::LEVEL_TIERS[$profiles[$idx]['tier']]['minReviews'];
            if ($quotas[$idx] > $min) {
                $quotas[$idx]--;
                $current--;
            }
        }

        if ($current !== $totalNeeded) {
            throw new RuntimeException(
                sprintf('Alokasi kuota ulasan dummy tidak seimbang (%d vs %d).', $current, $totalNeeded)
            );
        }

        return $quotas;
    }

    /**
     * Memilih `$neededCount` pengulas unik untuk satu anime dengan prioritas sisa kuota terbanyak
     * dicampur sedikit pengacakan agar sebaran level Lv.1-Lv.4 di setiap anime terlihat alami.
     *
     * @param array<int, array<string, mixed>> $reviewers
     * @param array<string, bool>              $existingPairs
     * @return array<int, int>
     */
    private function pickReviewersForAnime(
        array $reviewers,
        int $animeId,
        int $neededCount,
        array $existingPairs
    ): array {
        $candidates = [];

        foreach ($reviewers as $idx => $reviewer) {
            if ($reviewer['remaining'] <= 0) {
                continue;
            }
            $pairKey = $reviewer['user_id'] . ':' . $animeId;
            if (isset($existingPairs[$pairKey])) {
                continue;
            }

            // Skor prioritas = sisa kuota * 10 + noise acak (0..18) agar level tercampur rata
            $candidates[] = [
                'idx'      => $idx,
                'priority' => ($reviewer['remaining'] * 10) + mt_rand(0, 18),
            ];
        }

        usort($candidates, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);

        $picked = [];
        foreach ($candidates as $cand) {
            $picked[] = $cand['idx'];
            if (count($picked) >= $neededCount) {
                break;
            }
        }

        return $picked;
    }

    /**
     * Menghasilkan rating 1..10 yang realistis mengikuti reputasi/skor referensi anime.
     */
    private function generateRealisticRating(float $baseScore): int
    {
        $center = max(4.5, min(9.3, $baseScore));
        $roll   = mt_rand(1, 100);

        // Variasi Gaussian sederhana: mayoritas di sekitar skor dasar, sebagian opini ekstrem wajar
        if ($roll <= 12) {
            $offset = mt_rand(-30, -15) / 10.0;
        } elseif ($roll <= 32) {
            $offset = mt_rand(-14, -5) / 10.0;
        } elseif ($roll <= 76) {
            $offset = mt_rand(-4, 6) / 10.0;
        } elseif ($roll <= 93) {
            $offset = mt_rand(7, 13) / 10.0;
        } else {
            $offset = mt_rand(14, 20) / 10.0;
        }

        return max(2, min(10, (int) round($center + $offset)));
    }

    /**
     * Menghasilkan judul & isi ulasan berbahasa Indonesia yang natural, variatif,
     * dan selalu >= 95 karakter agar memenuhi kriteria ulasan bermutu (+15 XP).
     *
     * @param array{anime_id: int, title: string, score: float, year: ?int, genres: array<int, string>} $anime
     * @return array{title: string, body: string}
     */
    private function generateIndonesianReview(array $anime, int $rating, int $userId): array
    {
        $title      = $anime['title'];
        $shortTitle = mb_strlen($title) > 46 ? mb_substr($title, 0, 43) . '...' : $title;
        $genres     = $anime['genres'];
        $genreLabel = implode(' dan ', array_slice($genres, 0, 2));
        $yearPhrase = $anime['year'] !== null ? " rilisan tahun {$anime['year']}" : '';

        if ($rating >= 9) {
            $titles = [
                "Salah satu tontonan {$genreLabel} terbaik yang pernah kutonton",
                "Pengalaman menonton {$shortTitle} yang sulit dilupakan",
                'Eksekusi cerita, visual, dan emosinya benar-benar matang',
                'Wajib masuk daftar tontonan utama penggemar anime',
                'Hampir tanpa celah dari episode awal sampai penutup',
                'Sangat berkesan dan layak ditonton ulang kapan saja',
                'Kualitas karakter dan penyutradaraannya kelas atas',
                'Bikin betah maraton tanpa terasa waktu berlalu',
            ];
            $openers = [
                "Awalnya cuma iseng coba menonton {$title}{$yearPhrase}, tetapi begitu masuk beberapa episode langsung terpikat dengan cara ceritanya dibangun.",
                "Jarang ada judul bergenre {$genreLabel} yang bisa menjaga kualitas konsisten seperti {$title}. Setiap episode selalu punya momen penting.",
                "Menonton {$title} memberikan pengalaman emosional yang terasa penuh. Atmosfer dunianya hidup dan sangat mudah diikuti sejak menit pertama.",
                "Untuk sebuah karya{$yearPhrase}, {$title} terasa sangat segar dan berani dalam mengolah konflik utamanya.",
                "Sudah cukup banyak anime {$genreLabel} yang kutonton, namun {$title} tetap menonjol berkat pengarahan adegan yang rapi dan penuh niat.",
            ];
            $middles = [
                'Pengembangan karakter utamanya berjalan alami tanpa terasa dipaksakan, sehingga setiap keputusan besar yang diambil benar-benar mengena.',
                'Perpaduan animasi yang luwes, tata warna yang kuat, serta musik latar yang tepat sasaran membuat adegan klimaksnya terasa merinding.',
                'Dialog antarkarakter ditulis dengan cerdas; momen santai dan ketegangan disusun seimbang sehingga ritme ceritanya tidak pernah kendur.',
                'Detail kecil yang diselipkan di paruh awal terbayar tuntas menjelang akhir cerita, bikin keseluruhan alur terasa sangat memuaskan.',
                'Penokohan karakter pendukungnya juga tidak sekadar tempelan, semuanya punya peran dan sudut pandang yang memperkaya konflik utama.',
            ];
            $closers = [
                'Sangat direkomendasikan buat siapa pun yang mencari tontonan berkualitas tinggi dan berkesan lama setelah selesai.',
                'Benar-benar layak mendapat skor tinggi dan pantas masuk jajaran favorit pribadi sepanjang masa.',
                'Kalau masih ragu mau mulai nonton, langsung tonton saja karena kualitas keseluruhannya sepadan dengan reputasinya.',
                'Setelah tamat pun rasanya masih teringat adegan-adegan ikoniknya. Tontonan wajib bagi penikmat anime.',
            ];
        } elseif ($rating >= 7) {
            $titles = [
                'Tontonan yang solid dan menghibur dari awal sampai akhir',
                "Cukup memuaskan bagi penikmat genre {$genreLabel}",
                'Ceritanya rapi meski ada beberapa bagian yang agak pelan',
                'Layak ditonton untuk mengisi waktu santai di akhir pekan',
                "Punya daya tarik kuat pada karakter {$shortTitle}",
                'Visual dan musiknya oke, alur ceritanya enak diikuti',
                'Menyenangkan dan punya banyak momen yang berkesan',
                'Rekomendasi aman kalau lagi cari anime yang seru',
            ];
            $openers = [
                "Secara keseluruhan {$title}{$yearPhrase} menawarkan pengalaman menonton yang sangat menyenangkan dan mudah dinikmati.",
                "Sebagai anime {$genreLabel}, {$title} tahu persis kekuatan utamanya dan berhasil mengeksekusinya dengan cukup konsisten.",
                "Baru selesai menamatkan {$title} minggu ini dan kesannya sangat positif. Premisnya sederhana tetapi digarap dengan rapi.",
                "Buat yang menyukai nuansa {$genreLabel}, {$title} adalah pilihan tontonan yang aman dan tidak mengecewakan.",
                "Mulai menonton {$title} karena rekomendasi teman, dan ternyata memang cukup seru untuk diikuti sampai episode terakhir.",
            ];
            $middles = [
                'Memang ada beberapa bagian di pertengahan yang temponya sedikit melambat, namun terbayar lunas saat konflik utamanya mulai memuncak.',
                'Interaksi antarkarakternya terasa hangat dan menghibur, ditambah kualitas animasi yang stabil di sebagian besar adegan penting.',
                'Musik pengiringnya cocok dengan suasana cerita, sementara desain visualnya masih sangat sedap dipandang sampai sekarang.',
                'Meski beberapa alur konfliknya masih bisa ditebak, cara penyampaiannya tetap mampu menjaga rasa penasaran penonton.',
                'Pengenalan dunia dan motivasi tokohnya cukup jelas sehingga penonton tidak perlu bersusah payah memahami arah ceritanya.',
            ];
            $closers = [
                'Bukan yang paling sempurna, tetapi jelas jauh di atas rata-rata dan sangat layak masuk daftar tontonan.',
                'Cocok ditonton santai maupun maraton. Aku pribadi cukup puas dengan penutup ceritanya.',
                'Secara keseluruhan sangat menghibur dan pantas diberi apresiasi lebih dari komunitas.',
                'Masih ada ruang perbaikan kecil di beberapa detail, namun pengalaman menontonnya tetap berkesan.',
            ];
        } elseif ($rating >= 5) {
            $titles = [
                'Idenya menarik, tetapi eksekusinya terasa naik turun',
                'Cukup oke untuk selingan, meski belum terlalu istimewa',
                'Punya momen bagus, sayang pacing ceritanya kurang stabil',
                'Tontonan standar yang cocok ditonton tanpa ekspektasi tinggi',
                'Beberapa episode seru, sisanya terasa agak klise',
                'Premis menjanjikan namun penyelesaiannya agak terburu-buru',
            ];
            $openers = [
                "Sebenarnya {$title}{$yearPhrase} punya konsep awal yang cukup menarik untuk ukuran anime {$genreLabel}.",
                "Menonton {$title} memberikan kesan yang campur aduk. Di satu sisi menghibur, di sisi lain ada beberapa bagian yang terasa kurang matang.",
                "Ekspektasiku terhadap {$title} awalnya cukup tinggi, tetapi setelah selesai ternyata kualitasnya cenderung biasa saja.",
                "Untuk tontonan ringan, {$title} masih bisa diikuti, meski tidak banyak adegan yang benar-benar membekas setelah tamat.",
            ];
            $middles = [
                'Paruh awalnya dibangun dengan cukup menjanjikan, tetapi memasuki pertengahan alurnya terasa melambat dan beberapa konflik berlalu terlalu cepat.',
                'Kualitas visual dan musiknya sebenarnya sudah cukup memadai, hanya saja pendalaman karakter pendukungnya terasa kurang maksimal.',
                'Ada beberapa episode yang benar-benar seru dan bikin semangat, namun sayangnya tidak konsisten sampai penutup.',
                'Dialog di beberapa bagian terasa agak bertele-tele, padahal konflik intinya bisa dieksekusi lebih ringkas dan tajam.',
            ];
            $closers = [
                'Tetap layak dicoba kalau memang penggemar berat genre ini, asalkan datang dengan ekspektasi yang santai.',
                'Masih bisa dinikmati sebagai tontonan selingan, walau kemungkinan besar bukan judul yang akan kutonton ulang.',
                'Cukup adil di angka menengah karena kelebihan dan kekurangannya terasa hampir seimbang.',
            ];
        } else {
            $titles = [
                'Sayang sekali potensinya tidak tergarap dengan baik',
                'Kurang cocok dengan seleraku karena alurnya membingungkan',
                'Terasa terlalu terburu-buru dan sulit membangun emosi',
                'Ekspektasi tidak terpenuhi meski konsep awalnya lumayan',
                'Pacing kurang rapi sehingga cukup berat untuk ditamatkan',
            ];
            $openers = [
                "Sudah berusaha memberi kesempatan pada {$title}{$yearPhrase}, tetapi sampai akhir tetap terasa kurang klik dengan penyampaiannya.",
                "Konsep {$genreLabel} pada {$title} sebenarnya punya peluang bagus, sayangnya arah ceritanya terasa kurang fokus sejak awal.",
                "Cukup berat menamatkan {$title} karena ritme ceritanya kurang terjaga dan motivasi beberapa karakter terasa membingungkan.",
            ];
            $middles = [
                'Banyak konflik dimunculkan berdekatan tanpa penjelasan yang cukup, sehingga momen dramatis yang seharusnya menyentuh malah terasa hambar.',
                'Transisi antaradegannya kadang terasa patah dan pengembangan tokohnya kurang meyakinkan dibandingkan judul sejenis.',
                'Beberapa keputusan karakter terasa tidak konsisten dengan sifat yang diperkenalkan di awal, membuat keterikatan emosi sulit terbangun.',
            ];
            $closers = [
                'Mungkin masih bisa menghibur sebagian penonton tertentu, tetapi untukku pribadi belum sesuai harapan.',
                'Semoga adaptasi atau karya berikutnya dari tema serupa bisa dieksekusi dengan naskah yang jauh lebih rapi.',
                'Tetap menghargai usaha tim produksinya, hanya saja secara cerita memang belum cocok untukku.',
            ];
        }

        // Gunakan variasi indeks agar dua pengulas pada anime yang sama jarang mendapat kalimat sama
        $pickTitle  = $titles[(mt_rand(0, count($titles) - 1) + $userId) % count($titles)];
        $pickOpen   = $openers[mt_rand(0, count($openers) - 1)];
        $pickMid    = $middles[mt_rand(0, count($middles) - 1)];
        $pickClose  = $closers[mt_rand(0, count($closers) - 1)];

        $reviewTitle = mb_substr($pickTitle, 0, 118);
        $reviewBody  = "{$pickOpen} {$pickMid} {$pickClose}";

        return [
            'title' => $reviewTitle,
            'body'  => $reviewBody,
        ];
    }

    /**
     * Menghasilkan waktu pembuatan ulasan yang realistis (setelah tanggal gabung user).
     */
    private function generateReviewTimestamp(string $joinDate): string
    {
        $minTs = max(strtotime($joinDate . ' 08:00:00'), strtotime('2026-02-01 00:00:00'));
        $maxTs = strtotime('2026-12-12 22:00:00');
        if ($minTs >= $maxTs) {
            $minTs = strtotime('2026-06-01 00:00:00');
        }

        return date('Y-m-d H:i:s+07', mt_rand($minTs, $maxTs));
    }

    /**
     * Menyisipkan reaksi "Bermanfaat" (`review_reaction`) secara terkontrol agar
     * total XP setiap pengulas dummy TETAP berada di bawah batas aman tier-nya
     * (dan tidak pernah mencapai Lv. 5 = 450 XP).
     *
     * @param array<int, int>                  $animeIds
     * @param array<int, array<string, mixed>> $reviewers
     */
    private function seedControlledHelpfulReactions(array $animeIds, array $reviewers): int
    {
        if (count($reviewers) < 5) {
            return 0;
        }

        $idListSql = implode(', ', array_map('intval', $animeIds));
        $reviews   = $this->db->query(
            <<<SQL
                SELECT r.review_id, r.user_id, r.created_at
                FROM anitrack.anime_review r
                JOIN anitrack.app_user u ON u.user_id = r.user_id
                WHERE r.anime_id IN ({$idListSql})
                  AND r.is_hidden = false
                  AND u.email LIKE ?
                ORDER BY r.review_id ASC
            SQL,
            ['%' . self::DUMMY_EMAIL_DOMAIN]
        )->getResultArray();

        if ($reviews === []) {
            return 0;
        }

        // Hitung baseline XP ulasan per author (setiap review dummy >= 80 karakter = 15 XP)
        $authorMaxXp     = [];
        $authorCurrentXp = [];
        $voterPool       = [];

        foreach ($reviewers as $rev) {
            $uid                   = (int) $rev['user_id'];
            $authorMaxXp[$uid]     = (int) $rev['max_xp'];
            $authorCurrentXp[$uid] = 0;
            $voterPool[]           = $uid;
        }

        foreach ($reviews as $rev) {
            $uid = (int) $rev['user_id'];
            if (isset($authorCurrentXp[$uid])) {
                $authorCurrentXp[$uid] += 15;
            }
        }

        $voterCount   = count($voterPool);
        $reactionRows = [];

        foreach ($reviews as $rev) {
            $authorId = (int) $rev['user_id'];
            if (! isset($authorMaxXp[$authorId])) {
                continue;
            }

            // Hanya ~35% ulasan yang mendapat tanda bermanfaat (1-3 reaksi) agar natural
            if (mt_rand(1, 100) > 35) {
                continue;
            }

            $desiredReactions = mt_rand(1, 3);
            $usedVoters       = [$authorId => true];

            for ($i = 0; $i < $desiredReactions; $i++) {
                // Pastikan +5 XP TIDAK pernah melewati plafon aman tier (dan pasti jauh di bawah 450 XP)
                if (($authorCurrentXp[$authorId] + 5) > $authorMaxXp[$authorId]) {
                    break;
                }

                $voterId = $voterPool[mt_rand(0, $voterCount - 1)];
                if (isset($usedVoters[$voterId])) {
                    continue;
                }

                $usedVoters[$voterId]       = true;
                $authorCurrentXp[$authorId] += 5;

                $reactionRows[] = [
                    (int) $rev['review_id'],
                    $voterId,
                    'HELPFUL',
                    (string) $rev['created_at'],
                ];
            }
        }

        if ($reactionRows === []) {
            return 0;
        }

        return $this->insertBatchIgnoreConflict(
            'anitrack.review_reaction',
            ['review_id', 'user_id', 'reaction_type', 'created_at'],
            $reactionRows,
            ['review_id', 'user_id'],
            250
        );
    }

    /**
     * Memanggil `anitrack.fn_recalc_anime_community_score()` dalam 1 blok PL/pgSQL
     * untuk seluruh daftar anime yang terdampak.
     *
     * @param array<int, int> $animeIds
     */
    private function recalculateCommunityScores(array $animeIds): void
    {
        if ($animeIds === []) {
            return;
        }

        $idListSql = implode(', ', array_map('intval', $animeIds));
        $this->db->query(
            <<<SQL
                DO $$
                DECLARE
                    v_aid integer;
                BEGIN
                    FOR v_aid IN SELECT unnest(ARRAY[{$idListSql}]::integer[]) LOOP
                        PERFORM * FROM anitrack.fn_recalc_anime_community_score(v_aid);
                    END LOOP;
                END;
                $$;
            SQL
        );
    }

    /**
     * Menghitung ulang XP dan Level seluruh akun dummy melalui fungsi resmi
     * `anitrack.fn_recalc_user_xp()` dan memvalidasi tidak ada satu pun yang mencapai Level 5 atau 6.
     */
    private function recalculateDummyUsersXp(): void
    {
        $pattern = $this->db->escape('%' . self::DUMMY_EMAIL_DOMAIN);
        $this->db->query(
            <<<SQL
                DO $$
                DECLARE
                    v_uid integer;
                BEGIN
                    FOR v_uid IN
                        SELECT user_id
                        FROM anitrack.app_user
                        WHERE email LIKE {$pattern}
                    LOOP
                        PERFORM * FROM anitrack.fn_recalc_user_xp(v_uid);
                    END LOOP;
                END;
                $$;
            SQL
        );

        // Penjaga keras (safety guard): pastikan nol akun dummy mencapai Level 5 atau 6
        $overLevel = $this->db->query(
            'SELECT COUNT(*) AS cnt FROM anitrack.app_user WHERE email LIKE ? AND (level >= 5 OR xp >= 450)',
            ['%' . self::DUMMY_EMAIL_DOMAIN]
        )->getRowArray();

        if (((int) ($overLevel['cnt'] ?? 0)) > 0) {
            throw new RuntimeException(
                'Validasi gagal: ditemukan akun dummy yang mencapai Level 5/6 (>= 450 XP).'
            );
        }
    }
}
