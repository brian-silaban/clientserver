<?php

namespace App\Controllers\Api;

use App\Services\RlsContextService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use Throwable;

/**
 * Controller API Tautan Tonton Legal (`/api/v1/anime/{id}/streaming-links`, `/api/v1/admin/streaming-links/*`)
 *
 * Mengelola tautan platform streaming anime resmi (Crunchyroll, Muse Indonesia, Ani-One Asia,
 * Netflix, Bstation, iQIYI, Prime Video, dll.) dengan validasi ketat protokol `https://`
 * untuk mencegah tautan berbahaya (`javascript:`, phishing non-HTTPS).
 */
class StreamingLink extends BaseApiController
{
    private const ALLOWED_ACCESS_TYPES = ['FREE', 'FREEMIUM', 'SUBSCRIPTION', 'RENT'];

    /**
     * Membangun daftar tautan pencarian resmi (fallback) apabila suatu judul anime
     * belum memiliki tautan langsung di tabel `anitrack.anime_streaming_link`.
     *
     * @return list<array<string, string>>
     */
    public static function buildFallbackSearches(string $animeTitle, ?string $airingStatus = null, ?string $screeningStatus = null): array
    {
        if ($airingStatus === 'Not yet aired' || $screeningStatus === 'UPCOMING') {
            return [];
        }

        $encoded = rawurlencode(trim($animeTitle));
        if ($encoded === '') {
            return [];
        }

        return [
            [
                'platform_name' => 'Crunchyroll',
                'search_url'    => "https://www.crunchyroll.com/search?q={$encoded}",
                'access_type'   => 'SUBSCRIPTION',
                'label'         => 'Cari di Crunchyroll',
            ],
            [
                'platform_name' => 'Muse Indonesia',
                'search_url'    => "https://www.youtube.com/@MuseIndonesia/search?query={$encoded}",
                'access_type'   => 'FREE',
                'label'         => 'Cari di Muse Indonesia (YouTube)',
            ],
            [
                'platform_name' => 'Bstation',
                'search_url'    => "https://www.bilibili.tv/id/search-result?q={$encoded}",
                'access_type'   => 'FREEMIUM',
                'label'         => 'Cari di Bstation',
            ],
        ];
    }

    /**
     * GET /api/v1/anime/{anime_id}/streaming-links
     * Endpoint publik daftar tautan platform tonton legal untuk satu judul anime.
     */
    public function byAnime($animeIdParam = null)
    {
        if (! ctype_digit((string) $animeIdParam)) {
            return $this->respondError('Anime tidak ditemukan.', 404);
        }

        $animeId = (int) $animeIdParam;
        $db      = Database::connect('default');

        $anime = $db->query(
            <<<'SQL'
                SELECT a.anime_id, a.title, a.status, m.screening_status
                FROM anitrack.anime a
                LEFT JOIN anitrack.anime_cinema_map m ON m.anime_id = a.anime_id
                WHERE a.anime_id = ?
                LIMIT 1
            SQL,
            [$animeId]
        )->getRowArray();

        if ($anime === null) {
            return $this->respondError("Anime dengan ID {$animeId} tidak ditemukan.", 404);
        }

        $links = $db->query(
            <<<'SQL'
                SELECT link_id, anime_id, platform_name, watch_url, access_type, region, note, version, updated_at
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
            [$animeId]
        )->getResultArray();

        foreach ($links as &$link) {
            $link = $this->formatLinkRow($link);
        }
        unset($link);

        $fallbackSearches = $links === []
            ? self::buildFallbackSearches((string) $anime['title'], $anime['status'] ?? null, $anime['screening_status'] ?? null)
            : [];

        return $this->respondSuccess([
            'anime_id'          => $animeId,
            'links'             => $links,
            'fallback_searches' => $fallbackSearches,
        ], 'Daftar tautan platform tonton legal.');
    }

    /**
     * GET /api/v1/admin/streaming-links
     * Daftar seluruh tautan tonton legal untuk panel Admin (dengan pencarian & paginasi).
     */
    public function adminIndex()
    {
        $q        = trim((string) ($this->request->getGet('q') ?? ''));
        $platform = trim((string) ($this->request->getGet('platform') ?? ''));
        $page     = $this->getPage();
        $perPage  = $this->getPerPage(20, 100);
        $offset   = ($page - 1) * $perPage;

        $where  = [];
        $params = [];

        if ($q !== '') {
            $where[]  = '(a.title ILIKE ? OR s.platform_name ILIKE ? OR s.watch_url ILIKE ?)';
            $pattern  = '%' . $q . '%';
            $params[] = $pattern;
            $params[] = $pattern;
            $params[] = $pattern;
        }

        if ($platform !== '') {
            $where[]  = 's.platform_name ILIKE ?';
            $params[] = $platform;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $db       = Database::connect('default');

        $totalData = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM anitrack.anime_streaming_link s JOIN anitrack.anime a ON a.anime_id = s.anime_id {$whereSql}",
            $params
        )->getRowArray()['cnt'] ?? 0);

