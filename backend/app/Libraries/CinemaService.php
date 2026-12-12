<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use Exception;
use Throwable;

/**
 * CinemaService (Read-Only Adapter — AniCine v2.2)
 *
 * Adapter integrasi READ-ONLY ke layanan informasi bioskop Medan milik partner (NontonYuk / Satria).
 * Seluruh data disaring ketat KHUSUS FILM ANIME (bahasa asli Jepang + genre Animation/Anime,
 * atau terdaftar aktif pada `anitrack.anime_cinema_map`) sehingga film non-anime tidak pernah muncul.
 *
 * Fitur performa & keandalan:
 * - Caching respons HTTP via CI4 Cache (dengan fallback stale cache) untuk meredam latensi/cold-start Render.
 * - Batch lookup jadwal tayang untuk mencegah N+1 HTTP request pada halaman Beranda & Bioskop.
 * - Normalisasi otomatis URL poster/backdrop relatif milik NontonYuk (`/posters/...`) menjadi HTTPS penuh.
 * - Fail-safe ke `db_bioskop` lokal (READ-ONLY) apabila server eksternal tidak dapat dijangkau.
 */
class CinemaService
{
    private const CACHE_TTL_MOVIES    = 300;
    private const CACHE_TTL_SHOWTIMES = 180;
    private const CACHE_TTL_STUDIOS   = 600;
    private const CACHE_TTL_STATUS    = 120;
    private const CACHE_TTL_STALE     = 3600;
    private const HTTP_TIMEOUT_SEC    = 6;

    /**
     * Pemetaan kata kunci judul Inggris populer pada layanan bioskop partner
     * ke judul romaji/kanonik pada katalog `anitrack.anime`.
     *
     * @var array<string, string>
     */
    private const FRANCHISE_TITLE_ALIASES = [
        'demon slayer'    => 'Kimetsu no Yaiba',
        'your name'       => 'Kimi no Na wa',
        'spirited away'   => 'Sen to Chihiro',
        'attack on titan' => 'Shingeki no Kyojin',
        'jujutsu kaisen'  => 'Jujutsu Kaisen',
        'one piece'       => 'One Piece',
        'doraemon'        => 'Doraemon',
        'my hero academia' => 'Boku no Hero Academia',
        'chainsaw man'    => 'Chainsaw Man',
        'spy x family'    => 'Spy x Family',
        'suzume'          => 'Suzume',
        'a silent voice'  => 'Koe no Katachi',
        'haikyuu'         => 'Haikyuu',
        'detective conan' => 'Detective Conan',
    ];

    protected string $externalBaseUrl;
    protected string $externalOrigin;
    protected ?BaseConnection $bioskopDb  = null;
    protected ?BaseConnection $anitrackDb = null;

    public function __construct()
    {
        $this->externalBaseUrl = rtrim((string) env('cinema.api.baseURL', ''), '/');
        $this->externalOrigin  = $this->extractOrigin($this->externalBaseUrl);
    }

    /**
     * Mengekstrak scheme + host (+ port bila ada) dari URL API partner
     * untuk melengkapi path poster relatif seperti `/posters/xxx.jpg`.
     */
    protected function extractOrigin(string $url): string
    {
        if ($url === '') {
            return '';
        }

        $parsed = parse_url($url);
        if (! is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return '';
        }

        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';

        return $parsed['scheme'] . '://' . $parsed['host'] . $port;
    }

    /**
     * Menormalisasi URL aset poster/backdrop dari API partner menjadi URL absolut HTTPS.
     */
    public function resolvePartnerAssetUrl(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $clean = trim($path);
        if ($clean === '') {
            return null;
        }

        if (str_starts_with($clean, 'https://') || str_starts_with($clean, 'http://')) {
            return $clean;
        }

        if ($this->externalOrigin !== '' && str_starts_with($clean, '/')) {
            return $this->externalOrigin . $clean;
        }

        return $clean;
    }

    /**
     * Koneksi READ-ONLY ke database bioskop partner (hanya untuk mode LOCAL_FALLBACK).
     */
    protected function getBioskopDb(): BaseConnection
    {
        if ($this->bioskopDb === null) {
            $this->bioskopDb = Database::connect('bioskop');
        }

        return $this->bioskopDb;
    }

    /**
     * Koneksi ke database utama AniCine (`db_anitrack`).
     */
    protected function getAnitrackDb(): BaseConnection
    {
        if ($this->anitrackDb === null) {
            $this->anitrackDb = Database::connect('default');
        }

        return $this->anitrackDb;
    }

