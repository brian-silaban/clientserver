<?php

namespace App\Controllers\Api;

use App\Services\RlsContextService;
use App\Services\UserRankService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use Throwable;

/**
 * Controller API Profil Publik & Laporan Profil (`/api/v1/users/{username}*`)
 *
 * - `show()` terbuka publik dan HANYA mengekspos data publik (tanpa email, birth_date, password_hash).
 * - `report()` memerlukan JWT (`user,admin`) untuk melaporkan profil pengguna lain ke Panel Admin.
 */
class Profile extends BaseApiController
{
    private const ALLOWED_REASONS = [
        'INAPPROPRIATE_AVATAR',
        'TOXIC_BIO',
        'INAPPROPRIATE_USERNAME',
        'SPAM',
    ];

    /**
     * GET /api/v1/users/{username}
     * Menampilkan profil publik pengguna: avatar, bio, level & gelar, progres XP, statistik, & ulasannya.
     */
    public function show($usernameParam = null)
    {
        $username = trim(urldecode((string) $usernameParam));
        if ($username === '') {
            return $this->respondError('Pengguna tidak ditemukan.', 404);
        }

        $db   = Database::connect('default');
        $user = $db->query(
            <<<'SQL'
                SELECT user_id, username, role, avatar_url, bio, location,
                       join_date, is_active, xp, level
                FROM anitrack.app_user
                WHERE lower(username) = lower(?)
                  AND email IS NOT NULL
                LIMIT 1
            SQL,
            [$username]
        )->getRowArray();

        if ($user === null) {
            return $this->respondError('Profil pengguna tidak ditemukan.', 404);
        }

        $isActive = ($user['is_active'] === true || $user['is_active'] === 't');
        if (! $isActive) {
            return $this->respondError('Akun pengguna ini sedang dinonaktifkan.', 404);
        }

        $userId = (int) $user['user_id'];

        $statsRow = $db->query(
            <<<'SQL'
                SELECT
                    COUNT(r.review_id) AS total_reviews,
                    ROUND(AVG(r.rating)::numeric, 2) AS avg_rating_given,
                    (
                        SELECT COUNT(*)
                        FROM anitrack.review_reaction rr
                        JOIN anitrack.anime_review r2 ON r2.review_id = rr.review_id
                        WHERE r2.user_id = ? AND r2.is_hidden = false
                    ) AS helpful_received
                FROM anitrack.anime_review r
                WHERE r.user_id = ? AND r.is_hidden = false
            SQL,
            [$userId, $userId]
        )->getRowArray();

        $reviews = $db->query(
            <<<'SQL'
                SELECT
                    r.review_id,
                    r.anime_id,
                    a.title AS anime_title,
                    a.image_url AS anime_image_url,
                    r.rating,
                    r.title,
                    r.body,
                    r.is_spoiler,
                    r.created_at,
                    r.updated_at,
                    (
                        SELECT COUNT(*)
                        FROM anitrack.review_reaction rr
                        WHERE rr.review_id = r.review_id
                    ) AS helpful_count
                FROM anitrack.anime_review r
                JOIN anitrack.anime a ON a.anime_id = r.anime_id
                WHERE r.user_id = ?
                  AND r.is_hidden = false
                ORDER BY r.updated_at DESC
                LIMIT 20
            SQL,
            [$userId]
        )->getResultArray();

        foreach ($reviews as &$rev) {
            $rev['review_id']     = (int) $rev['review_id'];
            $rev['anime_id']      = (int) $rev['anime_id'];
            $rev['rating']        = (int) $rev['rating'];
            $rev['is_spoiler']    = ($rev['is_spoiler'] === true || $rev['is_spoiler'] === 't');
            $rev['helpful_count'] = (int) ($rev['helpful_count'] ?? 0);
        }
        unset($rev);

        $rankInfo = UserRankService::resolve(
            (int) ($user['xp'] ?? 0),
            (string) ($user['role'] ?? 'user'),
            isset($user['level']) ? (int) $user['level'] : null
        );

        return $this->respondSuccess([
            'profile' => [
                'user_id'    => $userId,
                'username'   => (string) $user['username'],
                'is_admin'   => ((string) ($user['role'] ?? 'user') === 'admin'),
                'avatar_url' => $user['avatar_url'] ?? null,
                'bio'        => $user['bio'] ?? null,
                'location'   => $user['location'] ?? null,
                'join_date'  => $user['join_date'] ?? null,
                'xp'         => $rankInfo['xp'],
                'level'      => $rankInfo['level'],
                'rank_key'   => $rankInfo['rank_key'],
                'rank_title' => $rankInfo['rank_title'],
                'rank_info'  => $rankInfo,
            ],
            'stats' => [
                'total_reviews'    => (int) ($statsRow['total_reviews'] ?? 0),
                'avg_rating_given' => isset($statsRow['avg_rating_given']) && $statsRow['avg_rating_given'] !== null
                    ? (float) $statsRow['avg_rating_given']
                    : null,
                'helpful_received' => (int) ($statsRow['helpful_received'] ?? 0),
            ],
            'reviews' => $reviews,
        ], 'Profil publik pengguna.');
    }

