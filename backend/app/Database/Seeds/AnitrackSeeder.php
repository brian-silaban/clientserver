<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;

/**
 * Seeder Database AniTrack (db_anitrack - schema anitrack)
 *
 * Mengisi seluruh data katalog yang selaras dengan database aktif `db_anitrack`:
 * - Tabel referensi (`media_type`, `age_rating`, `watch_status`, `genre`, `company`).
 * - 407 judul anime lengkap dengan sinopsis Bahasa Indonesia & ID trailer YouTube.
 * - Relasi & metadata (`anime_genre`, `anime_company`, `anime_synonym`, `anime_theme`).
 * - Karakter & pengisi suara (`character`, `voice_actor`, `anime_character`).
 *
 * Aman dijalankan berulang kali (`ON CONFLICT DO NOTHING` / backfill NULL-only untuk
 * `synopsis` & `trailer_youtube_id`) dan otomatis menyelaraskan seluruh sequence ID.
 */
class AnitrackSeeder extends BasePostgresSeeder
{
    /**
     * Grup koneksi database target pada app/Config/Database.php.
     *
     * @var non-empty-string
     */
    protected $DBGroup = 'default';

    /**
     * Menjalankan proses pengisian data anitrack secara berurutan sesuai relasi Foreign Key.
     */
    public function run(): void
    {
        $dataset       = require __DIR__ . '/Data/anitrack_data.php';
        $characterData = require __DIR__ . '/Data/anitrack_characters_data.php';

        if (is_cli() && ! $this->silent) {
            CLI::write('[AniTrackSeeder] Mengisi katalog lengkap db_anitrack (schema anitrack)...', 'yellow');
        }

        $this->db->transException(true)->transStart();

        // Set konteks audit & RLS agar perubahan dari seeder tercatat rapi sebagai 'seeder'
        $this->db->query("SELECT set_config('app.user_id', 'seeder', true)");
        $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

        // 1. Tabel referensi utama (harus diisi sebelum tabel anak)
        $insertedMediaType = $this->insertBatchIgnoreConflict(
            'anitrack.media_type',
            ['type_id', 'type_name'],
            $dataset['media_type']
        );
        $this->logSeedSummary('anitrack.media_type', count($dataset['media_type']), $insertedMediaType);

        $insertedAgeRating = $this->insertBatchIgnoreConflict(
            'anitrack.age_rating',
            ['rating_id', 'rating_code', 'description'],
            $dataset['age_rating']
        );
        $this->logSeedSummary('anitrack.age_rating', count($dataset['age_rating']), $insertedAgeRating);

        $insertedWatchStatus = $this->insertBatchIgnoreConflict(
            'anitrack.watch_status',
            ['status_id', 'status_name'],
            $dataset['watch_status']
        );
        $this->logSeedSummary('anitrack.watch_status', count($dataset['watch_status']), $insertedWatchStatus);

        $insertedGenre = $this->insertBatchIgnoreConflict(
            'anitrack.genre',
            ['genre_id', 'genre_name'],
            $dataset['genre']
        );
        $this->logSeedSummary('anitrack.genre', count($dataset['genre']), $insertedGenre);

        $insertedCompany = $this->insertBatchIgnoreConflict(
            'anitrack.company',
            ['company_id', 'company_name'],
            $dataset['company'],
            [],
            200
        );
        $this->logSeedSummary('anitrack.company', count($dataset['company']), $insertedCompany);

        // 2. Tabel inti katalog anime (407 judul termasuk sinopsis & trailer_youtube_id)
        $animeColumns = [
            'anime_id', 'title', 'title_english', 'title_japanese', 'image_url',
            'type_id', 'source', 'episodes', 'status', 'aired_from', 'aired_to',
            'duration_min', 'rating_id', 'score', 'scored_by', 'score_rank',
            'popularity', 'members', 'favorites', 'background',
            'premiered_season', 'premiered_year', 'broadcast',
            'synopsis', 'trailer_youtube_id',
        ];

        $affectedAnime = $this->upsertAnimeCatalog($animeColumns, $dataset['anime'], 25);
        $this->logSeedSummary('anitrack.anime', count($dataset['anime']), $affectedAnime);

        // 3. Tabel relasi & metadata katalog anime
        $insertedAnimeGenre = $this->insertBatchIgnoreConflict(
            'anitrack.anime_genre',
            ['anime_id', 'genre_id'],
            $dataset['anime_genre'],
            [],
            250
        );
        $this->logSeedSummary('anitrack.anime_genre', count($dataset['anime_genre']), $insertedAnimeGenre);

        $insertedAnimeCompany = $this->insertBatchIgnoreConflict(
            'anitrack.anime_company',
            ['anime_id', 'company_id', 'role'],
            $dataset['anime_company'],
            [],
            250
        );
        $this->logSeedSummary('anitrack.anime_company', count($dataset['anime_company']), $insertedAnimeCompany);

        $insertedAnimeSynonym = $this->insertBatchIgnoreConflict(
            'anitrack.anime_synonym',
            ['synonym_id', 'anime_id', 'synonym'],
            $dataset['anime_synonym'],
            [],
            200
        );
        $this->logSeedSummary('anitrack.anime_synonym', count($dataset['anime_synonym']), $insertedAnimeSynonym);

        $insertedAnimeTheme = $this->insertBatchIgnoreConflict(
            'anitrack.anime_theme',
            ['theme_id', 'anime_id', 'theme_kind', 'theme_no', 'theme_title', 'artist', 'episodes_used'],
            $dataset['anime_theme'],
            [],
            200
        );
        $this->logSeedSummary('anitrack.anime_theme', count($dataset['anime_theme']), $insertedAnimeTheme);

        // 4. Tabel karakter & pengisi suara (seiyuu) 3NF
        $insertedCharacters = $this->insertBatchIgnoreConflict(
            'anitrack.character',
            ['character_id', 'name', 'image_url'],
            $characterData['character'],
            ['character_id'],
            250
        );
        $this->logSeedSummary('anitrack.character', count($characterData['character']), $insertedCharacters);

        $insertedVoiceActors = $this->insertBatchIgnoreConflict(
            'anitrack.voice_actor',
            ['va_id', 'name', 'language', 'image_url'],
            $characterData['voice_actor'],
            ['va_id'],
            250
        );
        $this->logSeedSummary('anitrack.voice_actor', count($characterData['voice_actor']), $insertedVoiceActors);

        $insertedAnimeCharacters = $this->insertBatchIgnoreConflict(
            'anitrack.anime_character',
            ['anime_id', 'character_id', 'va_id', 'role', 'display_order'],
            $characterData['anime_character'],
            ['anime_id', 'character_id'],
            250
        );
        $this->logSeedSummary(
            'anitrack.anime_character',
            count($characterData['anime_character']),
            $insertedAnimeCharacters
        );

        // 5. Sinkronisasi seluruh sequence agar operasi INSERT/POST baru tidak bentrok ID
        $this->syncSequence('anitrack.age_rating_rating_id_seq', 'anitrack.age_rating', 'rating_id', 6);
        $this->syncSequence('anitrack.anime_anime_id_seq', 'anitrack.anime', 'anime_id', 65077);
        $this->syncSequence('anitrack.anime_synonym_synonym_id_seq', 'anitrack.anime_synonym', 'synonym_id', 768);
        $this->syncSequence('anitrack.anime_theme_theme_id_seq', 'anitrack.anime_theme', 'theme_id', 1036);
        $this->syncSequence('anitrack.company_company_id_seq', 'anitrack.company', 'company_id', 1398);
        $this->syncSequence('anitrack.genre_genre_id_seq', 'anitrack.genre', 'genre_id', 43);
        $this->syncSequence('anitrack.media_type_type_id_seq', 'anitrack.media_type', 'type_id', 6);

        $this->db->transComplete();
    }

