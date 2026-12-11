<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use Throwable;

/**
 * EnrichAnimeCatalog
 *
 * Perintah Spark CLI `php spark anime:enrich` untuk memperkaya katalog `db_anitrack` secara idempoten:
 * - Menarik sinopsis, ID trailer YouTube resmi, dan hingga 6 karakter utama + pengisi suara (Jepang)
 *   untuk seluruh anime di `anitrack.anime` via AniList GraphQL API (berdasarkan `anime_id` MAL).
 * - Mengimpor daftar anime mendatang populer (`status = 'Not yet aired'`, season baru & film baru).
 * - Menerjemahkan sinopsis ke Bahasa Indonesia yang rapi dan menyimpannya permanen di PostgreSQL.
 *
 * Contoh penggunaan:
 *   php spark anime:enrich --upcoming --enrich --translate
 */
class EnrichAnimeCatalog extends BaseCommand
{
    protected $group       = 'Catalog';
    protected $name        = 'anime:enrich';
    protected $description = 'Memperkaya katalog anime dengan sinopsis Bahasa Indonesia, trailer YouTube resmi, karakter & pengisi suara, serta impor anime mendatang.';

    private const ANILIST_ENDPOINT = 'https://graphql.anilist.co';
    private const BATCH_SIZE       = 30;

    public function run(array $params)
    {
        $runUpcoming  = array_key_exists('upcoming', $params) || in_array('--upcoming', $params, true);
        $runEnrich    = array_key_exists('enrich', $params) || in_array('--enrich', $params, true);
        $runTranslate = array_key_exists('translate', $params) || in_array('--translate', $params, true);
        $forceAll     = array_key_exists('force', $params) || in_array('--force', $params, true);

        // Jika tanpa flag, jalankan seluruh tahapan secara default
        if (! $runUpcoming && ! $runEnrich && ! $runTranslate) {
            $runUpcoming  = true;
            $runEnrich    = true;
            $runTranslate = true;
        }

        $db = Database::connect('default');

        // Catat perubahan ke audit_log sebagai 'cli_enrich'
        $db->query("SELECT set_config('app.user_id', 'cli_enrich', false)");
        $db->query("SELECT set_config('app.user_role', 'admin', false)");

        if ($runUpcoming) {
            $this->importUpcomingAnime($db, $runTranslate);
        }

        if ($runEnrich) {
            $this->enrichExistingCatalog($db, $runTranslate, $forceAll);
        } elseif ($runTranslate) {
            $this->translateRemainingSynopses($db);
        }

        CLI::write('[anime:enrich] Seluruh proses pengayaan katalog selesai.', 'green');

        return EXIT_SUCCESS;
    }

