<?php

namespace App\Controllers\Api;

use App\Services\RlsContextService;
use App\Services\UserRankService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use Throwable;

/**
 * Controller API Interaksi Ulasan (`/api/v1/reviews/{id}/helpful|replies|report`, `/api/v1/replies/{id}`)
 *
 * Menangani:
 * - Toggle reaksi "Bermanfaat" (`HELPFUL`) + pembaruan otomatis XP penulis ulasan (+5 XP).
 * - Balasan komentar 1 tingkat (`review_reply`) dengan proteksi RLS.
 * - Pelaporan ulasan bermasalah (`review_report`) dengan UNIQUE pelapor -> Panel Admin.
 */
class ReviewInteraction extends BaseApiController
{
    private const ALLOWED_REPORT_REASONS = [
        'SPOILER_NO_TAG',
        'TOXIC',
        'SPAM',
        'OFF_TOPIC',
    ];

    /**
     * POST /api/v1/reviews/{review_id}/helpful (JWT user/admin)
     * Toggle reaksi "Bermanfaat" pada ulasan orang lain lalu hitung ulang XP penulis secara atomik.
     */
    public function toggleHelpful($reviewIdParam = null)
    {
        if (! ctype_digit((string) $reviewIdParam)) {
            return $this->respondError('Ulasan tidak ditemukan.', 404);
        }

        $reviewId = (int) $reviewIdParam;
        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $review = $db->query(
                'SELECT review_id, user_id, is_hidden FROM anitrack.anime_review WHERE review_id = ? LIMIT 1',
                [$reviewId]
            )->getRowArray();

            if ($review === null || $review['is_hidden'] === true || $review['is_hidden'] === 't') {
                $db->transRollback();

                return $this->respondError('Ulasan tidak ditemukan.', 404);
            }

            $authorId = (int) $review['user_id'];
            if ($authorId === $authUser['user_id']) {
                $db->transRollback();

                return $this->respondError('Anda tidak dapat memberi tanda Bermanfaat pada ulasan sendiri.', 422);
            }

            $existing = $db->query(
                'SELECT 1 FROM anitrack.review_reaction WHERE review_id = ? AND user_id = ? LIMIT 1',
                [$reviewId, $authUser['user_id']]
            )->getRow();

            if ($existing !== null) {
                $db->query(
                    'DELETE FROM anitrack.review_reaction WHERE review_id = ? AND user_id = ?',
                    [$reviewId, $authUser['user_id']]
                );
                $isHelpful = false;
            } else {
                $db->query(
                    "INSERT INTO anitrack.review_reaction (review_id, user_id, reaction_type) VALUES (?, ?, 'HELPFUL')",
                    [$reviewId, $authUser['user_id']]
                );
                $isHelpful = true;
            }

            // Perbarui XP & level penulis ulasan secara atomik (+5 / -5 XP)
            $db->query('SELECT * FROM anitrack.fn_recalc_user_xp(?)', [$authorId]);

            $countRow = $db->query(
                'SELECT COUNT(*) AS cnt FROM anitrack.review_reaction WHERE review_id = ?',
                [$reviewId]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[ReviewInteraction::toggleHelpful] ' . $e->getMessage());

            return $this->respondError('Gagal memperbarui reaksi ulasan.', 500);
        }

        return $this->respondSuccess([
            'review_id'        => $reviewId,
            'is_helpful_by_me' => $isHelpful,
            'helpful_count'    => (int) ($countRow['cnt'] ?? 0),
        ], $isHelpful ? 'Ditandai sebagai ulasan bermanfaat.' : 'Tanda bermanfaat dibatalkan.');
    }

    /**
     * POST /api/v1/reviews/{review_id}/replies (JWT user/admin)
     * Menambahkan balasan komentar 1 tingkat di bawah sebuah ulasan.
     */
    public function addReply($reviewIdParam = null)
    {
        if (! ctype_digit((string) $reviewIdParam)) {
            return $this->respondError('Ulasan tidak ditemukan.', 404);
        }

        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $body = trim((string) ($input['body'] ?? ''));
        if (mb_strlen($body) < 2 || mb_strlen($body) > 500) {
            return $this->respondValidationError([
                'body' => 'Balasan wajib diisi antara 2 hingga 500 karakter.',
            ]);
        }

        $reviewId = (int) $reviewIdParam;
        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $review = $db->query(
                'SELECT review_id, is_hidden FROM anitrack.anime_review WHERE review_id = ? LIMIT 1',
                [$reviewId]
            )->getRowArray();

            if ($review === null || $review['is_hidden'] === true || $review['is_hidden'] === 't') {
                $db->transRollback();

                return $this->respondError('Ulasan tidak ditemukan.', 404);
            }

            $inserted = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.review_reply (review_id, user_id, body)
                    VALUES (?, ?, ?)
                    RETURNING reply_id, review_id, user_id, body, created_at, updated_at
                SQL,
                [$reviewId, $authUser['user_id'], $body]
            )->getRowArray();

            $author = $db->query(
                'SELECT username, role, avatar_url, xp, level FROM anitrack.app_user WHERE user_id = ? LIMIT 1',
                [$authUser['user_id']]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[ReviewInteraction::addReply] ' . $e->getMessage());

            return $this->respondError('Gagal menyimpan balasan komentar.', 500);
        }