    /**
     * Helper aman membaca cache CI4 tanpa melempar exception bila direktori cache tidak tersedia.
     */
    protected function cacheGet(string $key): mixed
    {
        try {
            return cache($key);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Helper aman menyimpan cache CI4.
     */
    protected function cacheSave(string $key, mixed $value, int $ttl): void
    {
        try {
            cache()->save($key, $value, $ttl);
        } catch (Throwable $e) {
            // Abaikan bila cache tidak tersedia agar layanan tetap berjalan normal
        }
    }

    /**
     * Mengambil pemetaan dinamis anime <-> movie bioskop dari `anitrack.anime_cinema_map`.
     *
     * @param bool $activeOnly Jika true, hanya mengambil status NOW_SHOWING & UPCOMING.
     * @return array<int, array<string, mixed>> Diindeks berdasarkan cinema_movie_id.
     */
    public function getMappedMoviesByCinemaId(bool $activeOnly = true): array
    {
        $sql = 'SELECT m.map_id, m.anime_id, m.cinema_movie_id, m.screening_status, m.is_featured, m.release_note, a.title AS anime_title, a.image_url AS anime_image_url '
            . 'FROM anitrack.anime_cinema_map m '
            . 'JOIN anitrack.anime a ON a.anime_id = m.anime_id ';

        if ($activeOnly) {
            $sql .= "WHERE m.screening_status IN ('NOW_SHOWING', 'UPCOMING') ";
        }

        $sql .= 'ORDER BY m.is_featured DESC, m.map_id ASC';

        $rows = $this->getAnitrackDb()->query($sql)->getResultArray();
        $map  = [];
        foreach ($rows as $row) {
            $map[(int) $row['cinema_movie_id']] = $row;
        }

        return $map;
    }

    /**
     * Menentukan apakah satu entri film dari API NontonYuk merupakan FILM ANIME.
     *
     * Aturan ketat khusus anime:
     * 1. Terpetakan secara eksplisit di `anitrack.anime_cinema_map` (NOW_SHOWING / UPCOMING), ATAU
     * 2. Bahasa asli Jepang (`original_language = 'ja'`) DAN memiliki genre `Animation` atau `Anime`.
     *
     * Aturan ini otomatis menyaring keluar film non-anime (Hollywood, Indonesia, animasi Barat/lokal,
     * maupun live-action Jepang seperti Godzilla).
     *
     * @param array<string, mixed>      $movie
     * @param array<string, mixed>|null $mapping
     */
    public function isAnimeMovie(array $movie, ?array $mapping = null): bool
    {
        if ($mapping !== null) {
            return true;
        }

        $language = strtolower(trim((string) ($movie['original_language'] ?? '')));
        if ($language !== 'ja') {
            return false;
        }

        $rawGenres = $movie['genre_names'] ?? ($movie['genres'] ?? []);
        $genres    = [];

        if (is_array($rawGenres)) {
            foreach ($rawGenres as $genre) {
                $genres[] = strtolower(trim((string) $genre));
            }
        } elseif (is_string($rawGenres) && $rawGenres !== '') {
            foreach (explode(',', $rawGenres) as $genre) {
                $genres[] = strtolower(trim($genre));
            }
        }

        return in_array('animation', $genres, true) || in_array('anime', $genres, true);
    }

    /**
     * Memeriksa status koneksi layanan informasi bioskop (External API NontonYuk vs Fallback Read-Only).
     */
    public function getStatus(): array
    {
        $cached = $this->cacheGet('cinema_status_v2');
        if (is_array($cached)) {
            return $cached;
        }

        $hasExternal    = $this->externalBaseUrl !== '';
        $externalOnline = false;
        $animeCount     = 0;
        $studioCount    = 0;

        if ($hasExternal) {
            $extMovies = $this->fetchExternalMovies();
            if ($extMovies !== null) {
                $externalOnline = true;
                $mapped         = $this->getMappedMoviesByCinemaId(true);
                foreach ($extMovies as $movie) {
                    $mid = (int) ($movie['movie_id'] ?? $movie['id'] ?? 0);
                    if ($this->isAnimeMovie($movie, $mapped[$mid] ?? null)) {
                        $animeCount++;
                    }
                }
            } else {
                try {
                    $client         = Services::curlrequest(['timeout' => 4, 'connect_timeout' => 3]);
                    $response       = $client->get($this->externalBaseUrl . '/movies?limit=1');
                    $externalOnline = ($response->getStatusCode() === 200);
                } catch (Exception $e) {
                    $externalOnline = false;
                }
            }

            if ($externalOnline) {
                $studioData  = $this->fetchExternalStudiosPayload();
                $studioCount = is_array($studioData['studios'] ?? null) ? count($studioData['studios']) : 0;
            }
        }

        $localOnline = false;
        try {
            $row         = $this->getBioskopDb()->query('SELECT 1')->getRow();
            $localOnline = ($row !== null);
        } catch (Exception $e) {
            $localOnline = false;
        }

        $activeMode = ($hasExternal && $externalOnline) ? 'EXTERNAL_API' : 'LOCAL_FALLBACK';

        $status = [
            'mode'                => $activeMode,
            'provider'            => 'NontonYuk REST API',
            'external_url'        => $hasExternal ? $this->externalBaseUrl : '(Mode Lokal — kompatibel dengan API NontonYuk)',
            'external_online'     => $externalOnline,
            'local_db_online'     => $localOnline,
            'partner_write'       => $activeMode === 'EXTERNAL_API' ? 'READ_ONLY_EXTERNAL_API' : 'READ_ONLY_LOCAL_FALLBACK',
            'anime_only_enforced' => true,
            'anime_movies_count'  => $animeCount,
            'studios_count'       => $studioCount,
            'city_target'         => 'Medan (Sumatera Utara)',
        ];

        $this->cacheSave('cinema_status_v2', $status, self::CACHE_TTL_STATUS);

        return $status;
    }

    /**
     * Mengambil daftar mentah seluruh film dari External API NontonYuk dengan cache 5 menit
     * dan cadangan stale cache agar Cold Start Render tidak mengganggu performa.
     *
     * @return list<array<string, mixed>>|null
     */
    protected function fetchExternalMovies(): ?array
    {
        if ($this->externalBaseUrl === '') {
            return null;
        }

        $cached = $this->cacheGet('cinema_ext_movies_v2');
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $client   = Services::curlrequest([
                'timeout'         => self::HTTP_TIMEOUT_SEC,
                'connect_timeout' => 4,
            ]);
            $response = $client->get($this->externalBaseUrl . '/movies?limit=300', [
                'headers' => ['Accept' => 'application/json'],
            ]);

            if ($response->getStatusCode() === 200) {
                $json = json_decode($response->getBody(), true);
                $data = $json['data']['movies'] ?? $json['data'] ?? null;
                if (is_array($data)) {
                    $this->cacheSave('cinema_ext_movies_v2', $data, self::CACHE_TTL_MOVIES);
                    $this->cacheSave('cinema_ext_movies_stale_v2', $data, self::CACHE_TTL_STALE);

                    return $data;
                }
            }
        } catch (Throwable $e) {
            log_message('warning', '[CinemaService::fetchExternalMovies] ' . $e->getMessage());
        }

        // Gunakan stale cache bila server partner sedang lambat/sleep
        $stale = $this->cacheGet('cinema_ext_movies_stale_v2');

        return is_array($stale) ? $stale : null;
    }

    /**
     * Mengambil daftar mentah jadwal tayang dari External API NontonYuk (1 kali panggil + cache 3 menit).
     *
     * @return list<array<string, mixed>>|null
     */
    protected function fetchExternalShowtimes(?int $movieId = null, ?string $date = null): ?array
    {
        if ($this->externalBaseUrl === '') {
            return null;
        }

        $cacheSuffix = md5(($movieId !== null ? (string) $movieId : 'all') . '|' . ($date ?? ''));
        $cacheKey    = 'cinema_ext_showtimes_' . $cacheSuffix;
        $staleKey    = 'cinema_ext_showtimes_stale_' . $cacheSuffix;

        $cached = $this->cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $client = Services::curlrequest([
                'timeout'         => self::HTTP_TIMEOUT_SEC,
                'connect_timeout' => 4,
            ]);
            $query  = [];
            if ($movieId !== null) {
                $query['movie_id'] = $movieId;
            }
            if ($date !== null && $date !== '') {
                $query['date'] = $date;
            }

            $url = $this->externalBaseUrl . '/showtimes';
            if ($query !== []) {
                $url .= '?' . http_build_query($query);
            }

            $response = $client->get($url, [
                'headers' => ['Accept' => 'application/json'],
            ]);

            if ($response->getStatusCode() === 200) {
                $json = json_decode($response->getBody(), true);
                $data = $json['data']['showtimes'] ?? $json['data'] ?? null;
                if (is_array($data)) {
                    $this->cacheSave($cacheKey, $data, self::CACHE_TTL_SHOWTIMES);
                    $this->cacheSave($staleKey, $data, self::CACHE_TTL_STALE);

                    return $data;
                }
            }
        } catch (Throwable $e) {
            log_message('warning', '[CinemaService::fetchExternalShowtimes] ' . $e->getMessage());
        }

        $stale = $this->cacheGet($staleKey);

        return is_array($stale) ? $stale : null;
    }