    /**
     * POST /api/v1/users/{username}/report (JWT user/admin)
     * Melaporkan foto profil, bio, atau username pengguna lain ke Panel Admin.
     */
    public function report($usernameParam = null)
    {
        $username = trim(urldecode((string) $usernameParam));
        if ($username === '') {
            return $this->respondError('Pengguna tidak ditemukan.', 404);
        }

        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $reason = strtoupper(trim((string) ($input['reason'] ?? '')));
        $detail = isset($input['detail']) ? trim((string) $input['detail']) : '';
        $detail = $detail !== '' ? $detail : null;

        $errors = [];
        if (! in_array($reason, self::ALLOWED_REASONS, true)) {
            $errors['reason'] = 'Alasan laporan harus salah satu dari: Foto Tidak Pantas, Bio Melanggar, Username Tidak Pantas, atau Spam.';
        }
        if ($detail !== null && mb_strlen($detail) > 300) {
            $errors['detail'] = 'Detail laporan maksimal 300 karakter.';
        }

        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        $target = $db->query(
            'SELECT user_id, username FROM anitrack.app_user WHERE lower(username) = lower(?) AND email IS NOT NULL LIMIT 1',
            [$username]
        )->getRowArray();

        if ($target === null) {
            return $this->respondError('Pengguna yang dilaporkan tidak ditemukan.', 404);
        }

        $reportedUserId = (int) $target['user_id'];
        if ($reportedUserId === $authUser['user_id']) {
            return $this->respondError('Anda tidak dapat melaporkan profil sendiri.', 422);
        }

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $insertRes = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.user_profile_report (
                        reported_user_id, reporter_user_id, reason, detail
                    )
                    VALUES (?, ?, ?, ?)
                    RETURNING report_id, reported_user_id, reason, status, created_at
                SQL,
                [$reportedUserId, $authUser['user_id'], $reason, $detail]
            );

            if ($insertRes === false) {
                $dbError = (string) ($db->error()['message'] ?? '');
                $db->transRollback();

                if (str_contains($dbError, 'uq_upr_open_pair') || str_contains($dbError, '23505')) {
                    return $this->respondError('Anda sudah melaporkan profil ini dan laporan sedang ditinjau oleh admin.', 409);
                }

                return $this->respondError('Gagal mengirim laporan profil.', 500);
            }

            $inserted = $insertRes->getRowArray();
            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            if (str_contains($e->getMessage(), 'uq_upr_open_pair') || str_contains($e->getMessage(), '23505')) {
                return $this->respondError('Anda sudah melaporkan profil ini dan laporan sedang ditinjau oleh admin.', 409);
            }

            return $this->respondError('Gagal mengirim laporan profil.', 500);
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Profile::report] ' . $e->getMessage());

            return $this->respondError('Terjadi kesalahan saat mengirim laporan profil.', 500);
        }

        return $this->respondSuccess($inserted, 'Laporan profil telah diterima dan akan ditinjau oleh admin.', 201);
    }
}