        $rankInfo = UserRankService::resolve(
            (int) ($author['xp'] ?? 0),
            (string) ($author['role'] ?? 'user'),
            isset($author['level']) ? (int) $author['level'] : null
        );

        return $this->respondSuccess([
            'reply_id'   => (int) $inserted['reply_id'],
            'review_id'  => (int) $inserted['review_id'],
            'user_id'    => (int) $inserted['user_id'],
            'username'   => (string) ($author['username'] ?? $authUser['username']),
            'avatar_url' => $author['avatar_url'] ?? null,
            'level'      => $rankInfo['level'],
            'rank_key'   => $rankInfo['rank_key'],
            'rank_title' => $rankInfo['rank_title'],
            'is_admin'   => ((string) ($author['role'] ?? 'user') === 'admin'),
            'body'       => (string) $inserted['body'],
            'created_at' => $inserted['created_at'],
        ], 'Balasan berhasil dikirim.', 201);
    }

    /**
     * DELETE /api/v1/replies/{reply_id} (JWT user/admin)
     * Menghapus balasan komentar sendiri (atau oleh admin) dengan proteksi RLS.
     */
    public function deleteReply($replyIdParam = null)
    {
        if (! ctype_digit((string) $replyIdParam)) {
            return $this->respondError('Balasan tidak ditemukan.', 404);
        }

        $replyId  = (int) $replyIdParam;
        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $existing = $db->query(
                'SELECT reply_id, user_id FROM anitrack.review_reply WHERE reply_id = ? FOR UPDATE',
                [$replyId]
            )->getRowArray();

            if ($existing === null) {
                $db->transRollback();

                return $this->respondError('Balasan tidak ditemukan atau Anda tidak memiliki akses untuk menghapusnya.', 404);
            }

            if ((int) $existing['user_id'] !== $authUser['user_id'] && $authUser['role'] !== 'admin') {
                $db->transRollback();

                return $this->respondError('Anda tidak berhak menghapus balasan milik pengguna lain.', 403);
            }

            $db->query('DELETE FROM anitrack.review_reply WHERE reply_id = ?', [$replyId]);
            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[ReviewInteraction::deleteReply] ' . $e->getMessage());

            return $this->respondError('Gagal menghapus balasan.', 500);
        }

        return $this->respondSuccess(['reply_id' => $replyId], 'Balasan berhasil dihapus.');
    }

    /**
     * POST /api/v1/reviews/{review_id}/report (JWT user/admin)
     * Melaporkan ulasan pengguna lain ke Panel Admin.
     */
    public function reportReview($reviewIdParam = null)
    {
        if (! ctype_digit((string) $reviewIdParam)) {
            return $this->respondError('Ulasan tidak ditemukan.', 404);
        }

        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $reason = strtoupper(trim((string) ($input['reason'] ?? '')));
        $detail = isset($input['detail']) ? trim((string) $input['detail']) : '';
        $detail = $detail !== '' ? $detail : null;

        $errors = [];
        if (! in_array($reason, self::ALLOWED_REPORT_REASONS, true)) {
            $errors['reason'] = 'Alasan laporan harus salah satu dari: Spoiler Tanpa Penanda, Kata Kasar/Toksik, Spam, atau Tidak Relevan.';
        }
        if ($detail !== null && mb_strlen($detail) > 300) {
            $errors['detail'] = 'Detail laporan maksimal 300 karakter.';
        }

        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $reviewId = (int) $reviewIdParam;
        $authUser = $this->getAuthUser();
        $db       = Database::connect('default');

        $review = $db->query(
            'SELECT review_id, user_id, is_hidden FROM anitrack.anime_review WHERE review_id = ? LIMIT 1',
            [$reviewId]
        )->getRowArray();

        if ($review === null || $review['is_hidden'] === true || $review['is_hidden'] === 't') {
            return $this->respondError('Ulasan tidak ditemukan.', 404);
        }

        if ((int) $review['user_id'] === $authUser['user_id']) {
            return $this->respondError('Anda tidak dapat melaporkan ulasan milik sendiri.', 422);
        }

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $insertRes = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.review_report (
                        review_id, reporter_user_id, reason, detail
                    )
                    VALUES (?, ?, ?, ?)
                    RETURNING report_id, review_id, reason, status, created_at
                SQL,
                [$reviewId, $authUser['user_id'], $reason, $detail]
            );

            if ($insertRes === false) {
                $dbError = (string) ($db->error()['message'] ?? '');
                $db->transRollback();

                if (str_contains($dbError, 'uq_review_report_user') || str_contains($dbError, '23505')) {
                    return $this->respondError('Anda sudah pernah melaporkan ulasan ini.', 409);
                }

                return $this->respondError('Gagal mengirim laporan ulasan.', 500);
            }

            $inserted = $insertRes->getRowArray();
            $db->transCommit();
        } catch (DatabaseException $e) {
            $db->transRollback();

            if (str_contains($e->getMessage(), 'uq_review_report_user') || str_contains($e->getMessage(), '23505')) {
                return $this->respondError('Anda sudah pernah melaporkan ulasan ini.', 409);
            }

            return $this->respondError('Gagal mengirim laporan ulasan.', 500);
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[ReviewInteraction::reportReview] ' . $e->getMessage());

            return $this->respondError('Terjadi kesalahan saat mengirim laporan ulasan.', 500);
        }

        return $this->respondSuccess($inserted, 'Laporan ulasan berhasil dikirim dan akan ditinjau oleh admin.', 201);
    }
}