    /**
     * Mengambil payload lengkap `/studios` dari External API NontonYuk (cache 10 menit).
     *
     * @return array<string, mixed>|null
     */
    protected function fetchExternalStudiosPayload(): ?array
    {
        if ($this->externalBaseUrl === '') {
            return null;
        }

        $cached = $this->cacheGet('cinema_ext_studios_v2');
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $client   = Services::curlrequest([
                'timeout'         => self::HTTP_TIMEOUT_SEC,
                'connect_timeout' => 4,
            ]);
            $response = $client->get($this->externalBaseUrl . '/studios', [
                'headers' => ['Accept' => 'application/json'],
            ]);

            if ($response->getStatusCode() === 200) {
                $json = json_decode($response->getBody(), true);
                $data = $json['data'] ?? null;
                if (is_array($data) && isset($data['studios']) && is_array($data['studios'])) {
                    $this->cacheSave('cinema_ext_studios_v2', $data, self::CACHE_TTL_STUDIOS);
                    $this->cacheSave('cinema_ext_studios_stale_v2', $data, self::CACHE_TTL_STALE);

                    return $data;
                }
            }
        } catch (Throwable $e) {
            log_message('warning', '[CinemaService::fetchExternalStudiosPayload] ' . $e->getMessage());
        }

        $stale = $this->cacheGet('cinema_ext_studios_stale_v2');

