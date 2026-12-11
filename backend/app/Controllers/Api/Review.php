<?php

namespace App\Controllers\Api;

use App\Services\JwtService;
use App\Services\RlsContextService;
use App\Services\UserRankService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use Throwable;

/**
 * Controller API Ulasan & Rating Komunitas (`/api/v1/anime/{id}/reviews`, `/api/v1/reviews/*`)
 *
 * Menjaga integritas data dan konkurensi sesuai standar PLMKB502:
 * - Transaksi ACID + Pessimistic Row Locking (`SELECT ... FOR UPDATE`) pada `anitrack.anime`
 *   melalui PL/pgSQL function `anitrack.fn_recalc_anime_community_score(anime_id)`.
 * - Constraint `UNIQUE (user_id, anime_id)` (1 ulasan per pengguna per anime -> 409 Conflict).
 * - Optimistic Locking (`version`) saat memperbarui ulasan -> 409 Conflict bila versi usang.
 * - Row Level Security (RLS) pada `anitrack.anime_review` (publik boleh baca yang tampil,
 *   hanya pemilik atau admin yang boleh mengubah/menghapus).
 * - Sinkronisasi otomatis `user_anime_list.score` bila anime tersebut ada di watchlist pengguna.
 */
class Review extends BaseApiController
{
    /**
     * GET /api/v1/anime/{anime_id}/reviews
     * Daftar ulasan komunitas untuk satu anime (terbuka publik) beserta ringkasan rating & `my_review` bila login.
     */
    public function byAnime($animeIdParam = null)
    {
        if (! ctype_digit((string) $animeIdParam)) {
            return $this->respondError('Anime tidak ditemukan.', 404);
        }

        $animeId = (int) $animeIdParam;
        $page    = $this->getPage();
        $perPage = $this->getPerPage(10, 50);
        $offset  = ($page - 1) * $perPage;
        $sort    = (string) ($this->request->getGet('sort') ?? 'newest');

        $orderBySql = match ($sort) {
            'helpful' => 'helpful_count DESC, r.created_at DESC',
            'highest' => 'r.rating DESC, r.created_at DESC',
            'lowest'  => 'r.rating ASC, r.created_at DESC',
            default   => 'r.created_at DESC, r.review_id DESC',
        };

        $optionalUser = $this->resolveOptionalAuthUser();
        $viewerUserId = $optionalUser !== null ? (int) $optionalUser['user_id'] : 0;
        $db           = Database::connect('default');

        $anime = $db->query(
            'SELECT anime_id, title, score, community_score, community_review_count FROM anitrack.anime WHERE anime_id = ? LIMIT 1',
            [$animeId]
        )->getRowArray();

        if ($anime === null) {
            return $this->respondError("Anime dengan ID {$animeId} tidak ditemukan.", 404);
        }

        $db->transBegin();
        if ($optionalUser !== null) {
            RlsContextService::applyTransactionContext($db, $optionalUser);
        }

        $totalData = (int) ($db->query(
            'SELECT COUNT(*) AS cnt FROM anitrack.anime_review WHERE anime_id = ? AND is_hidden = false',
            [$animeId]
        )->getRowArray()['cnt'] ?? 0);

        $rows = $db->query(
            <<<SQL
                SELECT
                    r.review_id,
                    r.user_id,
                    u.username,
                    u.role AS author_role,
                    u.avatar_url AS author_avatar_url,
                    u.xp AS author_xp,
                    u.level AS author_level,
                    r.anime_id,
                    r.rating,
                    r.title,
                    r.body,
                    r.is_spoiler,
                    r.is_hidden,
                    r.version,
                    r.created_at,
                    r.updated_at,
                    (
                        SELECT COUNT(*)
                        FROM anitrack.review_reaction rr
                        WHERE rr.review_id = r.review_id
                    ) AS helpful_count,
                    EXISTS (
                        SELECT 1
                        FROM anitrack.review_reaction rr
                        WHERE rr.review_id = r.review_id AND rr.user_id = ?
                    ) AS is_helpful_by_me
                FROM anitrack.anime_review r
                JOIN anitrack.app_user u ON u.user_id = r.user_id
                WHERE r.anime_id = ?
                  AND r.is_hidden = false
                ORDER BY {$orderBySql}
                LIMIT ? OFFSET ?
            SQL,
            [$viewerUserId, $animeId, $perPage, $offset]
        )->getResultArray();

        // Distribusi skor 1..10 untuk visualisasi bar ringkasan
        $distRows = $db->query(
            <<<'SQL'
                SELECT rating, COUNT(*) AS cnt
                FROM anitrack.anime_review
                WHERE anime_id = ? AND is_hidden = false
                GROUP BY rating
                ORDER BY rating DESC
            SQL,
            [$animeId]
        )->getResultArray();

        $myReview = null;
        if ($optionalUser !== null) {
            $myRow = $db->query(
                <<<'SQL'
                    SELECT
                        r.review_id,
                        r.user_id,
                        u.username,
                        u.role AS author_role,
                        u.avatar_url AS author_avatar_url,
                        u.xp AS author_xp,
                        u.level AS author_level,
                        r.anime_id,
                        r.rating,
                        r.title,
                        r.body,
                        r.is_spoiler,
                        r.is_hidden,
                        r.version,
                        r.created_at,
                        r.updated_at,
                        (
                            SELECT COUNT(*)
                            FROM anitrack.review_reaction rr
                            WHERE rr.review_id = r.review_id
                        ) AS helpful_count,
                        false AS is_helpful_by_me
                    FROM anitrack.anime_review r
                    JOIN anitrack.app_user u ON u.user_id = r.user_id
                    WHERE r.anime_id = ? AND r.user_id = ?
                    LIMIT 1
                SQL,
                [$animeId, $optionalUser['user_id']]
            )->getRowArray();

            if ($myRow !== null) {
                $myReview = $this->formatReviewRow($myRow);
            }
        }

        // Ambil seluruh balasan yang tampil secara batch untuk daftar ulasan halaman ini
        $reviewIds = array_map(static fn ($r) => (int) $r['review_id'], $rows);
        if ($myReview !== null && ! in_array($myReview['review_id'], $reviewIds, true)) {
            $reviewIds[] = $myReview['review_id'];
        }

        $repliesMap = [];
        if ($reviewIds !== []) {
            $placeholders = implode(', ', array_fill(0, count($reviewIds), '?'));
            $replyRows    = $db->query(
                <<<SQL
                    SELECT
                        rp.reply_id,
                        rp.review_id,
                        rp.user_id,
                        u.username,
                        u.role AS author_role,
                        u.avatar_url AS author_avatar_url,
                        u.xp AS author_xp,
                        u.level AS author_level,
                        rp.body,
                        rp.created_at
                    FROM anitrack.review_reply rp
                    JOIN anitrack.app_user u ON u.user_id = rp.user_id
                    WHERE rp.review_id IN ({$placeholders})
                      AND rp.is_hidden = false
                    ORDER BY rp.created_at ASC, rp.reply_id ASC
                SQL,
                $reviewIds
            )->getResultArray();

            foreach ($replyRows as $rep) {
                $repRank = UserRankService::resolve(
                    (int) ($rep['author_xp'] ?? 0),
                    (string) ($rep['author_role'] ?? 'user'),
                    isset($rep['author_level']) ? (int) $rep['author_level'] : null
                );

                $rid                = (int) $rep['review_id'];
                $repliesMap[$rid][] = [
                    'reply_id'   => (int) $rep['reply_id'],
                    'review_id'  => $rid,
                    'user_id'    => (int) $rep['user_id'],
                    'username'   => (string) $rep['username'],
                    'avatar_url' => $rep['author_avatar_url'] ?? null,
                    'level'      => $repRank['level'],
                    'rank_key'   => $repRank['rank_key'],
                    'rank_title' => $repRank['rank_title'],
                    'is_admin'   => ((string) ($rep['author_role'] ?? 'user') === 'admin'),
                    'body'       => (string) $rep['body'],
                    'created_at' => $rep['created_at'],
                ];
            }
        }

        $db->transCommit();

        $distribution = [];
        for ($score = 10; $score >= 1; $score--) {
            $distribution[(string) $score] = 0;
        }
        foreach ($distRows as $dr) {
            $distribution[(string) (int) $dr['rating']] = (int) $dr['cnt'];
        }

        foreach ($rows as &$row) {
            $row            = $this->formatReviewRow($row);
            $row['replies'] = $repliesMap[$row['review_id']] ?? [];
        }
        unset($row);

        if ($myReview !== null) {
            $myReview['replies'] = $repliesMap[$myReview['review_id']] ?? [];
        }

        return $this->respondSuccess([
            'summary' => [
                'anime_id'               => (int) $anime['anime_id'],
                'catalog_score'          => $anime['score'] !== null ? (float) $anime['score'] : null,
                'community_score'        => $anime['community_score'] !== null ? (float) $anime['community_score'] : null,
                'community_review_count' => (int) ($anime['community_review_count'] ?? 0),
                'distribution'           => $distribution,
            ],
            'my_review' => $myReview,
            'reviews'   => $rows,
        ], 'Daftar ulasan komunitas anime.', 200, [
            'pager' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => max(1, (int) ceil($totalData / $perPage)),
            ],
        ]);
    }

    /**
     * GET /api/v1/reviews/me
     * Daftar seluruh ulasan milik pengguna aktif (JWT user/admin).
     */
    public function myReviews()
    {
        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        $db->transBegin();
        RlsContextService::applyTransactionContext($db, $authUser);

        $rows = $db->query(
            <<<'SQL'
                SELECT
                    r.review_id,
                    r.user_id,
                    u.username,
                    u.role AS author_role,
                    u.avatar_url AS author_avatar_url,
                    u.xp AS author_xp,
                    u.level AS author_level,
                    r.anime_id,
                    a.title AS anime_title,
                    a.image_url AS anime_image_url,
                    r.rating,
                    r.title,
                    r.body,
                    r.is_spoiler,
                    r.is_hidden,
                    r.version,
                    r.created_at,
                    r.updated_at,
                    (
                        SELECT COUNT(*)
                        FROM anitrack.review_reaction rr
                        WHERE rr.review_id = r.review_id
                    ) AS helpful_count
                FROM anitrack.anime_review r
                JOIN anitrack.app_user u ON u.user_id = r.user_id
                JOIN anitrack.anime a ON a.anime_id = r.anime_id
                WHERE r.user_id = ?
                ORDER BY r.updated_at DESC
            SQL,
            [$authUser['user_id']]
        )->getResultArray();

        $db->transCommit();

        foreach ($rows as &$row) {
            $row = $this->formatReviewRow($row);
        }
        unset($row);

        return $this->respondSuccess($rows, 'Daftar ulasan anime milik Anda.', 200, [
            'total' => count($rows),
        ]);
    }

    /**
     * POST /api/v1/anime/{anime_id}/reviews
     * Membuat rating & ulasan baru dalam transaksi ACID + FOR UPDATE + sinkronisasi skor watchlist.
     */
    public function create($animeIdParam = null)
    {
        if (! ctype_digit((string) $animeIdParam)) {
            return $this->respondError('Anime tidak ditemukan.', 404);
        }

        $animeId = (int) $animeIdParam;
        $input   = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        [$validated, $errors] = $this->validateReviewPayload($input);
        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            // Kunci baris anime terkait untuk menyerialisasi rekalkulasi skor komunitas
            $anime = $db->query(
                'SELECT anime_id, title FROM anitrack.anime WHERE anime_id = ? FOR UPDATE',
                [$animeId]
            )->getRowArray();

            if ($anime === null) {
                $db->transRollback();

                return $this->respondError("Anime dengan ID {$animeId} tidak ditemukan.", 404);
            }

            $insertResult = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.anime_review (
                        user_id, anime_id, rating, title, body, is_spoiler
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                    RETURNING review_id, user_id, anime_id, rating, title, body, is_spoiler, is_hidden, version, created_at, updated_at
                SQL,
                [
                    $authUser['user_id'],
                    $animeId,
                    $validated['rating'],
                    $validated['title'],
                    $validated['body'],
                    $validated['is_spoiler'] ? 'true' : 'false',
                ]
            );

            if ($insertResult === false) {
                $dbError = (string) ($db->error()['message'] ?? '');
                $db->transRollback();

                if (str_contains($dbError, 'uq_anime_review_user_anime') || str_contains($dbError, '23505')) {
                    return $this->respondError('Anda sudah menulis ulasan untuk anime ini. Silakan perbarui ulasan Anda yang sudah ada.', 409);
                }

                return $this->respondError('Gagal menyimpan ulasan anime.', 500);
            }

            $inserted = $insertResult->getRowArray();

            // Sinkronkan skor ke watchlist pribadi jika anime tersebut sudah ada di daftar tontonan user
            $db->query(
                'UPDATE anitrack.user_anime_list SET score = ?, last_updated = now() WHERE user_id = ? AND anime_id = ?',
                [$validated['rating'], $authUser['user_id'], $animeId]
            );

            // Hitung ulang skor komunitas secara atomik via PL/pgSQL function
            $summaryRow = $db->query(
                'SELECT r_community_score, r_review_count FROM anitrack.fn_recalc_anime_community_score(?)',
                [$animeId]
            )->getRowArray();

            // Hitung ulang XP & level penulis ulasan secara atomik (+20 XP bila ulasan >= 30 karakter)
            $xpRow = $db->query(
                'SELECT r_xp, r_level FROM anitrack.fn_recalc_user_xp(?)',
                [$authUser['user_id']]
            )->getRowArray();

            $author = $db->query(
                'SELECT username, role, avatar_url, xp, level FROM anitrack.app_user WHERE user_id = ? LIMIT 1',
                [$authUser['user_id']]
            )->getRowArray();

            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            if (str_contains($e->getMessage(), 'uq_anime_review_user_anime') || str_contains($e->getMessage(), '23505')) {
                return $this->respondError('Anda sudah menulis ulasan untuk anime ini. Silakan perbarui ulasan Anda yang sudah ada.', 409);
            }

            log_message('error', '[Review::create] DatabaseException: ' . $e->getMessage());

            return $this->respondError('Gagal menyimpan ulasan anime.', 500);
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Review::create] ' . $e->getMessage());

            return $this->respondError('Terjadi kesalahan saat menyimpan ulasan.', 500);
        }

        $inserted['username']          = (string) ($author['username'] ?? $authUser['username']);
        $inserted['author_role']       = (string) ($author['role'] ?? $authUser['role']);
        $inserted['author_avatar_url'] = $author['avatar_url'] ?? null;
        $inserted['author_xp']         = (int) ($xpRow['r_xp'] ?? ($author['xp'] ?? 0));
        $inserted['author_level']      = (int) ($xpRow['r_level'] ?? ($author['level'] ?? 1));
        $inserted['helpful_count']     = 0;
        $inserted['is_helpful_by_me']  = false;
        $inserted['replies']           = [];

        return $this->respondSuccess([
            'review'                 => $this->formatReviewRow($inserted),
            'community_score'        => $summaryRow['r_community_score'] !== null ? (float) $summaryRow['r_community_score'] : null,
            'community_review_count' => (int) ($summaryRow['r_review_count'] ?? 0),
            'user_xp'                => (int) ($xpRow['r_xp'] ?? 0),
            'user_level'             => (int) ($xpRow['r_level'] ?? 1),
        ], 'Ulasan dan rating Anda berhasil dipublikasikan.', 201);
    }

    /**
     * PUT /api/v1/reviews/{review_id}
     * Memperbarui ulasan sendiri (atau oleh admin) dengan Optimistic Locking (`version`) + ACID.
     */
    public function update($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Ulasan tidak ditemukan.', 404);
        }

        $reviewId = (int) $id;
        $input    = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        [$validated, $errors] = $this->validateReviewPayload($input);
        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            // Kunci baris ulasan (terfilter RLS untuk akses tulis)
            $existing = $db->query(
                'SELECT * FROM anitrack.anime_review WHERE review_id = ? FOR UPDATE',
                [$reviewId]
            )->getRowArray();

            if ($existing === null) {
                $db->transRollback();

                return $this->respondError('Ulasan tidak ditemukan atau Anda tidak memiliki akses untuk mengubahnya.', 404);
            }

            // Pemeriksaan otorisasi eksplisit lapis aplikasi (selain RLS database)
            if ((int) $existing['user_id'] !== $authUser['user_id'] && $authUser['role'] !== 'admin') {
                $db->transRollback();

                return $this->respondError('Anda tidak berhak mengubah ulasan milik pengguna lain.', 403);
            }

            // Pemeriksaan Optimistic Locking jika client mengirimkan `version`
            $currentVersion = (int) ($existing['version'] ?? 1);
            if (isset($input['version']) && (int) $input['version'] !== $currentVersion) {
                $db->transRollback();

                return $this->respondError(
                    'Konflik pembaruan: ulasan ini telah diperbarui dari sesi lain. Muat ulang halaman sebelum menyimpan.',
                    409
                );
            }

            $animeId = (int) $existing['anime_id'];
            $db->query('SELECT anime_id FROM anitrack.anime WHERE anime_id = ? FOR UPDATE', [$animeId]);

            $updated = $db->query(
                <<<'SQL'
                    UPDATE anitrack.anime_review
                    SET rating     = ?,
                        title      = ?,
                        body       = ?,
                        is_spoiler = ?,
                        version    = version + 1,
                        updated_at = now()
                    WHERE review_id = ?
                    RETURNING review_id, user_id, anime_id, rating, title, body, is_spoiler, is_hidden, version, created_at, updated_at
                SQL,
                [
                    $validated['rating'],
                    $validated['title'],
                    $validated['body'],
                    $validated['is_spoiler'] ? 'true' : 'false',
                    $reviewId,
                ]
            )->getRowArray();

            // Sinkronkan skor ke watchlist milik penulis ulasan bila tersedia
            $db->query(
                'UPDATE anitrack.user_anime_list SET score = ?, last_updated = now() WHERE user_id = ? AND anime_id = ?',
                [$validated['rating'], (int) $existing['user_id'], $animeId]
            );

            $summaryRow = $db->query(
                'SELECT r_community_score, r_review_count FROM anitrack.fn_recalc_anime_community_score(?)',
                [$animeId]
            )->getRowArray();

            // Hitung ulang XP penulis (misalnya jika panjang teks baru memenuhi/tidak memenuhi >= 30 karakter)
            $xpRow = $db->query(
                'SELECT r_xp, r_level FROM anitrack.fn_recalc_user_xp(?)',
                [(int) $existing['user_id']]
            )->getRowArray();

            $author = $db->query(
                'SELECT username, role, avatar_url, xp, level FROM anitrack.app_user WHERE user_id = ? LIMIT 1',
                [(int) $existing['user_id']]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Review::update] ' . $e->getMessage());

            return $this->respondError('Gagal memperbarui ulasan anime.', 500);
        }

        $updated['username']          = (string) ($author['username'] ?? $authUser['username']);
        $updated['author_role']       = (string) ($author['role'] ?? 'user');
        $updated['author_avatar_url'] = $author['avatar_url'] ?? null;
        $updated['author_xp']         = (int) ($xpRow['r_xp'] ?? ($author['xp'] ?? 0));
        $updated['author_level']      = (int) ($xpRow['r_level'] ?? ($author['level'] ?? 1));

        return $this->respondSuccess([
            'review'                 => $this->formatReviewRow($updated),
            'community_score'        => $summaryRow['r_community_score'] !== null ? (float) $summaryRow['r_community_score'] : null,
            'community_review_count' => (int) ($summaryRow['r_review_count'] ?? 0),
            'user_xp'                => (int) ($xpRow['r_xp'] ?? 0),
            'user_level'             => (int) ($xpRow['r_level'] ?? 1),
        ], 'Ulasan Anda berhasil diperbarui.');
    }

    /**
     * DELETE /api/v1/reviews/{review_id}
     * Menghapus ulasan milik sendiri (atau oleh admin) lalu menghitung ulang skor komunitas secara atomik.
     */
    public function delete($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Ulasan tidak ditemukan.', 404);
        }

        $reviewId = (int) $id;
        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $existing = $db->query(
                'SELECT review_id, user_id, anime_id FROM anitrack.anime_review WHERE review_id = ? FOR UPDATE',
                [$reviewId]
            )->getRowArray();

            if ($existing === null) {
                $db->transRollback();

                return $this->respondError('Ulasan tidak ditemukan atau Anda tidak memiliki akses untuk menghapusnya.', 404);
            }

            if ((int) $existing['user_id'] !== $authUser['user_id'] && $authUser['role'] !== 'admin') {
                $db->transRollback();

                return $this->respondError('Anda tidak berhak menghapus ulasan milik pengguna lain.', 403);
            }

            $animeId = (int) $existing['anime_id'];
            $db->query('SELECT anime_id FROM anitrack.anime WHERE anime_id = ? FOR UPDATE', [$animeId]);
            $db->query('DELETE FROM anitrack.anime_review WHERE review_id = ?', [$reviewId]);

            $summaryRow = $db->query(
                'SELECT r_community_score, r_review_count FROM anitrack.fn_recalc_anime_community_score(?)',
                [$animeId]
            )->getRowArray();

            // Kurangi/rekalkulasi XP penulis ulasan secara atomik
            $xpRow = $db->query(
                'SELECT r_xp, r_level FROM anitrack.fn_recalc_user_xp(?)',
                [(int) $existing['user_id']]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Review::delete] ' . $e->getMessage());

            return $this->respondError('Gagal menghapus ulasan anime.', 500);
        }

        return $this->respondSuccess([
            'review_id'              => $reviewId,
            'anime_id'               => $animeId,
            'community_score'        => $summaryRow['r_community_score'] !== null ? (float) $summaryRow['r_community_score'] : null,
            'community_review_count' => (int) ($summaryRow['r_review_count'] ?? 0),
            'user_xp'                => (int) ($xpRow['r_xp'] ?? 0),
            'user_level'             => (int) ($xpRow['r_level'] ?? 1),
        ], 'Ulasan berhasil dihapus.');
    }

    /**
     * Memvalidasi payload ulasan (`rating`, `title`, `body`, `is_spoiler`).
     *
     * @param array<string, mixed> $input
     * @return array{0: array{rating: int, title: string, body: string, is_spoiler: bool}, 1: array<string, string>}
     */
    private function validateReviewPayload(array $input): array
    {
        $ratingRaw = $input['rating'] ?? null;
        $rating    = is_numeric($ratingRaw) && (string) (int) $ratingRaw === trim((string) $ratingRaw)
            ? (int) $ratingRaw
            : 0;
        $title     = trim((string) ($input['title'] ?? ''));
        $body      = trim((string) ($input['body'] ?? ''));
        $isSpoiler = ! empty($input['is_spoiler']);

        $errors = [];
        if ($rating < 1 || $rating > 10) {
            $errors['rating'] = 'Rating wajib berupa bilangan bulat antara 1 sampai 10.';
        }
        if (mb_strlen($title) < 3 || mb_strlen($title) > 120) {
            $errors['title'] = 'Judul ulasan wajib diisi antara 3 hingga 120 karakter.';
        }
        if (mb_strlen($body) < 10 || mb_strlen($body) > 2000) {
            $errors['body'] = 'Isi ulasan wajib diisi antara 10 hingga 2000 karakter.';
        }

        return [[
            'rating'     => $rating,
            'title'      => $title,
            'body'       => $body,
            'is_spoiler' => $isSpoiler,
        ], $errors];
    }

    /**
     * Mencoba membaca Bearer JWT opsional pada endpoint publik agar `my_review` dapat ditampilkan.
     *
     * @return array{user_id: int, username: string, email: string, role: string}|null
     */
    private function resolveOptionalAuthUser(): ?array
    {
        $header = (string) $this->request->getHeaderLine('Authorization');
        if (! preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            return null;
        }

        try {
            return (new JwtService())->verifyToken($matches[1]);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Menormalisasi tipe data baris ulasan dari driver PostgreSQL CI4.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatReviewRow(array $row): array
    {
        $authorRole = (string) ($row['author_role'] ?? 'user');
        $rankInfo   = UserRankService::resolve(
            (int) ($row['author_xp'] ?? 0),
            $authorRole,
            isset($row['author_level']) ? (int) $row['author_level'] : null
        );

        $row['review_id']         = (int) $row['review_id'];
        $row['user_id']           = (int) $row['user_id'];
        $row['anime_id']          = (int) $row['anime_id'];
        $row['rating']            = (int) $row['rating'];
        $row['is_spoiler']        = ($row['is_spoiler'] === true || $row['is_spoiler'] === 't');
        $row['is_hidden']         = ($row['is_hidden'] === true || $row['is_hidden'] === 't');
        $row['version']           = (int) ($row['version'] ?? 1);
        $row['helpful_count']     = (int) ($row['helpful_count'] ?? 0);
        $row['is_helpful_by_me']  = isset($row['is_helpful_by_me']) && ($row['is_helpful_by_me'] === true || $row['is_helpful_by_me'] === 't');
        $row['author_avatar_url'] = $row['author_avatar_url'] ?? null;
        $row['author_level']      = $rankInfo['level'];
        $row['author_rank_key']   = $rankInfo['rank_key'];
        $row['author_rank_title'] = $rankInfo['rank_title'];
        $row['author_is_admin']   = ($authorRole === 'admin');

        unset($row['author_role'], $row['author_xp']);

        return $row;
    }
}
