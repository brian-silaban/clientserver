<?php

namespace App\Controllers\Api;

use App\Libraries\CinemaService;
use App\Libraries\SoundtrackService;
use App\Services\RlsContextService;
use App\Services\UserRankService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use Throwable;

/**
 * Controller API Admin (`/api/v1/admin/*`)
 * Seluruh endpoint pada controller ini dilindungi oleh filter `jwt:admin`.
 *
 * Mencakup:
 * - Dashboard metrik sistem (katalog, penayangan bioskop, ulasan komunitas, tautan legal, audit)
 * - Manajemen pemetaan dinamis anime <-> film bioskop (`anitrack.anime_cinema_map`)
 * - Moderasi ulasan komunitas (`anitrack.anime_review`)
 * - Manajemen akun pengguna & role (`anitrack.app_user`)
 * - Audit Log Viewer (`anitrack.audit_log`)
 */
class Admin extends BaseApiController
{
    /**
     * GET /api/v1/admin/dashboard
     * Ringkasan statistik katalog, penayangan bioskop, ulasan komunitas, tautan legal, akun, dan audit.
     */
    public function dashboard()
    {
        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        $db->transBegin();
        RlsContextService::applyTransactionContext($db, $authUser);

        $animeCount     = (int) ($db->query('SELECT COUNT(*) AS cnt FROM anitrack.anime')->getRowArray()['cnt'] ?? 0);
        $nowShowingCnt  = (int) ($db->query("SELECT COUNT(*) AS cnt FROM anitrack.anime_cinema_map WHERE screening_status = 'NOW_SHOWING'")->getRowArray()['cnt'] ?? 0);
        $upcomingCnt    = (int) ($db->query("SELECT COUNT(*) AS cnt FROM anitrack.anime_cinema_map WHERE screening_status = 'UPCOMING'")->getRowArray()['cnt'] ?? 0);
        $registeredUser = (int) ($db->query('SELECT COUNT(*) AS cnt FROM anitrack.app_user WHERE email IS NOT NULL')->getRowArray()['cnt'] ?? 0);
        $reviewStats    = $db->query(<<<'SQL'
            SELECT
                COUNT(*) AS total_reviews,
                COUNT(*) FILTER (WHERE is_hidden = false) AS visible_reviews,
                COUNT(*) FILTER (WHERE is_hidden = true) AS hidden_reviews,
                ROUND(AVG(rating) FILTER (WHERE is_hidden = false)::numeric, 2) AS avg_community_rating
            FROM anitrack.anime_review
        SQL)->getRowArray();

        $streamingLinkCnt = (int) ($db->query(
            'SELECT COUNT(*) AS cnt FROM anitrack.anime_streaming_link'
        )->getRowArray()['cnt'] ?? 0);

        $audit24h = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM anitrack.audit_log WHERE changed_at >= now() - interval '24 hours'"
        )->getRowArray()['cnt'] ?? 0);

        $openReviewReports = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM anitrack.review_report WHERE status = 'OPEN'"
        )->getRowArray()['cnt'] ?? 0);

        $openProfileReports = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM anitrack.user_profile_report WHERE status = 'OPEN'"
        )->getRowArray()['cnt'] ?? 0);

        $newFeedbackCnt = 0;
        $hasFeedbackTbl = $db->query("SELECT to_regclass('anitrack.user_feedback') IS NOT NULL AS ok")->getRowArray();
        if (($hasFeedbackTbl['ok'] ?? false) === true || ($hasFeedbackTbl['ok'] ?? '') === 't') {
            $newFeedbackCnt = (int) ($db->query(
                "SELECT COUNT(*) AS cnt FROM anitrack.user_feedback WHERE status = 'NEW'"
            )->getRowArray()['cnt'] ?? 0);
        }

        $activeUsersCnt = (int) ($db->query(
            'SELECT COUNT(*) AS cnt FROM anitrack.app_user WHERE email IS NOT NULL AND is_active = true'
        )->getRowArray()['cnt'] ?? 0);

        $adminUsersCnt = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM anitrack.app_user WHERE email IS NOT NULL AND role = 'admin'"
        )->getRowArray()['cnt'] ?? 0);

        // Distribusi level pengguna terdaftar (Lv. 1 s.d. Lv. 6)
        $levelRows = $db->query(<<<'SQL'
            SELECT
                CASE WHEN role = 'admin' THEN 6 ELSE COALESCE(level, 1) END AS resolved_level,
                COUNT(*) AS cnt
            FROM anitrack.app_user
            WHERE email IS NOT NULL
            GROUP BY 1
            ORDER BY 1 ASC
        SQL)->getResultArray();

        $levelMap = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0];
        foreach ($levelRows as $lr) {
            $lvl = max(1, min(6, (int) ($lr['resolved_level'] ?? 1)));
            $levelMap[$lvl] += (int) ($lr['cnt'] ?? 0);
        }

        $levelTitles = [
            1 => ['rank_key' => 'mortal', 'rank_title' => 'Mortal'],
            2 => ['rank_key' => 'apostle', 'rank_title' => 'Apostle'],
            3 => ['rank_key' => 'demigod', 'rank_title' => 'Demigod'],
            4 => ['rank_key' => 'monarch', 'rank_title' => 'Monarch'],
            5 => ['rank_key' => 'celestial', 'rank_title' => 'Celestial'],
            6 => ['rank_key' => 'supreme_being', 'rank_title' => 'Supreme Being'],
        ];
        $levelDistribution = [];
        foreach ($levelMap as $lvl => $cnt) {
            $levelDistribution[] = [
                'level'      => $lvl,
                'rank_key'   => $levelTitles[$lvl]['rank_key'],
                'rank_title' => $levelTitles[$lvl]['rank_title'],
                'count'      => $cnt,
            ];
        }

        // 5 anime dengan ulasan komunitas terbanyak & rata-rata rating komunitasnya
        $topReviewedRows = $db->query(<<<'SQL'
            SELECT anime_id, title, image_url, score, community_score, community_review_count
            FROM anitrack.anime
            WHERE community_review_count > 0
            ORDER BY community_review_count DESC, community_score DESC NULLS LAST, anime_id ASC
            LIMIT 5
        SQL)->getResultArray();

        foreach ($topReviewedRows as &$tr) {
            $tr['anime_id']               = (int) $tr['anime_id'];
            $tr['score']                  = $tr['score'] !== null ? (float) $tr['score'] : null;
            $tr['community_score']        = $tr['community_score'] !== null ? (float) $tr['community_score'] : null;
            $tr['community_review_count'] = (int) $tr['community_review_count'];
        }
        unset($tr);

        // 6 aktivitas audit terbaru beserta resolusi username pelaku
        $recentAuditRows = $db->query(<<<'SQL'
            SELECT
                l.id,
                l.table_name,
                l.operation,
                l.row_pk,
                l.app_user,
                u.username AS actor_username,
                l.changed_at
            FROM anitrack.audit_log l
            LEFT JOIN anitrack.app_user u
                ON u.user_id = CASE WHEN l.app_user ~ '^[0-9]+$' THEN l.app_user::integer ELSE NULL END
            ORDER BY l.id DESC
            LIMIT 6
        SQL)->getResultArray();

        foreach ($recentAuditRows as &$ra) {
            $ra['id'] = (int) $ra['id'];
        }
        unset($ra);

        $db->transCommit();

        return $this->respondSuccess([
            'total_anime'       => $animeCount,
            'now_showing_count' => $nowShowingCnt,
            'upcoming_count'    => $upcomingCnt,
            'registered_users'  => $registeredUser,
            'users_summary'     => [
                'total'  => $registeredUser,
                'active' => $activeUsersCnt,
                'admins' => $adminUsersCnt,
            ],
            'level_distribution' => $levelDistribution,
            'top_reviewed_anime' => $topReviewedRows,
            'recent_activities'  => $recentAuditRows,
            'community'          => [
                'total_reviews'         => (int) ($reviewStats['total_reviews'] ?? 0),
                'visible_reviews'       => (int) ($reviewStats['visible_reviews'] ?? 0),
                'hidden_reviews'        => (int) ($reviewStats['hidden_reviews'] ?? 0),
                'avg_community_rating'  => isset($reviewStats['avg_community_rating']) && $reviewStats['avg_community_rating'] !== null
                    ? (float) $reviewStats['avg_community_rating']
                    : null,
                'total_streaming_links' => $streamingLinkCnt,
            ],
            'open_reports'      => [
                'review'  => $openReviewReports,
                'profile' => $openProfileReports,
                'total'   => $openReviewReports + $openProfileReports,
            ],
            'new_feedback_count'    => $newFeedbackCnt,
            'audit_events_24h'      => $audit24h,
            'cinema_connection'     => (new CinemaService())->getStatus(),
            'soundtrack_connection' => (new SoundtrackService())->getStatus(),
        ], 'Ringkasan dashboard administrator AniCine.');
    }

    /**
     * GET /api/v1/admin/theatrical
     * Daftar seluruh pemetaan anime <-> film bioskop (termasuk status ENDED) + daftar film partner.
     */
    public function theatricalList()
    {
        $db   = Database::connect('default');
        $rows = $db->query(<<<'SQL'
            SELECT
                m.*,
                a.title AS anime_title,
                a.image_url AS anime_image_url,
                a.score AS anime_score
            FROM anitrack.anime_cinema_map m
            JOIN anitrack.anime a ON a.anime_id = m.anime_id
            ORDER BY m.is_featured DESC, m.map_id ASC
        SQL)->getResultArray();

        foreach ($rows as &$row) {
            $row['map_id']          = (int) $row['map_id'];
            $row['anime_id']        = (int) $row['anime_id'];
            $row['cinema_movie_id'] = $row['cinema_movie_id'] !== null ? (int) $row['cinema_movie_id'] : null;
            $row['is_featured']     = ($row['is_featured'] === true || $row['is_featured'] === 't');
            $row['version']         = (int) ($row['version'] ?? 1);
        }
        unset($row);

        return $this->respondSuccess($rows, 'Daftar pemetaan anime bioskop.', 200, [
            'total' => count($rows),
        ]);
    }

    /**
     * POST /api/v1/admin/theatrical
     * Menambahkan pemetaan baru antara anime (`db_anitrack`) dan film bioskop partner.
     */
    public function createTheatrical()
    {
        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $animeId          = isset($input['anime_id']) && ctype_digit((string) $input['anime_id']) ? (int) $input['anime_id'] : 0;
        $rawCinemaMovieId = $input['cinema_movie_id'] ?? null;
        $cinemaMovieId    = null;
        $screeningStatus  = strtoupper(trim((string) ($input['screening_status'] ?? 'NOW_SHOWING')));
        $isFeatured       = ! empty($input['is_featured']);
        $releaseNote      = isset($input['release_note']) && trim((string) $input['release_note']) !== '' ? trim((string) $input['release_note']) : null;

        $errors = [];
        if ($animeId <= 0) {
            $errors['anime_id'] = 'Judul anime wajib dipilih.';
        }
        if ($rawCinemaMovieId !== null && $rawCinemaMovieId !== '') {
            if (! ctype_digit((string) $rawCinemaMovieId) || (int) $rawCinemaMovieId <= 0) {
                $errors['cinema_movie_id'] = 'ID film bioskop (opsional) harus berupa angka positif.';
            } else {
                $cinemaMovieId = (int) $rawCinemaMovieId;
            }
        }
        if (! in_array($screeningStatus, ['NOW_SHOWING', 'UPCOMING', 'ENDED'], true)) {
            $errors['screening_status'] = 'Status tayang harus salah satu dari: NOW_SHOWING, UPCOMING, atau ENDED.';
        }

        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $db = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            $insertResult = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.anime_cinema_map (
                        anime_id, cinema_movie_id, screening_status, is_featured, release_note
                    )
                    VALUES (?, ?, ?, ?, ?)
                    RETURNING *
                SQL,
                [$animeId, $cinemaMovieId, $screeningStatus, $isFeatured ? 'true' : 'false', $releaseNote]
            );

            if ($insertResult === false) {
                $dbError = (string) ($db->error()['message'] ?? '');
                $db->transRollback();

                if (str_contains($dbError, '23505') || str_contains($dbError, 'unique')) {
                    return $this->respondError('Anime atau ID film bioskop tersebut sudah dipetakan sebelumnya.', 409);
                }
                if (str_contains($dbError, '23503') || str_contains($dbError, 'foreign key')) {
                    return $this->respondValidationError(['anime_id' => 'ID anime tidak ditemukan di katalog db_anitrack.']);
                }

                return $this->respondError('Gagal menambahkan pemetaan anime bioskop.', 500);
            }

            $inserted = $insertResult->getRowArray();
            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            if (str_contains($e->getMessage(), '23505') || str_contains($e->getMessage(), 'unique')) {
                return $this->respondError('Anime atau ID film bioskop tersebut sudah dipetakan sebelumnya.', 409);
            }
            if (str_contains($e->getMessage(), '23503') || str_contains($e->getMessage(), 'foreign key')) {
                return $this->respondValidationError(['anime_id' => 'ID anime tidak ditemukan di katalog db_anitrack.']);
            }

            return $this->respondError('Gagal menambahkan pemetaan anime bioskop.', 500);
        }

        return $this->respondSuccess($inserted, 'Pemetaan anime bioskop berhasil ditambahkan.', 201);
    }

    /**
     * PUT /api/v1/admin/theatrical/{id}
     * Memperbarui status tayang / featured / catatan pemetaan (dengan optimistic locking `version`).
     */
    public function updateTheatrical($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Data pemetaan tidak ditemukan.', 404);
        }

        $mapId = (int) $id;
        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $db       = Database::connect('default');
        $existing = $db->query('SELECT * FROM anitrack.anime_cinema_map WHERE map_id = ? LIMIT 1', [$mapId])->getRowArray();
        if ($existing === null) {
            return $this->respondError("Pemetaan ID {$mapId} tidak ditemukan.", 404);
        }

        $currentVersion = (int) ($existing['version'] ?? 1);
        if (isset($input['version']) && (int) $input['version'] !== $currentVersion) {
            return $this->respondError('Konflik versi data pemetaan. Muat ulang halaman sebelum menyimpan.', 409);
        }

        $screeningStatus = isset($input['screening_status'])
            ? strtoupper(trim((string) $input['screening_status']))
            : (string) $existing['screening_status'];
        $isFeatured = array_key_exists('is_featured', $input)
            ? (bool) $input['is_featured']
            : ($existing['is_featured'] === true || $existing['is_featured'] === 't');
        $releaseNote = array_key_exists('release_note', $input)
            ? (trim((string) $input['release_note']) === '' ? null : trim((string) $input['release_note']))
            : $existing['release_note'];

        $cinemaMovieId = $existing['cinema_movie_id'] !== null ? (int) $existing['cinema_movie_id'] : null;
        if (array_key_exists('cinema_movie_id', $input)) {
            $rawMovie = $input['cinema_movie_id'];
            if ($rawMovie === null || $rawMovie === '') {
                $cinemaMovieId = null;
            } elseif (ctype_digit((string) $rawMovie) && (int) $rawMovie > 0) {
                $cinemaMovieId = (int) $rawMovie;
            } else {
                return $this->respondValidationError([
                    'cinema_movie_id' => 'ID film bioskop (opsional) harus berupa angka positif.',
                ]);
            }
        }

        if (! in_array($screeningStatus, ['NOW_SHOWING', 'UPCOMING', 'ENDED'], true)) {
            return $this->respondValidationError([
                'screening_status' => 'Status tayang harus NOW_SHOWING, UPCOMING, atau ENDED.',
            ]);
        }

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            $updated = $db->query(
                <<<'SQL'
                    UPDATE anitrack.anime_cinema_map
                    SET screening_status = ?, is_featured = ?, release_note = ?, cinema_movie_id = ?,
                        version = version + 1, updated_at = now()
                    WHERE map_id = ?
                    RETURNING *
                SQL,
                [$screeningStatus, $isFeatured ? 'true' : 'false', $releaseNote, $cinemaMovieId, $mapId]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            if (str_contains($e->getMessage(), '23505') || str_contains($e->getMessage(), 'unique')) {
                return $this->respondError('ID film bioskop tersebut sudah digunakan pada pemetaan lain.', 409);
            }
            log_message('error', '[Admin::updateTheatrical] ' . $e->getMessage());

            return $this->respondError('Gagal memperbarui data penayangan bioskop.', 500);
        }

        return $this->respondSuccess($updated, 'Pemetaan anime bioskop berhasil diperbarui.');
    }

    /**
     * DELETE /api/v1/admin/theatrical/{id}
     * Menghapus pemetaan anime dari daftar tayang bioskop.
     */
    public function deleteTheatrical($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Data pemetaan tidak ditemukan.', 404);
        }

        $mapId = (int) $id;
        $db    = Database::connect('default');

        $db->transBegin();
        RlsContextService::applyTransactionContext($db, $this->getAuthUser());

        $deleted = $db->query(
            'DELETE FROM anitrack.anime_cinema_map WHERE map_id = ? RETURNING map_id',
            [$mapId]
        )->getRowArray();

        $db->transCommit();

        if ($deleted === null) {
            return $this->respondError("Pemetaan ID {$mapId} tidak ditemukan.", 404);
        }

        return $this->respondSuccess(['map_id' => $mapId], 'Pemetaan anime bioskop berhasil dihapus.');
    }

    /**
     * GET /api/v1/admin/reviews
     * Moderasi seluruh ulasan komunitas (termasuk yang disembunyikan, melalui konteks RLS admin).
     */
    public function reviews()
    {
        $hiddenParam = strtolower(trim((string) ($this->request->getGet('hidden') ?? '')));
        $q           = trim((string) ($this->request->getGet('q') ?? ''));
        $page        = $this->getPage();
        $perPage     = $this->getPerPage(20, 100);
        $offset      = ($page - 1) * $perPage;
        $db          = Database::connect('default');

        $where  = [];
        $params = [];

        if ($hiddenParam === 'true' || $hiddenParam === '1') {
            $where[] = 'r.is_hidden = true';
        } elseif ($hiddenParam === 'false' || $hiddenParam === '0') {
            $where[] = 'r.is_hidden = false';
        }

        if ($q !== '') {
            $where[]  = '(a.title ILIKE ? OR u.username ILIKE ? OR r.title ILIKE ?)';
            $pattern  = '%' . $q . '%';
            $params[] = $pattern;
            $params[] = $pattern;
            $params[] = $pattern;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $db->transBegin();
        RlsContextService::applyTransactionContext($db, $this->getAuthUser());

        $totalData = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM anitrack.anime_review r JOIN anitrack.app_user u ON u.user_id = r.user_id JOIN anitrack.anime a ON a.anime_id = r.anime_id {$whereSql}",
            $params
        )->getRowArray()['cnt'] ?? 0);

        $rows = $db->query(
            <<<SQL
                SELECT
                    r.review_id,
                    r.user_id,
                    u.username,
                    u.email,
                    r.anime_id,
                    a.title AS anime_title,
                    r.rating,
                    r.title,
                    r.body,
                    r.is_spoiler,
                    r.is_hidden,
                    r.version,
                    r.created_at,
                    r.updated_at
                FROM anitrack.anime_review r
                JOIN anitrack.app_user u ON u.user_id = r.user_id
                JOIN anitrack.anime a ON a.anime_id = r.anime_id
                {$whereSql}
                ORDER BY r.created_at DESC, r.review_id DESC
                LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        $db->transCommit();

        foreach ($rows as &$row) {
            $row['review_id']  = (int) $row['review_id'];
            $row['user_id']    = (int) $row['user_id'];
            $row['anime_id']   = (int) $row['anime_id'];
            $row['rating']     = (int) $row['rating'];
            $row['is_spoiler'] = ($row['is_spoiler'] === true || $row['is_spoiler'] === 't');
            $row['is_hidden']  = ($row['is_hidden'] === true || $row['is_hidden'] === 't');
            $row['version']    = (int) ($row['version'] ?? 1);
        }
        unset($row);

        return $this->respondSuccess($rows, 'Daftar ulasan komunitas untuk moderasi.', 200, [
            'pager' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => max(1, (int) ceil($totalData / $perPage)),
            ],
        ]);
    }

    /**
     * PATCH /api/v1/admin/reviews/{id}/visibility
     * Admin menyembunyikan/menampilkan ulasan dalam transaksi ACID + rekalkulasi skor komunitas.
     */
    public function updateReviewVisibility($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Ulasan tidak ditemukan.', 404);
        }

        $input = $this->getJsonInput();
        if ($input === null || ! array_key_exists('is_hidden', $input)) {
            return $this->respondValidationError(['is_hidden' => 'Field is_hidden (boolean) wajib disertakan.']);
        }

        $reviewId = (int) $id;
        $isHidden = (bool) $input['is_hidden'];
        $db       = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            $existing = $db->query(
                'SELECT review_id, anime_id, user_id FROM anitrack.anime_review WHERE review_id = ? FOR UPDATE',
                [$reviewId]
            )->getRowArray();

            if ($existing === null) {
                $db->transRollback();

                return $this->respondError('Ulasan tidak ditemukan.', 404);
            }

            $animeId = (int) $existing['anime_id'];
            $db->query('SELECT anime_id FROM anitrack.anime WHERE anime_id = ? FOR UPDATE', [$animeId]);

            $updated = $db->query(
                <<<'SQL'
                    UPDATE anitrack.anime_review
                    SET is_hidden = ?, version = version + 1, updated_at = now()
                    WHERE review_id = ?
                    RETURNING review_id, anime_id, user_id, rating, title, is_spoiler, is_hidden, version, updated_at
                SQL,
                [$isHidden ? 'true' : 'false', $reviewId]
            )->getRowArray();

            $summaryRow = $db->query(
                'SELECT r_community_score, r_review_count FROM anitrack.fn_recalc_anime_community_score(?)',
                [$animeId]
            )->getRowArray();

            // Rekalkulasi XP & gelar penulis ulasan secara atomik
            $db->query(
                'SELECT * FROM anitrack.fn_recalc_user_xp(?)',
                [(int) $existing['user_id']]
            );

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Admin::updateReviewVisibility] ' . $e->getMessage());

            return $this->respondError('Gagal memperbarui status visibilitas ulasan.', 500);
        }

        $updated['review_id']              = (int) $updated['review_id'];
        $updated['anime_id']               = (int) $updated['anime_id'];
        $updated['user_id']                = (int) $updated['user_id'];
        $updated['rating']                 = (int) $updated['rating'];
        $updated['is_spoiler']             = ($updated['is_spoiler'] === true || $updated['is_spoiler'] === 't');
        $updated['is_hidden']              = ($updated['is_hidden'] === true || $updated['is_hidden'] === 't');
        $updated['version']                = (int) ($updated['version'] ?? 1);
        $updated['community_score']        = $summaryRow['r_community_score'] !== null ? (float) $summaryRow['r_community_score'] : null;
        $updated['community_review_count'] = (int) ($summaryRow['r_review_count'] ?? 0);

        $label = $isHidden ? 'disembunyikan' : 'ditampilkan kembali';

        return $this->respondSuccess($updated, "Ulasan berhasil {$label} dan skor komunitas telah diperbarui.");
    }

    /**
     * GET /api/v1/admin/users
     * Daftar akun pengguna terdaftar pada platform AniCine (email IS NOT NULL).
     */
    public function users()
    {
        $db   = Database::connect('default');
        $rows = $db->query(<<<'SQL'
            SELECT
                user_id, username, email, role, gender, location, birth_date,
                avatar_url, bio, xp, level,
                anitrack.fn_hitung_umur(birth_date) AS age,
                join_date, last_online, is_active, created_at
            FROM anitrack.app_user
            WHERE email IS NOT NULL
            ORDER BY created_at DESC, user_id DESC
        SQL)->getResultArray();

        foreach ($rows as &$row) {
            $rankInfo          = UserRankService::resolve(
                (int) ($row['xp'] ?? 0),
                (string) ($row['role'] ?? 'user'),
                isset($row['level']) ? (int) $row['level'] : null,
                isset($row['email']) ? (string) $row['email'] : null
            );
            $row['user_id']    = (int) $row['user_id'];
            $row['age']        = $row['age'] !== null ? (int) $row['age'] : null;
            $row['is_active']  = ($row['is_active'] === true || $row['is_active'] === 't');
            $row['xp']         = $rankInfo['xp'];
            $row['level']      = $rankInfo['level'];
            $row['rank_key']   = $rankInfo['rank_key'];
            $row['rank_title'] = $rankInfo['rank_title'];
        }
        unset($row);

        return $this->respondSuccess($rows, 'Daftar akun pengguna terdaftar.', 200, [
            'total' => count($rows),
        ]);
    }

    /**
     * PATCH /api/v1/admin/users/{id}
     * Admin mengubah role (`user`/`admin`) atau status aktif akun pengguna lain.
     */
    public function updateUser($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Pengguna tidak ditemukan.', 404);
        }

        $targetUserId = (int) $id;
        $authUser     = $this->getAuthUser();
        $input        = $this->getJsonInput();

        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        if ($targetUserId === $authUser['user_id']) {
            return $this->respondError('Admin tidak dapat mengubah peran atau menonaktifkan akun sendiri.', 422);
        }

        $db       = Database::connect('default');
        $existing = $db->query(
            'SELECT user_id, role, is_active FROM anitrack.app_user WHERE user_id = ? AND email IS NOT NULL LIMIT 1',
            [$targetUserId]
        )->getRowArray();

        if ($existing === null) {
            return $this->respondError('Akun pengguna tidak ditemukan.', 404);
        }

        if ((string) ($existing['role'] ?? '') === 'admin_tester') {
            return $this->respondError('Akun Admin Tester (demo hanya baca) dilindungi dan tidak dapat diubah.', 422);
        }

        $role     = isset($input['role']) ? trim((string) $input['role']) : (string) $existing['role'];
        $isActive = array_key_exists('is_active', $input)
            ? (bool) $input['is_active']
            : ($existing['is_active'] === true || $existing['is_active'] === 't');

        if (! in_array($role, ['user', 'admin'], true)) {
            return $this->respondValidationError(['role' => 'Peran akun harus user atau admin.']);
        }

        $db->transBegin();
        RlsContextService::applyTransactionContext($db, $authUser);

        $updated = $db->query(
            <<<'SQL'
                UPDATE anitrack.app_user
                SET role = ?, is_active = ?, version = version + 1, updated_at = now()
                WHERE user_id = ?
                RETURNING user_id, username, email, role, is_active, xp, level, updated_at
            SQL,
            [$role, $isActive ? 'true' : 'false', $targetUserId]
        )->getRowArray();

        // Hitung ulang level agar Admin otomatis Lv. 6 Supreme Being dan mantan Admin kembali ke level XP aslinya
        $xpRow = $db->query(
            'SELECT r_xp, r_level FROM anitrack.fn_recalc_user_xp(?)',
            [$targetUserId]
        )->getRowArray();

        $db->transCommit();

        $rankInfo = UserRankService::resolve(
            (int) ($xpRow['r_xp'] ?? ($updated['xp'] ?? 0)),
            (string) $updated['role'],
            (int) ($xpRow['r_level'] ?? ($updated['level'] ?? 1)),
            isset($updated['email']) ? (string) $updated['email'] : null
        );

        $updated['user_id']    = (int) $updated['user_id'];
        $updated['is_active']  = ($updated['is_active'] === true || $updated['is_active'] === 't');
        $updated['xp']         = $rankInfo['xp'];
        $updated['level']      = $rankInfo['level'];
        $updated['rank_key']   = $rankInfo['rank_key'];
        $updated['rank_title'] = $rankInfo['rank_title'];

        return $this->respondSuccess($updated, 'Data akun pengguna berhasil diperbarui.');
    }

    /**
     * GET /api/v1/admin/reports
     * Pusat Laporan Moderasi Admin: menggabungkan laporan ulasan & laporan profil dengan filter status.
     */
    public function reports()
    {
        $type   = strtolower(trim((string) ($this->request->getGet('type') ?? 'all')));
        $status = strtoupper(trim((string) ($this->request->getGet('status') ?? 'OPEN')));

        if (! in_array($type, ['all', 'review', 'profile'], true)) {
            $type = 'all';
        }
        if (! in_array($status, ['OPEN', 'RESOLVED', 'DISMISSED', 'ALL'], true)) {
            $status = 'OPEN';
        }

        $db = Database::connect('default');
        $db->transBegin();
        RlsContextService::applyTransactionContext($db, $this->getAuthUser());

        $openReviewCnt  = (int) ($db->query("SELECT COUNT(*) AS cnt FROM anitrack.review_report WHERE status = 'OPEN'")->getRowArray()['cnt'] ?? 0);
        $openProfileCnt = (int) ($db->query("SELECT COUNT(*) AS cnt FROM anitrack.user_profile_report WHERE status = 'OPEN'")->getRowArray()['cnt'] ?? 0);

        $reviewReports  = [];
        $profileReports = [];

        if ($type === 'all' || $type === 'review') {
            $whereSql = $status !== 'ALL' ? 'WHERE rr.status = ?' : '';
            $params   = $status !== 'ALL' ? [$status] : [];

            $reviewReports = $db->query(
                <<<SQL
                    SELECT
                        rr.report_id,
                        rr.review_id,
                        rr.reason,
                        rr.detail,
                        rr.status,
                        rr.admin_note,
                        rr.resolved_at,
                        rr.created_at,
                        r.anime_id,
                        a.title AS anime_title,
                        r.rating AS review_rating,
                        r.title AS review_title,
                        r.body AS review_body,
                        r.is_hidden AS review_is_hidden,
                        author.user_id AS author_user_id,
                        author.username AS author_username,
                        reporter.user_id AS reporter_user_id,
                        reporter.username AS reporter_username,
                        resolver.username AS resolved_by_username
                    FROM anitrack.review_report rr
                    JOIN anitrack.anime_review r ON r.review_id = rr.review_id
                    JOIN anitrack.anime a ON a.anime_id = r.anime_id
                    JOIN anitrack.app_user author ON author.user_id = r.user_id
                    JOIN anitrack.app_user reporter ON reporter.user_id = rr.reporter_user_id
                    LEFT JOIN anitrack.app_user resolver ON resolver.user_id = rr.resolved_by
                    {$whereSql}
                    ORDER BY rr.created_at DESC, rr.report_id DESC
                    LIMIT 100
                SQL,
                $params
            )->getResultArray();

            foreach ($reviewReports as &$row) {
                $row['report_id']        = (int) $row['report_id'];
                $row['review_id']        = (int) $row['review_id'];
                $row['anime_id']         = (int) $row['anime_id'];
                $row['review_rating']    = (int) $row['review_rating'];
                $row['review_is_hidden'] = ($row['review_is_hidden'] === true || $row['review_is_hidden'] === 't');
                $row['author_user_id']   = (int) $row['author_user_id'];
                $row['reporter_user_id'] = (int) $row['reporter_user_id'];
            }
            unset($row);
        }

        if ($type === 'all' || $type === 'profile') {
            $whereSql = $status !== 'ALL' ? 'WHERE pr.status = ?' : '';
            $params   = $status !== 'ALL' ? [$status] : [];

            $profileReports = $db->query(
                <<<SQL
                    SELECT
                        pr.report_id,
                        pr.reported_user_id,
                        pr.reason,
                        pr.detail,
                        pr.status,
                        pr.admin_note,
                        pr.resolved_at,
                        pr.created_at,
                        target.username AS target_username,
                        target.role AS target_role,
                        target.avatar_url AS target_avatar_url,
                        target.bio AS target_bio,
                        target.is_active AS target_is_active,
                        reporter.user_id AS reporter_user_id,
                        reporter.username AS reporter_username,
                        resolver.username AS resolved_by_username
                    FROM anitrack.user_profile_report pr
                    JOIN anitrack.app_user target ON target.user_id = pr.reported_user_id
                    JOIN anitrack.app_user reporter ON reporter.user_id = pr.reporter_user_id
                    LEFT JOIN anitrack.app_user resolver ON resolver.user_id = pr.resolved_by
                    {$whereSql}
                    ORDER BY pr.created_at DESC, pr.report_id DESC
                    LIMIT 100
                SQL,
                $params
            )->getResultArray();

            foreach ($profileReports as &$row) {
                $row['report_id']        = (int) $row['report_id'];
                $row['reported_user_id'] = (int) $row['reported_user_id'];
                $row['reporter_user_id'] = (int) $row['reporter_user_id'];
                $row['target_is_active'] = ($row['target_is_active'] === true || $row['target_is_active'] === 't');
            }
            unset($row);
        }

        $db->transCommit();

        return $this->respondSuccess([
            'counts' => [
                'open_review_reports'  => $openReviewCnt,
                'open_profile_reports' => $openProfileCnt,
                'total_open_reports'   => $openReviewCnt + $openProfileCnt,
            ],
            'review_reports'  => $reviewReports,
            'profile_reports' => $profileReports,
        ], 'Daftar laporan moderasi pengguna.');
    }

    /**
     * PATCH /api/v1/admin/reports/review/{id}
     * Menindaklanjuti laporan ulasan: HIDE_REVIEW (sembunyikan + hitung ulang skor & XP) atau DISMISS.
     */
    public function resolveReviewReport($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Laporan tidak ditemukan.', 404);
        }

        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $action    = strtoupper(trim((string) ($input['action'] ?? '')));
        $adminNote = isset($input['admin_note']) ? trim((string) $input['admin_note']) : '';
        $adminNote = $adminNote !== '' ? $adminNote : null;

        if (! in_array($action, ['HIDE_REVIEW', 'DISMISS'], true)) {
            return $this->respondValidationError(['action' => 'Aksi harus berupa HIDE_REVIEW atau DISMISS.']);
        }
        if ($adminNote !== null && mb_strlen($adminNote) > 300) {
            return $this->respondValidationError(['admin_note' => 'Catatan admin maksimal 300 karakter.']);
        }

        $reportId = (int) $id;
        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $report = $db->query(
                'SELECT report_id, review_id, status FROM anitrack.review_report WHERE report_id = ? FOR UPDATE',
                [$reportId]
            )->getRowArray();

            if ($report === null) {
                $db->transRollback();

                return $this->respondError('Laporan ulasan tidak ditemukan.', 404);
            }

            $reviewId = (int) $report['review_id'];

            if ($action === 'HIDE_REVIEW') {
                $review = $db->query(
                    'SELECT review_id, anime_id, user_id FROM anitrack.anime_review WHERE review_id = ? FOR UPDATE',
                    [$reviewId]
                )->getRowArray();

                if ($review !== null) {
                    $animeId  = (int) $review['anime_id'];
                    $authorId = (int) $review['user_id'];

                    $db->query('SELECT anime_id FROM anitrack.anime WHERE anime_id = ? FOR UPDATE', [$animeId]);
                    $db->query(
                        'UPDATE anitrack.anime_review SET is_hidden = true, version = version + 1, updated_at = now() WHERE review_id = ?',
                        [$reviewId]
                    );
                    $db->query('SELECT * FROM anitrack.fn_recalc_anime_community_score(?)', [$animeId]);
                    $db->query('SELECT * FROM anitrack.fn_recalc_user_xp(?)', [$authorId]);
                }

                // Tandai seluruh laporan OPEN untuk ulasan yang sama sebagai RESOLVED
                $db->query(
                    <<<'SQL'
                        UPDATE anitrack.review_report
                        SET status = 'RESOLVED', admin_note = ?, resolved_by = ?, resolved_at = now()
                        WHERE review_id = ? AND (status = 'OPEN' OR report_id = ?)
                    SQL,
                    [$adminNote, $authUser['user_id'], $reviewId, $reportId]
                );
                $newStatus = 'RESOLVED';
                $msg       = 'Ulasan disembunyikan, skor & XP diperbarui, dan laporan ditandai selesai.';
            } else {
                $db->query(
                    <<<'SQL'
                        UPDATE anitrack.review_report
                        SET status = 'DISMISSED', admin_note = ?, resolved_by = ?, resolved_at = now()
                        WHERE report_id = ?
                    SQL,
                    [$adminNote, $authUser['user_id'], $reportId]
                );
                $newStatus = 'DISMISSED';
                $msg       = 'Laporan ulasan ditolak tanpa menyembunyikan ulasan.';
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Admin::resolveReviewReport] ' . $e->getMessage());

            return $this->respondError('Gagal memproses tindakan laporan ulasan.', 500);
        }

        return $this->respondSuccess([
            'report_id' => $reportId,
            'review_id' => $reviewId,
            'action'    => $action,
            'status'    => $newStatus,
        ], $msg);
    }

    /**
     * PATCH /api/v1/admin/reports/profile/{id}
     * Menindaklanjuti laporan profil: RESET_AVATAR, CLEAR_BIO, DEACTIVATE_USER, atau DISMISS.
     */
    public function resolveProfileReport($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Laporan profil tidak ditemukan.', 404);
        }

        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $action    = strtoupper(trim((string) ($input['action'] ?? '')));
        $adminNote = isset($input['admin_note']) ? trim((string) $input['admin_note']) : '';
        $adminNote = $adminNote !== '' ? $adminNote : null;

        if (! in_array($action, ['RESET_AVATAR', 'CLEAR_BIO', 'DEACTIVATE_USER', 'DISMISS'], true)) {
            return $this->respondValidationError([
                'action' => 'Aksi harus berupa RESET_AVATAR, CLEAR_BIO, DEACTIVATE_USER, atau DISMISS.',
            ]);
        }
        if ($adminNote !== null && mb_strlen($adminNote) > 300) {
            return $this->respondValidationError(['admin_note' => 'Catatan admin maksimal 300 karakter.']);
        }

        $reportId      = (int) $id;
        $authUser      = $this->getAuthUser();
        $db            = Database::connect('default');
        $avatarToUnlink = null;

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $report = $db->query(
                'SELECT report_id, reported_user_id, status FROM anitrack.user_profile_report WHERE report_id = ? FOR UPDATE',
                [$reportId]
            )->getRowArray();

            if ($report === null) {
                $db->transRollback();

                return $this->respondError('Laporan profil tidak ditemukan.', 404);
            }

            $targetUserId = (int) $report['reported_user_id'];
            $targetUser   = $db->query(
                'SELECT user_id, role, avatar_url FROM anitrack.app_user WHERE user_id = ? FOR UPDATE',
                [$targetUserId]
            )->getRowArray();

            if ($action === 'RESET_AVATAR') {
                if ($targetUser !== null) {
                    $avatarToUnlink = $targetUser['avatar_url'] ?? null;
                    $db->query(
                        'UPDATE anitrack.app_user SET avatar_url = NULL, version = version + 1, updated_at = now() WHERE user_id = ?',
                        [$targetUserId]
                    );
                }

                $db->query(
                    <<<'SQL'
                        UPDATE anitrack.user_profile_report
                        SET status = 'RESOLVED', admin_note = ?, resolved_by = ?, resolved_at = now()
                        WHERE reported_user_id = ? AND (report_id = ? OR (status = 'OPEN' AND reason = 'INAPPROPRIATE_AVATAR'))
                    SQL,
                    [$adminNote, $authUser['user_id'], $targetUserId, $reportId]
                );
                $newStatus = 'RESOLVED';
                $msg       = 'Foto profil pengguna dihapus dan laporan ditandai selesai.';
            } elseif ($action === 'CLEAR_BIO') {
                if ($targetUser !== null) {
                    $db->query(
                        'UPDATE anitrack.app_user SET bio = NULL, version = version + 1, updated_at = now() WHERE user_id = ?',
                        [$targetUserId]
                    );
                }

                $db->query(
                    <<<'SQL'
                        UPDATE anitrack.user_profile_report
                        SET status = 'RESOLVED', admin_note = ?, resolved_by = ?, resolved_at = now()
                        WHERE reported_user_id = ? AND (report_id = ? OR (status = 'OPEN' AND reason = 'TOXIC_BIO'))
                    SQL,
                    [$adminNote, $authUser['user_id'], $targetUserId, $reportId]
                );
                $newStatus = 'RESOLVED';
                $msg       = 'Bio pengguna telah dikosongkan dan laporan ditandai selesai.';
            } elseif ($action === 'DEACTIVATE_USER') {
                if ($targetUserId === $authUser['user_id'] || ($targetUser !== null && (string) ($targetUser['role'] ?? 'user') === 'admin')) {
                    $db->transRollback();

                    return $this->respondError('Tidak dapat menonaktifkan akun administrator melalui aksi laporan.', 422);
                }

                $db->query(
                    'UPDATE anitrack.app_user SET is_active = false, version = version + 1, updated_at = now() WHERE user_id = ?',
                    [$targetUserId]
                );
                $db->query(
                    <<<'SQL'
                        UPDATE anitrack.user_profile_report
                        SET status = 'RESOLVED', admin_note = ?, resolved_by = ?, resolved_at = now()
                        WHERE reported_user_id = ? AND (status = 'OPEN' OR report_id = ?)
                    SQL,
                    [$adminNote, $authUser['user_id'], $targetUserId, $reportId]
                );
                $newStatus = 'RESOLVED';
                $msg       = 'Akun pengguna dinonaktifkan dan seluruh laporan profil terkait diselesaikan.';
            } else {
                $db->query(
                    <<<'SQL'
                        UPDATE anitrack.user_profile_report
                        SET status = 'DISMISSED', admin_note = ?, resolved_by = ?, resolved_at = now()
                        WHERE report_id = ?
                    SQL,
                    [$adminNote, $authUser['user_id'], $reportId]
                );
                $newStatus = 'DISMISSED';
                $msg       = 'Laporan profil ditolak tanpa mengubah akun pengguna.';
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Admin::resolveProfileReport] ' . $e->getMessage());

            return $this->respondError('Gagal memproses tindakan laporan profil.', 500);
        }

        // Hapus file avatar lokal jika tadi di-reset
        if (is_string($avatarToUnlink) && str_starts_with($avatarToUnlink, '/uploads/avatars/')) {
            $baseName = basename($avatarToUnlink);
            if (preg_match('/^[a-zA-Z0-9_.-]+$/', $baseName)) {
                $fullPath = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars' . DIRECTORY_SEPARATOR . $baseName;
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }
        }

        return $this->respondSuccess([
            'report_id'        => $reportId,
            'reported_user_id' => $targetUserId,
            'action'           => $action,
            'status'           => $newStatus,
        ], $msg);
    }

    /**
     * GET /api/v1/admin/audit-logs
     * Audit Log Viewer dengan filter tabel, operasi (INSERT/UPDATE/DELETE), dan app_user.
     */
    public function auditLogs()
    {
        $tableName = trim((string) ($this->request->getGet('table_name') ?? ''));
        $operation = strtoupper(trim((string) ($this->request->getGet('operation') ?? '')));
        $appUser   = trim((string) ($this->request->getGet('app_user') ?? ''));
        $page      = $this->getPage();
        $perPage   = $this->getPerPage(25, 100);
        $offset    = ($page - 1) * $perPage;

        $where  = [];
        $params = [];

        if ($tableName !== '') {
            $where[]  = 'l.table_name = ?';
            $params[] = $tableName;
        }
        if (in_array($operation, ['INSERT', 'UPDATE', 'DELETE'], true)) {
            $where[]  = 'l.operation = ?';
            $params[] = $operation;
        }
        if ($appUser !== '') {
            $where[]  = '(l.app_user ILIKE ? OR u.username ILIKE ?)';
            $params[] = '%' . $appUser . '%';
            $params[] = '%' . $appUser . '%';
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $db       = Database::connect('default');

        $totalData = (int) ($db->query(
            <<<SQL
                SELECT COUNT(*) AS cnt
                FROM anitrack.audit_log l
                LEFT JOIN anitrack.app_user u
                    ON u.user_id = CASE WHEN l.app_user ~ '^[0-9]+$' THEN l.app_user::integer ELSE NULL END
                {$whereSql}
            SQL,
            $params
        )->getRowArray()['cnt'] ?? 0);

        $rows = $db->query(
            <<<SQL
                SELECT
                    l.id, l.table_name, l.operation, l.row_pk,
                    l.old_data, l.new_data, l.changed_by, l.app_user,
                    u.username AS actor_username,
                    l.client_ip, l.changed_at
                FROM anitrack.audit_log l
                LEFT JOIN anitrack.app_user u
                    ON u.user_id = CASE WHEN l.app_user ~ '^[0-9]+$' THEN l.app_user::integer ELSE NULL END
                {$whereSql}
                ORDER BY l.id DESC
                LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        foreach ($rows as &$row) {
            $row['id']       = (int) $row['id'];
            $row['old_data'] = is_string($row['old_data']) ? json_decode($row['old_data'], true) : $row['old_data'];
            $row['new_data'] = is_string($row['new_data']) ? json_decode($row['new_data'], true) : $row['new_data'];
        }
        unset($row);

        return $this->respondSuccess($rows, 'Riwayat audit perubahan data.', 200, [
            'pager' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => max(1, (int) ceil($totalData / $perPage)),
            ],
        ]);
    }
}