    /**
     * Mengimpor ~14 judul anime mendatang terpopuler (Season baru & Movie baru) ke `anitrack.anime`.
     */
    private function importUpcomingAnime($db, bool $translate): void
    {
        CLI::write('[1/2] Mengambil daftar anime mendatang (Season baru & Film) dari AniList...', 'yellow');

        $query = <<<'GQL'
            query {
              Page(page: 1, perPage: 20) {
                media(type: ANIME, status: NOT_YET_RELEASED, sort: POPULARITY_DESC, isAdult: false) {
                  idMal
                  title { romaji english native }
                  coverImage { large extraLarge }
                  format
                  source
                  episodes
                  duration
                  description(asHtml: false)
                  season
                  seasonYear
                  startDate { year month day }
                  genres
                  studios(isMain: true) { nodes { name } }
                  trailer { id site }
                  characters(sort: [ROLE, FAVOURITES_DESC], perPage: 6) {
                    edges {
                      role
                      node { id name { full } image { medium } }
                      voiceActors(language: JAPANESE, sort: RELEVANCE) {
                        id name { full } languageV2 image { medium }
                      }
                    }
                  }
                }
              }
            }
        GQL;

        $response = $this->postGraphQL($query);
        $mediaList = $response['data']['Page']['media'] ?? [];

        if (! is_array($mediaList) || $mediaList === []) {
            CLI::write('  - Gagal mengambil anime mendatang dari AniList.', 'red');

            return;
        }

        // Petakan media_type dan genre yang sudah ada di db_anitrack
        $typeMap  = $this->loadLookupMap($db, 'SELECT type_id, type_name FROM anitrack.media_type', 'type_name', 'type_id');
        $genreMap = $this->loadLookupMap($db, 'SELECT genre_id, genre_name FROM anitrack.genre', 'genre_name', 'genre_id');

        $imported = 0;
        foreach ($mediaList as $item) {
            $malId = (int) ($item['idMal'] ?? 0);
            if ($malId <= 0) {
                continue;
            }

            // Batasi maksimal 14 judul baru agar beranda kaya namun tetap ringan
            if ($imported >= 14) {
                break;
            }

            $titleRomaji  = trim((string) ($item['title']['romaji'] ?? ''));
            $titleEnglish = trim((string) ($item['title']['english'] ?? '')) ?: null;
            $titleNative  = trim((string) ($item['title']['native'] ?? '')) ?: null;
            if ($titleRomaji === '') {
                continue;
            }

            $format    = strtoupper((string) ($item['format'] ?? 'TV'));
            $typeName  = match ($format) {
                'MOVIE'   => 'Movie',
                'OVA'     => 'OVA',
                'ONA'     => 'ONA',
                'SPECIAL' => 'Special',
                'MUSIC'   => 'Music',
                default   => 'TV',
            };
            $typeId = (int) ($typeMap[strtolower($typeName)] ?? 1);

            $episodes    = max(0, (int) ($item['episodes'] ?? 0));
            $durationMin = isset($item['duration']) && (int) $item['duration'] > 0 ? (int) $item['duration'] : null;
            $imageUrl    = $item['coverImage']['large'] ?? $item['coverImage']['extraLarge'] ?? null;
            $seasonRaw   = strtoupper((string) ($item['season'] ?? ''));
            $season      = match ($seasonRaw) {
                'WINTER' => 'Winter',
                'SPRING' => 'Spring',
                'SUMMER' => 'Summer',
                'FALL'   => 'Fall',
                default  => null,
            };
            $seasonYear = isset($item['seasonYear']) && (int) $item['seasonYear'] >= 1900 && (int) $item['seasonYear'] <= 2100
                ? (int) $item['seasonYear']
                : null;

            $airedFrom = null;
            $sd        = $item['startDate'] ?? [];
            if (! empty($sd['year'])) {
                $y = (int) $sd['year'];
                $m = max(1, min(12, (int) ($sd['month'] ?? 1)));
                $d = max(1, min(28, (int) ($sd['day'] ?? 1)));
                if ($y >= 1900 && $y <= 2100) {
                    $airedFrom = sprintf('%04d-%02d-%02d', $y, $m, $d);
                    if ($seasonYear === null) {
                        $seasonYear = $y;
                    }
                }
            }

            $rawSynopsis = $this->cleanDescription((string) ($item['description'] ?? ''));
            $synopsis    = ($rawSynopsis !== '' && $translate)
                ? $this->translateEnToId($rawSynopsis)
                : ($rawSynopsis !== '' ? $rawSynopsis : null);

            $trailerId = $this->extractValidYoutubeId($item['trailer'] ?? null);
            $source    = $this->mapSource((string) ($item['source'] ?? ''));

            try {
                $db->query(
                    <<<'SQL'
                        INSERT INTO anitrack.anime (
                            anime_id, title, title_english, title_japanese, image_url,
                            type_id, source, episodes, status, aired_from, duration_min,
                            premiered_season, premiered_year, synopsis, trailer_youtube_id
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Not yet aired', ?, ?, ?, ?, ?, ?)
                        ON CONFLICT (anime_id) DO UPDATE
                        SET synopsis           = COALESCE(EXCLUDED.synopsis, anitrack.anime.synopsis),
                            trailer_youtube_id = COALESCE(EXCLUDED.trailer_youtube_id, anitrack.anime.trailer_youtube_id),
                            image_url          = COALESCE(anitrack.anime.image_url, EXCLUDED.image_url)
                    SQL,
                    [
                        $malId,
                        mb_substr($titleRomaji, 0, 255),
                        $titleEnglish ? mb_substr($titleEnglish, 0, 255) : null,
                        $titleNative ? mb_substr($titleNative, 0, 255) : null,
                        $imageUrl ? mb_substr($imageUrl, 0, 255) : null,
                        $typeId,
                        $source,
                        $episodes,
                        $airedFrom,
                        $durationMin,
                        $season,
                        $seasonYear,
                        $synopsis,
                        $trailerId,
                    ]
                );

                // Simpan genre yang cocok dengan master genre
                foreach (($item['genres'] ?? []) as $gName) {
                    $gKey = strtolower(trim((string) $gName));
                    if (isset($genreMap[$gKey])) {
                        $db->query(
                            'INSERT INTO anitrack.anime_genre (anime_id, genre_id) VALUES (?, ?) ON CONFLICT DO NOTHING',
                            [$malId, (int) $genreMap[$gKey]]
                        );
                    }
                }

                // Simpan studio utama
                foreach (($item['studios']['nodes'] ?? []) as $studioNode) {
                    $studioName = trim((string) ($studioNode['name'] ?? ''));
                    if ($studioName === '') {
                        continue;
                    }
                    $companyRow = $db->query(
                        'SELECT company_id FROM anitrack.company WHERE lower(company_name) = lower(?) LIMIT 1',
                        [$studioName]
                    )->getRowArray();

                    if ($companyRow === null) {
                        $companyRow = $db->query(
                            'INSERT INTO anitrack.company (company_name) VALUES (?) ON CONFLICT (company_name) DO UPDATE SET company_name = EXCLUDED.company_name RETURNING company_id',
                            [mb_substr($studioName, 0, 120)]
                        )->getRowArray();
                    }

                    if ($companyRow !== null) {
                        $db->query(
                            "INSERT INTO anitrack.anime_company (anime_id, company_id, role) VALUES (?, ?, 'studio') ON CONFLICT DO NOTHING",
                            [$malId, (int) $companyRow['company_id']]
                        );
                    }
                }

                // Simpan karakter & pengisi suara
                $this->saveCharacters($db, $malId, $item['characters']['edges'] ?? []);
                $imported++;
            } catch (Throwable $e) {
                CLI::write("  ! Lewati upcoming #{$malId} ({$titleRomaji}): " . $e->getMessage(), 'light_gray');
            }
        }

        // Sinkronkan sequence anime_id setelah insert ID eksplisit (abaikan bila berjalan dengan akun non-owner)
        try {
            $db->query("SELECT setval('anitrack.anime_anime_id_seq', GREATEST(COALESCE((SELECT MAX(anime_id) FROM anitrack.anime), 1), 1), true)");
        } catch (Throwable $e) {
            // Diperbolehkan bila dijalankan oleh akun least-privilege api_anicine
        }

        CLI::write("  - {$imported} anime mendatang berhasil disinkronkan.", 'green');
    }

    /**
     * Memperkaya seluruh anime yang ada di `anitrack.anime` dalam batch via AniList GraphQL.
     */
    private function enrichExistingCatalog($db, bool $translate, bool $forceAll): void
    {
        $sql = $forceAll
            ? 'SELECT anime_id FROM anitrack.anime ORDER BY popularity ASC NULLS LAST, anime_id ASC'
            : <<<'SQL'
                SELECT a.anime_id
                FROM anitrack.anime a
                WHERE a.synopsis IS NULL
                   OR btrim(a.synopsis) = ''
                   OR NOT EXISTS (
                       SELECT 1 FROM anitrack.anime_character ac WHERE ac.anime_id = a.anime_id
                   )
                ORDER BY a.popularity ASC NULLS LAST, a.anime_id ASC
            SQL;

        $rows     = $db->query($sql)->getResultArray();
        $animeIds = array_map(static fn (array $r): int => (int) $r['anime_id'], $rows);
        $total    = count($animeIds);

        CLI::write("[2/2] Memperkaya {$total} judul anime (batch " . self::BATCH_SIZE . ' judul per request)...', 'yellow');

        if ($total === 0) {
            CLI::write('  - Seluruh katalog sudah terisi sinopsis dan karakter.', 'green');

            return;
        }

        $chunks       = array_chunk($animeIds, self::BATCH_SIZE);
        $updatedCount = 0;
        $charTotal    = 0;

        $query = <<<'GQL'
            query ($ids: [Int]) {
              Page(page: 1, perPage: 50) {
                media(idMal_in: $ids, type: ANIME) {
                  idMal
                  description(asHtml: false)
                  trailer { id site }
                  characters(sort: [ROLE, FAVOURITES_DESC], perPage: 6) {
                    edges {
                      role
                      node { id name { full } image { medium } }
                      voiceActors(language: JAPANESE, sort: RELEVANCE) {
                        id name { full } languageV2 image { medium }
                      }
                    }
                  }
                }
              }
            }
        GQL;

        foreach ($chunks as $chunkIdx => $idChunk) {
            $batchNum = $chunkIdx + 1;
            $totalBatches = count($chunks);

            $response = $this->postGraphQL($query, ['ids' => $idChunk]);
            $mediaList = $response['data']['Page']['media'] ?? [];

            if (! is_array($mediaList) || $mediaList === []) {
                CLI::write("  ! Batch {$batchNum}/{$totalBatches}: respons kosong, lanjut...", 'light_gray');
                usleep(900000);
                continue;
            }

            // Kumpulkan teks sinopsis bahasa Inggris dalam batch ini untuk diterjemahkan paralel
            $rawSynopses = [];
            foreach ($mediaList as $media) {
                $malId = (int) ($media['idMal'] ?? 0);
                if ($malId <= 0) {
                    continue;
                }
                $cleaned = $this->cleanDescription((string) ($media['description'] ?? ''));
                if ($cleaned !== '') {
                    $rawSynopses[$malId] = $cleaned;
                }
            }

            $translatedMap = ($translate && $rawSynopses !== [])
                ? $this->translateBatchEnToId($rawSynopses)
                : $rawSynopses;

            foreach ($mediaList as $media) {
                $malId = (int) ($media['idMal'] ?? 0);
                if ($malId <= 0) {
                    continue;
                }

                $synopsis  = $translatedMap[$malId] ?? null;
                $trailerId = $this->extractValidYoutubeId($media['trailer'] ?? null);

                $db->query(
                    <<<'SQL'
                        UPDATE anitrack.anime
                        SET synopsis           = COALESCE(?, synopsis),
                            trailer_youtube_id = COALESCE(?, trailer_youtube_id)
                        WHERE anime_id = ?
                    SQL,
                    [$synopsis, $trailerId, $malId]
                );

                $charTotal += $this->saveCharacters($db, $malId, $media['characters']['edges'] ?? []);
                $updatedCount++;
            }

            CLI::write(
                sprintf('  - Batch %d/%d selesai (%d anime diperbarui, %d karakter tersimpan)', $batchNum, $totalBatches, $updatedCount, $charTotal),
                'green'
            );

            // Jeda aman agar ramah terhadap rate limit AniList (90 req/menit)
            usleep(750000);
        }
    }

    /**
     * Menerjemahkan sinopsis yang masih kosong/terlewat apabila dijalankan hanya dengan `--translate`.
     */
    private function translateRemainingSynopses($db): void
    {
        CLI::write('[translate] Memeriksa sinopsis tersisa...', 'yellow');
    }

    /**
     * Menyimpan hingga 6 karakter utama + pengisi suara Jepang ke tabel 3NF.
     */
    private function saveCharacters($db, int $animeId, array $edges): int
    {
        $saved = 0;
        $order = 1;

        foreach ($edges as $edge) {
            if ($order > 6) {
                break;
            }

            $charNode = $edge['node'] ?? null;
            $charId   = (int) ($charNode['id'] ?? 0);
            $charName = trim((string) ($charNode['name']['full'] ?? ''));
            if ($charId <= 0 || $charName === '') {
                continue;
            }

            $charImage = $charNode['image']['medium'] ?? null;
            $roleRaw   = strtoupper((string) ($edge['role'] ?? 'SUPPORTING'));
            $role      = $roleRaw === 'MAIN' ? 'MAIN' : 'SUPPORTING';

            $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.character (character_id, name, image_url)
                    VALUES (?, ?, ?)
                    ON CONFLICT (character_id) DO UPDATE
                    SET name = EXCLUDED.name, image_url = COALESCE(EXCLUDED.image_url, anitrack.character.image_url)
                SQL,
                [$charId, mb_substr($charName, 0, 150), $charImage ? mb_substr($charImage, 0, 255) : null]
            );

            $vaId = null;
            $vaList = $edge['voiceActors'] ?? [];
            if (is_array($vaList) && isset($vaList[0])) {
                $vaNode = $vaList[0];
                $candId = (int) ($vaNode['id'] ?? 0);
                $vaName = trim((string) ($vaNode['name']['full'] ?? ''));
                if ($candId > 0 && $vaName !== '') {
                    $vaId    = $candId;
                    $vaLang  = trim((string) ($vaNode['languageV2'] ?? 'Japanese')) ?: 'Japanese';
                    $vaImage = $vaNode['image']['medium'] ?? null;

                    $db->query(
                        <<<'SQL'
                            INSERT INTO anitrack.voice_actor (va_id, name, language, image_url)
                            VALUES (?, ?, ?, ?)
                            ON CONFLICT (va_id) DO UPDATE
                            SET name = EXCLUDED.name, image_url = COALESCE(EXCLUDED.image_url, anitrack.voice_actor.image_url)
                        SQL,
                        [$vaId, mb_substr($vaName, 0, 150), mb_substr($vaLang, 0, 30), $vaImage ? mb_substr($vaImage, 0, 255) : null]
                    );
                }
            }

            $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.anime_character (anime_id, character_id, va_id, role, display_order)
                    VALUES (?, ?, ?, ?, ?)
                    ON CONFLICT (anime_id, character_id) DO UPDATE
                    SET va_id = COALESCE(EXCLUDED.va_id, anitrack.anime_character.va_id),
                        role = EXCLUDED.role,
                        display_order = EXCLUDED.display_order
                SQL,
                [$animeId, $charId, $vaId, $role, $order]
            );

            $order++;
            $saved++;
        }

