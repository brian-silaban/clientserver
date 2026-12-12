<?php

namespace App\Controllers\Api;

use App\Libraries\CinemaService;
use App\Models\AnimeModel;
use App\Services\RlsContextService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use Exception;
use Throwable;

/**
 * Controller API Anime (`/api/v1/anime/*`)
 * - Endpoint baca (`index`, `meta`, `theatrical`, `byYear`, `show`) terbuka untuk publik (Guest).
 * - Endpoint tulis (`create`, `update`, `delete`) dilindungi `jwt:admin` dengan optimistic locking (`version`).
 */
class Anime extends BaseApiController
{
    private AnimeModel $animeModel;

    public function __construct()
    {
        $this->animeModel = new AnimeModel();
    }

    /**
     * GET /api/v1/anime
     * Daftar seluruh katalog anime dengan paginasi, pencarian, filter tipe/genre/tahun, & pengurutan.
     */
    public function index()
    {
        $q       = trim((string) ($this->request->getGet('q') ?? ''));
        $letter  = strtoupper(trim((string) ($this->request->getGet('letter') ?? '')));
        $typeId  = $this->request->getGet('type_id');
        $genreId = $this->request->getGet('genre_id');
        $year    = $this->request->getGet('year');
        $sort    = (string) ($this->request->getGet('sort') ?? 'score');
        $page    = $this->getPage();
        $perPage = $this->getPerPage(12, 100);
        $offset  = ($page - 1) * $perPage;

        $db     = Database::connect('default');
        $where  = [];
        $params = [];

        if ($q !== '') {
            $where[]  = '(a.title ILIKE ? OR a.title_english ILIKE ? OR a.title_japanese ILIKE ?)';
            $pattern  = '%' . $q . '%';
            $params[] = $pattern;
            $params[] = $pattern;
            $params[] = $pattern;
        }

        // Filter berdasarkan huruf awal judul (A-Z atau '#' untuk angka/simbol)
        if ($letter === '#' || $letter === '0-9') {
            $where[] = "a.title ~ '^[^A-Za-z]'";
        } elseif ($letter !== '' && preg_match('/^[A-Z]$/', $letter) === 1) {
            $where[]  = 'lower(a.title) LIKE ?';
            $params[] = strtolower($letter) . '%';
        }

        if ($typeId !== null && ctype_digit((string) $typeId)) {
            $where[]  = 'a.type_id = ?';
            $params[] = (int) $typeId;
        }

        if ($genreId !== null && ctype_digit((string) $genreId)) {
            $where[]  = 'EXISTS (SELECT 1 FROM anitrack.anime_genre ag WHERE ag.anime_id = a.anime_id AND ag.genre_id = ?)';
            $params[] = (int) $genreId;
        }

        if ($year !== null && ctype_digit((string) $year)) {
            $where[]  = 'a.premiered_year = ?';
            $params[] = (int) $year;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        // Whitelist kolom pengurutan untuk mencegah SQL Injection pada ORDER BY
        $orderBySql = match ($sort) {
            'popularity' => 'a.popularity ASC NULLS LAST, a.anime_id ASC',
            'newest'     => 'a.premiered_year DESC NULLS LAST, a.score DESC NULLS LAST',
            'title'      => 'lower(a.title) ASC, a.anime_id ASC',
            'id'         => 'a.anime_id ASC',
            default      => 'a.score DESC NULLS LAST, a.popularity ASC NULLS LAST',
        };

        $countRow  = $db->query("SELECT COUNT(*) AS total FROM anitrack.anime a {$whereSql}", $params)->getRowArray();
        $totalData = (int) ($countRow['total'] ?? 0);
        $totalPage = max(1, (int) ceil($totalData / $perPage));

        $listParams   = array_merge($params, [$perPage, $offset]);
        $listSql      = <<<SQL
            SELECT
                a.anime_id,
                a.title,
                a.title_english,
                a.title_japanese,
                a.image_url,
                a.type_id,
                mt.type_name,
                a.episodes,
                a.status,
                a.duration_min,
                ar.rating_code,
                a.score,
                a.community_score,
                a.community_review_count,
                a.score_rank,
                a.popularity,
                a.premiered_season,
                a.premiered_year,
                a.version,
                m.cinema_movie_id,
                m.screening_status,
                (m.screening_status IN ('NOW_SHOWING', 'UPCOMING')) AS is_theatrical
            FROM anitrack.anime a
            LEFT JOIN anitrack.media_type mt ON mt.type_id = a.type_id
            LEFT JOIN anitrack.age_rating ar ON ar.rating_id = a.rating_id
            LEFT JOIN anitrack.anime_cinema_map m ON m.anime_id = a.anime_id
            {$whereSql}
            ORDER BY {$orderBySql}
            LIMIT ? OFFSET ?
        SQL;

        $rows = $db->query($listSql, $listParams)->getResultArray();
        foreach ($rows as &$row) {
            $row['anime_id']               = (int) $row['anime_id'];
            $row['version']                = (int) ($row['version'] ?? 1);
            $row['cinema_movie_id']        = $row['cinema_movie_id'] !== null ? (int) $row['cinema_movie_id'] : null;
            $row['is_theatrical']          = ($row['is_theatrical'] === true || $row['is_theatrical'] === 't');
            $row['community_score']        = $row['community_score'] !== null ? (float) $row['community_score'] : null;
            $row['community_review_count'] = (int) ($row['community_review_count'] ?? 0);
        }
        unset($row);

        $response = $this->respondSuccess($rows, 'Daftar katalog anime.', 200, [
            'pager' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => $totalPage,
            ],
        ]);

        return $this->withPublicCache($response, 60, 180);
    }