        $rows = $db->query(
            <<<SQL
                SELECT
                    s.*,
                    a.title AS anime_title,
                    a.image_url AS anime_image_url
                FROM anitrack.anime_streaming_link s
                JOIN anitrack.anime a ON a.anime_id = s.anime_id
                {$whereSql}
                ORDER BY s.updated_at DESC, s.link_id DESC
                LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        foreach ($rows as &$row) {
            $row = $this->formatLinkRow($row);
        }
        unset($row);

        return $this->respondSuccess($rows, 'Daftar tautan platform tonton legal.', 200, [
            'pager' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => max(1, (int) ceil($totalData / $perPage)),
            ],
        ]);
    }

    /**
     * POST /api/v1/admin/streaming-links (Admin Only)
     * Menambahkan tautan streaming legal baru untuk suatu judul anime.
     */
    public function create()
    {
        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        [$validated, $errors] = $this->validateLinkPayload($input, true);
        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $db = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            $insertResult = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.anime_streaming_link (
                        anime_id, platform_name, watch_url, access_type, region, note
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                    RETURNING *
                SQL,
                [
                    $validated['anime_id'],
                    $validated['platform_name'],
                    $validated['watch_url'],
                    $validated['access_type'],
                    $validated['region'],
                    $validated['note'],
                ]
            );

            if ($insertResult === false) {
                $dbError = (string) ($db->error()['message'] ?? '');
                $db->transRollback();

                if (str_contains($dbError, 'uq_asl_anime_platform') || str_contains($dbError, '23505')) {
                    return $this->respondError('Tautan untuk platform tersebut pada anime ini sudah terdaftar.', 409);
                }
                if (str_contains($dbError, '23503') || str_contains($dbError, 'foreign key')) {
                    return $this->respondValidationError(['anime_id' => 'ID anime tidak ditemukan di katalog db_anitrack.']);
                }

                return $this->respondError('Gagal menyimpan tautan tonton legal.', 500);
            }

            $inserted = $insertResult->getRowArray();
            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            if (str_contains($e->getMessage(), 'uq_asl_anime_platform') || str_contains($e->getMessage(), '23505')) {
                return $this->respondError('Tautan untuk platform tersebut pada anime ini sudah terdaftar.', 409);
            }
            if (str_contains($e->getMessage(), '23503') || str_contains($e->getMessage(), 'foreign key')) {
                return $this->respondValidationError(['anime_id' => 'ID anime tidak ditemukan di katalog db_anitrack.']);
            }

            return $this->respondError('Gagal menyimpan tautan tonton legal.', 500);
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[StreamingLink::create] ' . $e->getMessage());

            return $this->respondError('Terjadi kesalahan saat menyimpan tautan tonton legal.', 500);
        }

        return $this->respondSuccess($this->formatLinkRow($inserted), 'Tautan tonton legal berhasil ditambahkan.', 201);
    }

    /**
     * PUT /api/v1/admin/streaming-links/{id} (Admin Only)
     * Memperbarui tautan streaming legal dengan Optimistic Locking (`version`).
     */
    public function update($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Tautan tonton legal tidak ditemukan.', 404);
        }

        $linkId = (int) $id;
        $input  = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $db       = Database::connect('default');
        $existing = $db->query(
            'SELECT * FROM anitrack.anime_streaming_link WHERE link_id = ? LIMIT 1',
            [$linkId]
        )->getRowArray();

        if ($existing === null) {
            return $this->respondError("Tautan ID {$linkId} tidak ditemukan.", 404);
        }

        $currentVersion = (int) ($existing['version'] ?? 1);
        if (isset($input['version']) && (int) $input['version'] !== $currentVersion) {
            return $this->respondError('Konflik versi data tautan. Muat ulang halaman sebelum menyimpan.', 409);
        }

        $merged = array_merge($existing, $input);
        [$validated, $errors] = $this->validateLinkPayload($merged, false);
        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            $updated = $db->query(
                <<<'SQL'
                    UPDATE anitrack.anime_streaming_link
                    SET platform_name = ?,
                        watch_url     = ?,
                        access_type   = ?,
                        region        = ?,
                        note          = ?,
                        version       = version + 1,
                        updated_at    = now()
                    WHERE link_id = ?
                    RETURNING *
                SQL,
                [
                    $validated['platform_name'],
                    $validated['watch_url'],
                    $validated['access_type'],
                    $validated['region'],
                    $validated['note'],
                    $linkId,
                ]
            );

            if ($updated === false) {
                $dbError = (string) ($db->error()['message'] ?? '');
                $db->transRollback();

                if (str_contains($dbError, 'uq_asl_anime_platform') || str_contains($dbError, '23505')) {
                    return $this->respondError('Platform tersebut sudah terdaftar untuk anime ini.', 409);
                }

                return $this->respondError('Gagal memperbarui tautan tonton legal.', 500);
            }

            $row = $updated->getRowArray();
            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            if (str_contains($e->getMessage(), 'uq_asl_anime_platform') || str_contains($e->getMessage(), '23505')) {
                return $this->respondError('Platform tersebut sudah terdaftar untuk anime ini.', 409);
            }

            return $this->respondError('Gagal memperbarui tautan tonton legal.', 500);
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[StreamingLink::update] ' . $e->getMessage());

            return $this->respondError('Terjadi kesalahan saat memperbarui tautan tonton legal.', 500);
        }

        return $this->respondSuccess($this->formatLinkRow($row), 'Tautan tonton legal berhasil diperbarui.');
    }

    /**
     * DELETE /api/v1/admin/streaming-links/{id} (Admin Only)
     * Menghapus tautan tonton legal.
     */
    public function delete($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Tautan tonton legal tidak ditemukan.', 404);
        }

        $linkId = (int) $id;
        $db     = Database::connect('default');

        $db->transBegin();
        RlsContextService::applyTransactionContext($db, $this->getAuthUser());

        $deleted = $db->query(
            'DELETE FROM anitrack.anime_streaming_link WHERE link_id = ? RETURNING link_id',
            [$linkId]
        )->getRowArray();

        $db->transCommit();

        if ($deleted === null) {
            return $this->respondError("Tautan ID {$linkId} tidak ditemukan.", 404);
        }

        return $this->respondSuccess(['link_id' => $linkId], 'Tautan tonton legal berhasil dihapus.');
    }

    /**
     * Validasi ketat payload tautan tonton legal (wajib HTTPS valid, anti javascript:/URL berbahaya).
     *
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function validateLinkPayload(array $input, bool $requireAnimeId): array
    {
        $animeId      = isset($input['anime_id']) && ctype_digit((string) $input['anime_id']) ? (int) $input['anime_id'] : 0;
        $platformName = trim((string) ($input['platform_name'] ?? ''));
        $watchUrl     = trim((string) ($input['watch_url'] ?? ''));
        $accessType   = strtoupper(trim((string) ($input['access_type'] ?? 'SUBSCRIPTION')));
        $region       = strtoupper(trim((string) ($input['region'] ?? 'ID')));
        $noteRaw      = isset($input['note']) ? trim((string) $input['note']) : '';
        $note         = $noteRaw !== '' ? $noteRaw : null;

        $errors = [];

        if ($requireAnimeId && $animeId <= 0) {
            $errors['anime_id'] = 'ID anime wajib berupa angka positif.';
        }

        if (mb_strlen($platformName) < 2 || mb_strlen($platformName) > 60) {
            $errors['platform_name'] = 'Nama platform wajib diisi antara 2 hingga 60 karakter.';
        }

        $parsedUrl = parse_url($watchUrl);
        $isHttps   = is_array($parsedUrl)
            && strtolower((string) ($parsedUrl['scheme'] ?? '')) === 'https'
            && ! empty($parsedUrl['host'])
            && filter_var($watchUrl, FILTER_VALIDATE_URL) !== false;

        if (! $isHttps || mb_strlen($watchUrl) > 500) {
            $errors['watch_url'] = 'URL tonton wajib menggunakan protokol https:// yang valid (maksimal 500 karakter).';
        }

        if (! in_array($accessType, self::ALLOWED_ACCESS_TYPES, true)) {
            $errors['access_type'] = 'Jenis akses harus salah satu dari: FREE, FREEMIUM, SUBSCRIPTION, atau RENT.';
        }

        if ($region === '' || mb_strlen($region) > 20) {
            $errors['region'] = 'Kode wilayah (region) wajib diisi maksimal 20 karakter (contoh: ID, SEA, GLOBAL).';
        }

        if ($note !== null && mb_strlen($note) > 120) {
            $errors['note'] = 'Catatan maksimal 120 karakter.';
        }

        return [[
            'anime_id'      => $animeId,
            'platform_name' => $platformName,
            'watch_url'     => $watchUrl,
            'access_type'   => $accessType,
            'region'        => $region,
            'note'          => $note,
        ], $errors];
    }

    /**
     * Menormalisasi tipe data baris tautan legal dari PostgreSQL.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatLinkRow(array $row): array
    {
        $row['link_id']  = (int) $row['link_id'];
        $row['anime_id'] = (int) $row['anime_id'];
        $row['version']  = (int) ($row['version'] ?? 1);

        return $row;
    }
}