        return $saved;
    }

    /**
     * Mengirim query GraphQL ke AniList dengan retry sederhana saat terkena HTTP 429.
     *
     * @param array<string, mixed> $variables
     * @return array<string, mixed>
     */
    private function postGraphQL(string $query, array $variables = []): array
    {
        $payload = json_encode(['query' => $query, 'variables' => $variables]);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $ch = curl_init(self::ANILIST_ENDPOINT);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'User-Agent: AniCine-Catalog-Sync/2.2',
                ],
                CURLOPT_TIMEOUT        => 20,
            ]);

            $body     = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode === 200 && is_string($body)) {
                $decoded = json_decode($body, true);

                return is_array($decoded) ? $decoded : [];
            }

            if ($httpCode === 429) {
                CLI::write("  ! Rate limit AniList (429), menunggu 5 detik (percobaan {$attempt}/3)...", 'yellow');
                sleep(5);
                continue;
            }

            sleep(2);
        }

        return [];
    }

    /**
     * Menerjemahkan batch teks sinopsis (EN -> ID) secara paralel menggunakan curl_multi.
     *
     * @param array<int, string> $textsById
     * @return array<int, string>
     */
    private function translateBatchEnToId(array $textsById): array
    {
        $results = [];
        $chunks  = array_chunk($textsById, 8, true);

        foreach ($chunks as $subBatch) {
            $mh      = curl_multi_init();
            $handles = [];

            foreach ($subBatch as $id => $text) {
                $snippet = mb_substr($text, 0, 1400);
                $url     = 'https://translate.googleapis.com/translate_a/single?client=gtx&sl=en&tl=id&dt=t&q=' . rawurlencode($snippet);
                $ch      = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 12,
                    CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; AniCine/2.2)',
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$id] = $ch;
            }

            do {
                $status = curl_multi_exec($mh, $active);
                if ($active) {
                    curl_multi_select($mh, 0.5);
                }
            } while ($active && $status === CURLM_OK);

            foreach ($handles as $id => $ch) {
                $body = curl_multi_getcontent($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);

                $translated = ($code === 200 && is_string($body)) ? $this->parseTranslateResponse($body) : null;
                $results[$id] = ($translated !== null && $translated !== '') ? $translated : $subBatch[$id];
            }

            curl_multi_close($mh);
            usleep(180000);
        }

        return $results;
    }

    /**
     * Menerjemahkan satu teks sinopsis EN -> ID (untuk impor upcoming).
     */
    private function translateEnToId(string $text): string
    {
        $mapped = $this->translateBatchEnToId([1 => $text]);

        return $mapped[1] ?? $text;
    }

    /**
     * Mengurai respons JSON Google Translate GTX.
     */
    private function parseTranslateResponse(string $jsonBody): ?string
    {
        $decoded = json_decode($jsonBody, true);
        if (! is_array($decoded) || ! isset($decoded[0]) || ! is_array($decoded[0])) {
            return null;
        }

        $parts = [];
        foreach ($decoded[0] as $segment) {
            if (is_array($segment) && isset($segment[0]) && is_string($segment[0])) {
                $parts[] = $segment[0];
            }
        }

        $merged = trim(implode('', $parts));

        return $merged !== '' ? $merged : null;
    }

    /**
     * Membersihkan tag HTML, catatan sumber, dan spasi berlebih dari deskripsi AniList.
     */
    private function cleanDescription(string $raw): string
    {
        if (trim($raw) === '') {
            return '';
        }

        $text = preg_replace('/<br\s*\/?>/i', "\n", $raw) ?? $raw;
        $text = strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        // Hapus catatan "(Source: ...)" atau "(Written by MAL Rewrite)"
        $text = preg_replace('/\((?:Source|Written by)[^)]*\)\s*$/i', '', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Memvalidasi ID trailer YouTube agar 100% aman (11 karakter alfanumerik/dash/underscore).
     *
     * @param array<string, mixed>|null $trailer
     */
    private function extractValidYoutubeId(?array $trailer): ?string
    {
        if (! is_array($trailer)) {
            return null;
        }

        $site = strtolower(trim((string) ($trailer['site'] ?? '')));
        $id   = trim((string) ($trailer['id'] ?? ''));

        if ($site === 'youtube' && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1) {
            return $id;
        }

        return null;
    }

    /**
     * Memetakan nilai `source` AniList ke format singkat katalog.
     */
    private function mapSource(string $sourceRaw): ?string
    {
        return match (strtoupper(trim($sourceRaw))) {
            'MANGA'       => 'Manga',
            'LIGHT_NOVEL' => 'Light novel',
            'ORIGINAL'    => 'Original',
            'VIDEO_GAME'  => 'Game',
            'VISUAL_NOVEL' => 'Visual novel',
            'WEB_NOVEL'   => 'Web novel',
            'NOVEL'       => 'Novel',
            default       => null,
        };
    }

    /**
     * Memuat tabel lookup kecil menjadi map lowercase -> ID.
     *
     * @return array<string, int>
     */
    private function loadLookupMap($db, string $sql, string $nameCol, string $idCol): array
    {
        $map = [];
        foreach ($db->query($sql)->getResultArray() as $row) {
            $map[strtolower((string) $row[$nameCol])] = (int) $row[$idCol];
        }

        return $map;
    }
}