    /**
     * GET /api/v1/anime/meta
     * Referensi dropdown filter katalog (media_types, genres, age_ratings, watch_statuses).
     */
    public function meta()
    {
        $meta = null;
        try {
            $meta = cache('anicine_catalog_meta_v1');
        } catch (Throwable $e) {
            $meta = null;
        }

        if (! is_array($meta)) {
            $meta = $this->animeModel->getCatalogMeta();
            try {
                cache()->save('anicine_catalog_meta_v1', $meta, 600);
            } catch (Throwable $e) {
                // Abaikan bila cache file belum dapat ditulis
            }
        }

        $response = $this->respondSuccess($meta, 'Metadata referensi katalog anime.');

        return $this->withPublicCache($response, 300, 900);
    }

    /**
     * GET /api/v1/anime/tahun/{tahun}
     * Daftar anime berdasarkan tahun rilis.
     */
    public function byYear($tahun = null)
    {
        if (! ctype_digit((string) $tahun)) {
            return $this->respondValidationError(['tahun' => 'Parameter tahun harus berupa angka valid.']);
        }

        $this->request->setGlobal('get', array_merge($this->request->getGet(), ['year' => (string) $tahun]));

        return $this->index();
    }

    /**
     * GET /api/v1/anime/trending
     * Daftar anime trending (Top 10 berdasarkan popularitas & skor) dengan filter `type=all|movie|tv`.
     */
    public function trending()
    {
        $typeParam = strtolower(trim((string) ($this->request->getGet('type') ?? 'all')));
        $limit     = min(20, max(1, (int) ($this->request->getGet('limit') ?? 10)));
        $db        = Database::connect('default');

        $where  = ["a.status <> 'Not yet aired'"];
        $params = [];

        if ($typeParam === 'movie') {
            $where[] = "mt.type_name = 'Movie'";
        } elseif ($typeParam === 'tv') {
            $where[] = "mt.type_name = 'TV'";
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $rows = $db->query(
            <<<SQL
                SELECT
                    a.anime_id,
                    a.title,
                    a.title_english,
                    a.image_url,
                    mt.type_name,
                    a.episodes,
                    a.duration_min,
                    ar.rating_code,
                    a.score,
                    a.community_score,
                    a.community_review_count,
                    a.popularity,
                    a.premiered_year,
                    a.trailer_youtube_id,
                    m.screening_status,
                    (m.screening_status IN ('NOW_SHOWING', 'UPCOMING')) AS is_theatrical
                FROM anitrack.anime a
                LEFT JOIN anitrack.media_type mt ON mt.type_id = a.type_id
                LEFT JOIN anitrack.age_rating ar ON ar.rating_id = a.rating_id
                LEFT JOIN anitrack.anime_cinema_map m ON m.anime_id = a.anime_id
                {$whereSql}
                ORDER BY a.popularity ASC NULLS LAST, a.score DESC NULLS LAST, a.anime_id ASC
                LIMIT ?
            SQL,
            $params
        )->getResultArray();

        $rank = 1;
        foreach ($rows as &$row) {
            $row['rank']                   = $rank++;
            $row['anime_id']               = (int) $row['anime_id'];
            $row['episodes']               = (int) ($row['episodes'] ?? 0);
            $row['score']                  = $row['score'] !== null ? (float) $row['score'] : null;
            $row['community_score']        = $row['community_score'] !== null ? (float) $row['community_score'] : null;
            $row['community_review_count'] = (int) ($row['community_review_count'] ?? 0);
            $row['premiered_year']         = $row['premiered_year'] !== null ? (int) $row['premiered_year'] : null;
            $row['is_theatrical']          = ($row['is_theatrical'] === true || $row['is_theatrical'] === 't');
        }
        unset($row);

        $response = $this->respondSuccess($rows, 'Daftar anime trending.', 200, [
            'total' => count($rows),
            'type'  => $typeParam,
        ]);

        return $this->withPublicCache($response, 90, 300);
    }

    /**
     * GET /api/v1/anime/upcoming
     * Daftar anime yang akan datang (season lanjutan / film baru `Not yet aired` & `UPCOMING` bioskop).
     */
    public function upcoming()
    {
        $limit = min(24, max(1, (int) ($this->request->getGet('limit') ?? 12)));
        $db    = Database::connect('default');

        $rows = $db->query(
            <<<'SQL'
                SELECT
                    a.anime_id,
                    a.title,
                    a.title_english,
                    a.image_url,
                    mt.type_name,
                    a.episodes,
                    a.status,
                    a.aired_from,
                    a.premiered_season,
                    a.premiered_year,
                    a.score,
                    a.synopsis,
                    a.trailer_youtube_id,
                    ar.rating_code,
                    m.screening_status,
                    m.release_note,
                    (
                        SELECT string_agg(g.genre_name::text, ', ' ORDER BY g.genre_name::text)
                        FROM anitrack.anime_genre ag
                        JOIN anitrack.genre g ON g.genre_id = ag.genre_id
                        WHERE ag.anime_id = a.anime_id
                    ) AS genres,
                    (
                        SELECT string_agg(c.company_name::text, ', ' ORDER BY c.company_name::text)
                        FROM anitrack.anime_company ac
                        JOIN anitrack.company c ON c.company_id = ac.company_id
                        WHERE ac.anime_id = a.anime_id AND ac.role = 'studio'
                    ) AS studios
                FROM anitrack.anime a
                LEFT JOIN anitrack.media_type mt ON mt.type_id = a.type_id
                LEFT JOIN anitrack.age_rating ar ON ar.rating_id = a.rating_id
                LEFT JOIN anitrack.anime_cinema_map m ON m.anime_id = a.anime_id
                WHERE a.status = 'Not yet aired'
                   OR m.screening_status = 'UPCOMING'
                ORDER BY
                    CASE WHEN m.screening_status = 'UPCOMING' THEN 0 ELSE 1 END,
                    a.aired_from ASC NULLS LAST,
                    a.premiered_year ASC NULLS LAST,
                    a.anime_id DESC
                LIMIT ?
            SQL,
            [$limit]
        )->getResultArray();

        foreach ($rows as &$row) {
            $row['anime_id']       = (int) $row['anime_id'];
            $row['episodes']       = (int) ($row['episodes'] ?? 0);
            $row['score']          = $row['score'] !== null ? (float) $row['score'] : null;
            $row['premiered_year'] = $row['premiered_year'] !== null ? (int) $row['premiered_year'] : null;
            $row['is_theatrical']  = ($row['screening_status'] === 'UPCOMING');
            $row['upcoming_label'] = match (true) {
                $row['screening_status'] === 'UPCOMING' => 'Segera di Bioskop',
                $row['type_name'] === 'Movie'           => 'Film Mendatang',
                default                                 => 'Akan Hadir',
            };
        }
        unset($row);

        $response = $this->respondSuccess($rows, 'Daftar anime yang akan datang.', 200, [
            'total' => count($rows),
        ]);

        return $this->withPublicCache($response, 90, 300);
    }

    /**
     * GET /api/v1/anime/{id}/characters
     * Daftar karakter utama & pengisi suara (seiyuu) untuk satu judul anime.
     */
    public function characters($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Anime tidak ditemukan.', 404);
        }

        $characters = $this->animeModel->getCharacters((int) $id);

        return $this->respondSuccess($characters, 'Daftar karakter dan pengisi suara anime.', 200, [
            'total' => count($characters),
        ]);
    }