        return is_array($stale) ? $stale : null;
    }

    /**
     * Mencocokkan judul film anime dari API NontonYuk ke judul katalog `anitrack.anime`
     * secara ringan (hanya untuk judul yang belum memiliki baris di `anime_cinema_map`).
     *
     * @param list<array<string, mixed>> $movies
     * @return array<int, array{anime_id: int, title: string, image_url: ?string}>
     */
    protected function buildCatalogTitleMatches(array $movies): array
    {
        $terms = [];
        foreach ($movies as $movie) {
            $title = trim((string) ($movie['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $base = strtolower(trim(explode(':', $title, 2)[0]));
            if ($base !== '') {
                $terms[$base] = self::FRANCHISE_TITLE_ALIASES[$base] ?? $base;
            }
        }

        if ($terms === []) {
            return [];
        }

        $cacheKey = 'cinema_catalog_matches_' . md5(json_encode(array_values($terms)));
        $cached   = $this->cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $db           = $this->getAnitrackDb();
        $lookupByBase = [];

        foreach ($terms as $base => $searchTerm) {
            $pattern = '%' . $searchTerm . '%';
            $row     = $db->query(
                <<<'SQL'
                    SELECT anime_id, title, image_url
                    FROM anitrack.anime
                    WHERE title ILIKE ? OR title_english ILIKE ?
                    ORDER BY
                        CASE WHEN lower(title) = lower(?) OR lower(COALESCE(title_english, '')) = lower(?) THEN 0 ELSE 1 END,
                        popularity ASC NULLS LAST,
                        score DESC NULLS LAST
                    LIMIT 1
                SQL,
                [$pattern, $pattern, $searchTerm, $searchTerm]
            )->getRowArray();

            if ($row !== null) {
                $lookupByBase[$base] = [
                    'anime_id'  => (int) $row['anime_id'],
                    'title'     => (string) $row['title'],
                    'image_url' => $row['image_url'] ?? null,
                ];
            }
        }

        $matchesByMovieId = [];
        foreach ($movies as $movie) {
            $movieId = (int) ($movie['movie_id'] ?? $movie['id'] ?? 0);
            $title   = trim((string) ($movie['title'] ?? ''));
            $base    = strtolower(trim(explode(':', $title, 2)[0]));
            if ($movieId > 0 && isset($lookupByBase[$base])) {
                $matchesByMovieId[$movieId] = $lookupByBase[$base];
            }
        }

        $this->cacheSave($cacheKey, $matchesByMovieId, self::CACHE_TTL_MOVIES);

        return $matchesByMovieId;
    }

    /**
     * Mengambil daftar film bioskop dari API NontonYuk (atau fallback lokal).
     * Untuk client publik, `animeOnly = true` menyaring ketat agar HANYA film anime yang tampil.
     */
    public function getMovies(?string $search = null, bool $animeOnly = true): array
    {
        $movies     = $this->fetchExternalMovies();
        $dataSource = 'nontonyuk_api';

        // Fallback Read-Only ke db_bioskop lokal bila server partner tidak terjangkau
        if ($movies === null) {
            $dataSource = 'local_fallback';
            $builder    = $this->getBioskopDb()->table('public.v_movies_lengkap_3nf');
            if ($search !== null && $search !== '') {
                $builder->groupStart()
                    ->like('LOWER(title)', strtolower($search))
                    ->orLike('LOWER(original_title)', strtolower($search))
                    ->groupEnd();
            }

            $movies = $builder->orderBy('popularity', 'DESC')->get()->getResultArray();
        } elseif ($search !== null && trim($search) !== '') {
            $needle = strtolower(trim($search));
            $movies = array_values(array_filter($movies, static function (array $movie) use ($needle): bool {
                $haystack = strtolower(
                    (string) ($movie['title'] ?? '') . ' ' . (string) ($movie['original_title'] ?? '')
                );

                return str_contains($haystack, $needle);
            }));
        }

        return $this->enrichMoviesList($movies, $animeOnly, $dataSource);
    }

    /**
     * Memperkaya daftar film bioskop dengan metadata pemetaan dari `anitrack.anime_cinema_map`,
     * URL poster absolut NontonYuk, deteksi anime ketat, serta jumlah jadwal tayang aktif.
     */
    protected function enrichMoviesList(
        array $movies,
        bool $animeOnly = true,
        string $dataSource = 'nontonyuk_api'
    ): array {
        $mappedByCinemaId = $this->getMappedMoviesByCinemaId(true);
        $animeCandidates  = [];

        foreach ($movies as $movie) {
            $movieId = (int) ($movie['movie_id'] ?? $movie['id'] ?? 0);
            $mapping = $mappedByCinemaId[$movieId] ?? null;
            $isAnime = $this->isAnimeMovie($movie, $mapping);

            if ($animeOnly && ! $isAnime) {
                continue;
            }

            $movie['_resolved_id']      = $movieId;
            $movie['_resolved_mapping'] = $mapping;
            $movie['_is_anime']         = $isAnime;
            $animeCandidates[]          = $movie;
        }

        // Cocokkan judul anime partner yang belum dipetakan manual agar bisa ditautkan ke katalog AniCine
        $unmappedAnime = array_values(array_filter(
            $animeCandidates,
            static fn (array $m): bool => $m['_is_anime'] && $m['_resolved_mapping'] === null
        ));
        $titleMatches  = $this->buildCatalogTitleMatches($unmappedAnime);

        // Hitung jumlah jadwal aktif dari external API secara batch (0 request tambahan jika sudah cached)
        $showtimeCounts = [];
        if ($dataSource === 'nontonyuk_api') {
            $extShowtimes = $this->fetchExternalShowtimes();
            if (is_array($extShowtimes)) {
                foreach ($extShowtimes as $st) {
                    $stMovieId                  = (int) ($st['movie_id'] ?? 0);
                    $showtimeCounts[$stMovieId] = ($showtimeCounts[$stMovieId] ?? 0) + 1;
                }
            }
        }

        $result = [];
        foreach ($animeCandidates as $movie) {
            $movieId    = (int) $movie['_resolved_id'];
            $mapping    = $movie['_resolved_mapping'];
            $isAnime    = (bool) $movie['_is_anime'];
            $titleMatch = $titleMatches[$movieId] ?? null;

            unset($movie['_resolved_id'], $movie['_resolved_mapping'], $movie['_is_anime']);

            $posterUrl   = $this->resolvePartnerAssetUrl($movie['poster_path'] ?? null);
            $backdropUrl = $this->resolvePartnerAssetUrl($movie['backdrop_path'] ?? null);
            $showCount   = $showtimeCounts[$movieId] ?? 0;

            $movie['movie_id']            = $movieId;
            $movie['is_anime']            = $isAnime;
            $movie['poster_url']          = $posterUrl ?? ($mapping['anime_image_url'] ?? ($titleMatch['image_url'] ?? null));
            $movie['backdrop_url']        = $backdropUrl;
            $movie['matched_anime_id']    = $mapping ? (int) $mapping['anime_id'] : ($titleMatch['anime_id'] ?? null);
            $movie['matched_anime_title'] = $mapping['anime_title'] ?? ($titleMatch['title'] ?? null);
            $movie['is_mapped']           = ($mapping !== null);
            $movie['screening_status']    = $mapping['screening_status'] ?? ($showCount > 0 ? 'NOW_SHOWING' : 'UPCOMING');
            $movie['is_featured']         = $mapping ? ($mapping['is_featured'] === true || $mapping['is_featured'] === 't') : false;
            $movie['showtime_count']      = $showCount;
            $movie['data_source']         = $dataSource;
            $result[]                     = $movie;
        }

        return $result;
    }

    /**
     * Mengambil peta ID film anime yang dikenali dari External API NontonYuk (`ja + Animation`).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getExternalAnimeIndex(): array
    {
        $extMovies = $this->fetchExternalMovies();
        if (! is_array($extMovies)) {
            return [];
        }

        $mapped = $this->getMappedMoviesByCinemaId(true);
        $index  = [];
        foreach ($extMovies as $movie) {
            $mid = (int) ($movie['movie_id'] ?? $movie['id'] ?? 0);
            if ($mid > 0 && $this->isAnimeMovie($movie, $mapped[$mid] ?? null)) {
                $index[$mid] = $movie;
            }
        }

        return $index;
    }

    /**
     * Mengambil jadwal tayang bioskop Medan secara BATCH untuk daftar `cinema_movie_id`
     * yang dipetakan di `anitrack.anime_cinema_map` (menghilangkan N+1 HTTP/SQL query).
     *
     * Prioritas utama: jadwal live dari External API NontonYuk.
     * Bila satu film terpetakan belum memiliki jadwal di NontonYuk, fallback aman ke `db_bioskop` lokal.
     *
     * @param list<int> $movieIds
     * @return array<int, list<array<string, mixed>>> Diindeks berdasarkan cinema_movie_id
     */
    public function getShowtimesForMappedMovies(array $movieIds): array
    {
        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $movieIds), static fn (int $id): bool => $id > 0)));
        if ($uniqueIds === []) {
            return [];
        }

        $grouped = [];
        foreach ($uniqueIds as $id) {
            $grouped[$id] = [];
        }

        // 1. Prioritas Utama: 1 kali ambil jadwal live dari API NontonYuk (sudah di-cache)
        $externalShowtimes = $this->getShowtimes(null, null, null, true);
        foreach ($externalShowtimes as $st) {
            $mid = (int) ($st['movie_id'] ?? 0);
            if (isset($grouped[$mid])) {
                $grouped[$mid][] = $st;
            }
        }

        // 2. Untuk film anime terpetakan yang belum punya jadwal di API NontonYuk saat ini,
        //    lakukan 1 kali batch query READ-ONLY ke db_bioskop lokal agar kartu jadwal tetap informatif.
        $missingIds = [];
        foreach ($grouped as $mid => $list) {
            if ($list === []) {
                $missingIds[] = $mid;
            }
        }

        if ($missingIds !== []) {
            $localShowtimes = $this->fetchLocalFallbackShowtimes($missingIds);
            foreach ($localShowtimes as $st) {
                $mid = (int) ($st['movie_id'] ?? 0);
                if (isset($grouped[$mid])) {
                    $grouped[$mid][] = $st;
                }
            }
        }

        return $grouped;
    }

    /**
     * Mengambil jadwal tayang bioskop Medan (READ-ONLY — tanpa data kursi/booking).
     * Kompatibel penuh dengan respons `data.showtimes` milik API NontonYuk.
     * Ketika `animeOnly = true`, HANYA jadwal film anime (mapped atau `ja + Animation`) yang dikembalikan.
     */
    public function getShowtimes(
        ?int $movieId = null,
        ?string $date = null,
        ?string $cinemaName = null,
        bool $animeOnly = true
    ): array {
        $mappedByCinemaId = $this->getMappedMoviesByCinemaId(true);
        $externalAnimeMap = $animeOnly ? $this->getExternalAnimeIndex() : [];
        $showtimes        = $this->fetchExternalShowtimes($movieId, $date);
        $fromExternal     = ($showtimes !== null);

        // Fallback Read-Only ke db_bioskop lokal hanya jika External API tidak dapat dijangkau
        if ($showtimes === null) {
            $allowedIds = $movieId !== null
                ? [$movieId]
                : ($animeOnly ? array_keys($mappedByCinemaId) : []);

            if ($animeOnly && $allowedIds === []) {
                return [];
            }

            return $this->fetchLocalFallbackShowtimes($allowedIds, $date, $cinemaName);
        }

        // Perkaya alamat bioskop Medan dari endpoint /studios (cached)
        $studioAddressById = [];
        foreach ($this->getStudios() as $st) {
            $studioAddressById[(int) ($st['studio_id'] ?? 0)] = (string) ($st['address'] ?? '');
        }

        $filtered = [];
        foreach ($showtimes as $row) {
            $rowMovieId   = (int) ($row['movie_id'] ?? 0);
            $mapping      = $mappedByCinemaId[$rowMovieId] ?? null;
            $extAnimeInfo = $externalAnimeMap[$rowMovieId] ?? null;
            $isAnime      = ($mapping !== null || $extAnimeInfo !== null);

            if ($animeOnly && ! $isAnime) {
                continue;
            }

            if ($cinemaName !== null && trim($cinemaName) !== '') {
                $haystack = strtolower((string) ($row['cinema_name'] ?? '') . ' ' . (string) ($row['kecamatan'] ?? ''));
                if (! str_contains($haystack, strtolower(trim($cinemaName)))) {
                    continue;
                }
            }

            $studioId = (int) ($row['studio_id'] ?? 0);
            $address  = trim((string) ($row['address'] ?? ''));
            if ($address === '' && isset($studioAddressById[$studioId])) {
                $address = $studioAddressById[$studioId];
            }

            $filtered[] = [
                'showtime_id'      => (int) ($row['showtime_id'] ?? 0),
                'movie_id'         => $rowMovieId,
                'anime_id'         => $mapping ? (int) $mapping['anime_id'] : null,
                'anime_title'      => $mapping['anime_title'] ?? ($row['movie_title'] ?? null),
                'anime_image_url'  => $mapping['anime_image_url'] ?? $this->resolvePartnerAssetUrl($row['poster_path'] ?? null),
                'movie_title'      => $row['movie_title'] ?? ($mapping['anime_title'] ?? null),
                'screening_status' => $mapping['screening_status'] ?? 'NOW_SHOWING',
                'age_rating'       => $row['age_rating'] ?? null,
                'duration_minutes' => isset($row['duration_minutes']) ? (int) $row['duration_minutes'] : null,
                'studio_id'        => $studioId,
                'cinema_name'      => (string) ($row['cinema_name'] ?? 'Bioskop Medan'),
                'kecamatan'        => (string) ($row['kecamatan'] ?? 'Medan'),
                'address'          => $address !== '' ? $address : 'Kota Medan, Sumatera Utara',
                'studio_name'      => (string) ($row['studio_name'] ?? ''),
                'studio_type'      => (string) ($row['studio_type'] ?? 'Regular 2D'),
                'show_date'        => (string) ($row['show_date'] ?? ''),
                'start_time'       => (string) ($row['start_time'] ?? ''),
                'ticket_price'     => (float) ($row['ticket_price'] ?? 0),
                'seats_available'  => isset($row['seats_available']) ? (int) $row['seats_available'] : null,
                'total_capacity'   => isset($row['total_capacity']) ? (int) $row['total_capacity'] : null,
                'data_source'      => $fromExternal ? 'nontonyuk_api' : 'local_fallback',
            ];
        }

        return $filtered;
    }

    /**
     * Query READ-ONLY batch ke `db_bioskop` lokal sebagai fallback aman bila jadwal belum tersedia di API eksternal.
     *
     * @param list<int> $movieIds
     * @return list<array<string, mixed>>
     */
    protected function fetchLocalFallbackShowtimes(
        array $movieIds,
        ?string $date = null,
        ?string $cinemaName = null
    ): array {
        try {
            $mappedByCinemaId = $this->getMappedMoviesByCinemaId(true);
            $builder          = $this->getBioskopDb()->table('public.showtimes sh')
                ->select('
                    sh.showtime_id,
                    sh.show_date,
                    sh.start_time,
                    sh.ticket_price,
                    sh.movie_id,
                    m.title AS movie_title,
                    m.age_rating,
                    m.duration_minutes,
                    m.poster_path,
                    st.studio_id,
                    st.cinema_name,
                    st.kecamatan,
                    st.address,
                    st.studio_name,
                    st.studio_type
                ')
                ->join('public.movies m', 'sh.movie_id = m.id')
                ->join('public.studios st', 'sh.studio_id = st.studio_id');

            if ($movieIds !== []) {
                $builder->whereIn('sh.movie_id', $movieIds);
            }

            if ($date !== null && $date !== '') {
                $builder->where('sh.show_date', $date);
            }

            if ($cinemaName !== null && trim($cinemaName) !== '') {
                $needle = strtolower(trim($cinemaName));
                $builder->groupStart()
                    ->like('LOWER(st.cinema_name)', $needle)
                    ->orLike('LOWER(st.kecamatan)', $needle)
                    ->groupEnd();
            }

            $rows = $builder
                ->orderBy('sh.show_date', 'ASC')
                ->orderBy('sh.start_time', 'ASC')
                ->orderBy('st.cinema_name', 'ASC')
                ->get()
                ->getResultArray();
        } catch (Throwable $e) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $rowMovieId = (int) ($row['movie_id'] ?? 0);
            $mapping    = $mappedByCinemaId[$rowMovieId] ?? null;

            $result[] = [
                'showtime_id'      => (int) ($row['showtime_id'] ?? 0),
                'movie_id'         => $rowMovieId,
                'anime_id'         => $mapping ? (int) $mapping['anime_id'] : null,
                'anime_title'      => $mapping['anime_title'] ?? ($row['movie_title'] ?? null),
                'anime_image_url'  => $mapping['anime_image_url'] ?? null,
                'movie_title'      => $row['movie_title'] ?? ($mapping['anime_title'] ?? null),
                'screening_status' => $mapping['screening_status'] ?? null,
                'age_rating'       => $row['age_rating'] ?? null,
                'duration_minutes' => isset($row['duration_minutes']) ? (int) $row['duration_minutes'] : null,
                'studio_id'        => (int) ($row['studio_id'] ?? 0),
                'cinema_name'      => (string) ($row['cinema_name'] ?? 'Bioskop Medan'),
                'kecamatan'        => (string) ($row['kecamatan'] ?? 'Medan'),
                'address'          => trim((string) ($row['address'] ?? '')) ?: 'Kota Medan, Sumatera Utara',
                'studio_name'      => (string) ($row['studio_name'] ?? ''),
                'studio_type'      => (string) ($row['studio_type'] ?? 'Regular 2D'),
                'show_date'        => (string) ($row['show_date'] ?? ''),
                'start_time'       => (string) ($row['start_time'] ?? ''),
                'ticket_price'     => (float) ($row['ticket_price'] ?? 0),
                'data_source'      => 'local_fallback',
            ];
        }

        return $result;
    }

    /**
     * Mengambil daftar bioskop dan studio di Kota Medan (kompatibel `data.studios` NontonYuk).
     */
    public function getStudios(): array
    {
        $external = $this->fetchExternalStudiosPayload();
        if (is_array($external) && isset($external['studios']) && is_array($external['studios'])) {
            return $external['studios'];
        }

        try {
            return $this->getBioskopDb()->table('public.studios')
                ->select('studio_id, cinema_name, kecamatan, address, studio_name, studio_type, capacity, base_price')
                ->orderBy('cinema_name', 'ASC')
                ->orderBy('studio_id', 'ASC')
                ->get()
                ->getResultArray();
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Mengambil ringkasan metadata jaringan bioskop Medan (daftar bioskop, kecamatan, tipe studio).
     *
     * @return array<string, mixed>
     */
    public function getStudiosSummary(): array
    {
        $external = $this->fetchExternalStudiosPayload();
        if (is_array($external) && isset($external['studios'])) {
            return [
                'studios'      => $external['studios'],
                'studio_types' => $external['studio_types'] ?? [],
                'cinemas'      => $external['cinemas'] ?? [],
                'kecamatan'    => $external['kecamatan'] ?? [],
                'data_source'  => 'nontonyuk_api',
            ];
        }

        $studios = $this->getStudios();

        return [
            'studios'      => $studios,
            'studio_types' => [],
            'cinemas'      => array_values(array_unique(array_column($studios, 'cinema_name'))),
            'kecamatan'    => array_values(array_unique(array_column($studios, 'kecamatan'))),
            'data_source'  => 'local_fallback',
        ];
    }
}