    /**
     * Menyisipkan katalog anime secara idempoten dan mengisi `synopsis`/`trailer_youtube_id`
     * hanya apabila kolom tersebut masih kosong (`NULL`) pada baris yang sudah ada.
     *
     * @param array<int, string> $columns   Daftar kolom tabel anitrack.anime.
     * @param array<int, array>  $rows      Data baris anime.
     * @param int                $chunkSize Jumlah baris per batch.
     */
    private function upsertAnimeCatalog(array $columns, array $rows, int $chunkSize = 25): int
    {
        if ($rows === []) {
            return 0;
        }

        $columnList    = implode(', ', $columns);
        $totalAffected = 0;

        foreach (array_chunk($rows, $chunkSize) as $chunk) {
            $valueGroups = [];

            foreach ($chunk as $row) {
                $escapedValues = [];

                foreach ($row as $value) {
                    $escapedValues[] = $this->db->escape($value);
                }

                $valueGroups[] = '(' . implode(', ', $escapedValues) . ')';
            }

            $sql = sprintf(
                'INSERT INTO anitrack.anime (%s) VALUES %s '
                . 'ON CONFLICT (anime_id) DO UPDATE SET '
                . 'synopsis = COALESCE(anitrack.anime.synopsis, EXCLUDED.synopsis), '
                . 'trailer_youtube_id = COALESCE(anitrack.anime.trailer_youtube_id, EXCLUDED.trailer_youtube_id) '
                . 'WHERE (anitrack.anime.synopsis IS NULL AND EXCLUDED.synopsis IS NOT NULL) '
                . 'OR (anitrack.anime.trailer_youtube_id IS NULL AND EXCLUDED.trailer_youtube_id IS NOT NULL);',
                $columnList,
                implode(', ', $valueGroups)
            );

            $this->db->query($sql);
            $totalAffected += $this->db->affectedRows();
        }

        return $totalAffected;
    }
}