    /**
     * GET /api/v1/anime/{id}/recommendations
     * Rekomendasi anime serupa dari katalog AniCine (PL/pgSQL `fn_rekomendasi_anime`).
     */
    public function recommendations($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Anime tidak ditemukan.', 404);
        }

        $limit = min(12, max(1, (int) ($this->request->getGet('limit') ?? 6)));
        $recs  = $this->animeModel->getRecommendations((int) $id, $limit);

        return $this->respondSuccess($recs, 'Rekomendasi anime serupa.', 200, [
            'total' => count($recs),
        ]);
    }

    /**
     * GET /api/v1/anime/theatrical
     * Daftar KHUSUS anime yang sedang tayang (NOW_SHOWING) atau akan tayang (UPCOMING) di bioskop Medan.
     */
    public function theatrical()
    {
        $statusParam  = strtoupper(trim((string) ($this->request->getGet('status') ?? '')));
        $statusFilter = in_array($statusParam, ['NOW_SHOWING', 'UPCOMING'], true) ? $statusParam : null;

        $data     = $this->animeModel->getTheatricalList($statusFilter);
        $cinema   = new CinemaService();
        $movieIds = [];

        foreach ($data as $anime) {
            if (! empty($anime['cinema_movie_id'])) {
                $movieIds[] = (int) $anime['cinema_movie_id'];
            }
        }

        // Ambil seluruh jadwal dalam satu panggilan batch (tanpa N+1 HTTP/SQL query)
        try {
            $showtimesByMovie = $cinema->getShowtimesForMappedMovies($movieIds);
        } catch (Exception $e) {
            $showtimesByMovie = [];
        }

        foreach ($data as &$anime) {
            $movieId                   = isset($anime['cinema_movie_id']) ? (int) $anime['cinema_movie_id'] : 0;
            $anime['cinema_showtimes'] = $movieId > 0 ? ($showtimesByMovie[$movieId] ?? []) : [];
        }
        unset($anime);

        $response = $this->respondSuccess(
            $data,
            'Daftar anime yang sedang atau akan tayang di bioskop Medan beserta jadwal penayangan.',
            200,
            ['total' => count($data)]
        );

        return $this->withPublicCache($response, 60, 180);
    }

    /**
     * GET /api/v1/anime/{id}
     * Detail lengkap anime + otomatis menyematkan `cinema_showtimes` bila berstatus NOW_SHOWING / UPCOMING.
     */
    public function show($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError("Anime dengan ID {$id} tidak ditemukan.", 404);
        }

        $data = $this->animeModel->getRichDetail((int) $id);
        if ($data === null) {
            return $this->respondError("Anime dengan ID {$id} tidak ditemukan.", 404);
        }

        // Jika anime sedang/akan tayang di bioskop, sematkan jadwal dari CinemaService (read-only)
        if (! empty($data['is_theatrical']) && ! empty($data['cinema_movie_id'])) {
            try {
                $cinema                   = new CinemaService();
                $movieId                  = (int) $data['cinema_movie_id'];
                $grouped                  = $cinema->getShowtimesForMappedMovies([$movieId]);
                $data['cinema_showtimes'] = $grouped[$movieId] ?? [];
            } catch (Exception $e) {
                $data['cinema_showtimes'] = [];
            }
        } else {
            $data['cinema_showtimes'] = [];
        }

        // Sematkan tautan platform tonton legal (dan fallback pencarian resmi bila belum ada tautan langsung)
        $db    = Database::connect('default');
        $links = $db->query(
            <<<'SQL'
                SELECT link_id, anime_id, platform_name, watch_url, access_type, region, note, version
                FROM anitrack.anime_streaming_link
                WHERE anime_id = ?
                ORDER BY
                    CASE access_type
                        WHEN 'FREE' THEN 1
                        WHEN 'FREEMIUM' THEN 2
                        WHEN 'SUBSCRIPTION' THEN 3
                        ELSE 4
                    END,
                    platform_name ASC
            SQL,
            [(int) $id]
        )->getResultArray();

        foreach ($links as &$link) {
            $link['link_id']  = (int) $link['link_id'];
            $link['anime_id'] = (int) $link['anime_id'];
            $link['version']  = (int) ($link['version'] ?? 1);
        }
        unset($link);

        $data['streaming_links'] = $links;
        $data['fallback_watch_searches'] = $links === []
            ? StreamingLink::buildFallbackSearches(
                (string) $data['title'],
                $data['status'] ?? null,
                $data['screening_status'] ?? null
            )
            : [];

        // Sematkan karakter & pengisi suara serta 6 rekomendasi anime serupa dari katalog sendiri
        $data['characters']      = $this->animeModel->getCharacters((int) $id);
        $data['recommendations'] = $this->animeModel->getRecommendations((int) $id, 6);

        return $this->respondSuccess($data, 'Detail anime.');
    }

    /**
     * POST /api/v1/anime (Admin Only)
     * Menambahkan judul anime baru ke `db_anitrack` dengan pencatatan audit otomatis.
     */
    public function create()
    {
        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        unset($input['anime_id'], $input['version']);

        $db = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            if (! $this->animeModel->insert($input)) {
                $db->transRollback();

                return $this->respondValidationError($this->animeModel->errors());
            }

            $insertedId = (int) $this->animeModel->getInsertID();
            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            return $this->respondValidationError(['database' => 'Data tidak memenuhi aturan integritas basis data.']);
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Anime::create] ' . $e->getMessage());

            return $this->respondError('Terjadi kesalahan saat menyimpan anime baru.', 500);
        }

        return $this->respondSuccess($this->animeModel->getRichDetail($insertedId), 'Anime berhasil ditambahkan.', 201);
    }

    /**
     * PUT /api/v1/anime/{id} (Admin Only)
     * Memperbarui data anime dengan Optimistic Locking (kolom `version`).
     */
    public function update($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError("Anime dengan ID {$id} tidak ditemukan.", 404);
        }

        $animeId  = (int) $id;
        $existing = $this->animeModel->find($animeId);
        if ($existing === null) {
            return $this->respondError("Anime dengan ID {$animeId} tidak ditemukan.", 404);
        }

        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        // Pemeriksaan Optimistic Locking jika client mengirim versi baris
        $currentVersion = (int) ($existing['version'] ?? 1);
        if (isset($input['version']) && (int) $input['version'] !== $currentVersion) {
            return $this->respondError(
                'Konflik pembaruan: data anime ini telah diubah oleh admin lain. Muat ulang data terbaru sebelum menyimpan.',
                409
            );
        }

        $input['anime_id'] = $animeId;
        $input['version']  = $currentVersion + 1;

        $db = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            if (! $this->animeModel->update($animeId, $input)) {
                $db->transRollback();

                return $this->respondValidationError($this->animeModel->errors());
            }

            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            return $this->respondValidationError(['database' => 'Pembaruan ditolak karena melanggar batasan integritas data.']);
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Anime::update] ' . $e->getMessage());

            return $this->respondError('Terjadi kesalahan saat memperbarui data anime.', 500);
        }

        return $this->respondSuccess($this->animeModel->getRichDetail($animeId), 'Data anime berhasil diperbarui.');
    }

    /**
     * DELETE /api/v1/anime/{id} (Admin Only)
     * Menghapus data anime dan menangani constraint ON DELETE RESTRICT dengan HTTP 409 Conflict.
     */
    public function delete($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError("Anime dengan ID {$id} tidak ditemukan.", 404);
        }

        $animeId  = (int) $id;
        $existing = $this->animeModel->find($animeId);
        if ($existing === null) {
            return $this->respondError("Anime dengan ID {$animeId} tidak ditemukan.", 404);
        }

        $db = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());
            $this->animeModel->delete($animeId);
            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            return $this->respondError(
                "Anime ID {$animeId} tidak dapat dihapus karena masih memiliki relasi pada daftar tontonan atau ulasan pengguna.",
                409
            );
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Anime::delete] ' . $e->getMessage());

            return $this->respondError('Terjadi kesalahan saat menghapus anime.', 500);
        }

        return $this->respondSuccess(['anime_id' => $animeId], "Anime ID {$animeId} berhasil dihapus.");
    }
}
