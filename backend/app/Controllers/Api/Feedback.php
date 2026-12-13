<?php

namespace App\Controllers\Api;

use App\Services\JwtService;
use App\Services\RlsContextService;
use Config\Database;
use Throwable;

/**
 * Controller API Masukan & Saran Pengguna (`/api/v1/feedback`, `/api/v1/admin/feedback*`)
 *
 * - `create()` terbuka untuk pengunjung publik (tanpa login) dengan rate limiting & honeypot anti-spam.
 *   Bila pengirim kebetulan sedang login (JWT valid), akunnya otomatis ditautkan.
 * - `adminIndex()`, `adminUpdate()`, dan `adminDelete()` dilindungi filter `jwt:admin`.
 */
class Feedback extends BaseApiController
{
    private const ALLOWED_CATEGORIES = ['FEATURE', 'BUG', 'ANIME_REQUEST', 'OTHER'];
    private const ALLOWED_STATUSES   = ['NEW', 'READ', 'RESOLVED'];

    /**
     * POST /api/v1/feedback
     * Menerima masukan atau saran dari pengunjung publik maupun member terdaftar.
     */
    public function create()
    {
        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Data masukan harus dikirim dalam format yang valid.', 400);
        }

        // Honeypot anti-bot: jika kolom jebakan terisi, balas sukses semu tanpa menulis ke DB
        $honeypot = trim((string) ($input['website'] ?? ''));
        if ($honeypot !== '') {
            return $this->respondSuccess(['received' => true], 'Terima kasih! Masukan Anda telah diterima.', 201);
        }

        $category      = strtoupper(trim((string) ($input['category'] ?? 'FEATURE')));
        $senderName    = trim((string) ($input['sender_name'] ?? ''));
        $senderContact = trim((string) ($input['sender_contact'] ?? ''));
        $message       = trim((string) ($input['message'] ?? ''));
        $pageUrl       = trim((string) ($input['page_url'] ?? ''));

        $errors = [];
        if (! in_array($category, self::ALLOWED_CATEGORIES, true)) {
            $errors['category'] = 'Pilih kategori masukan yang tersedia.';
        }
        if (mb_strlen($message) < 10) {
            $errors['message'] = 'Pesan masukan minimal 10 karakter agar jelas dibaca admin.';
        } elseif (mb_strlen($message) > 1000) {
            $errors['message'] = 'Pesan masukan maksimal 1.000 karakter.';
        }
        if (mb_strlen($senderName) > 80) {
            $errors['sender_name'] = 'Nama pengirim maksimal 80 karakter.';
        }
        if (mb_strlen($senderContact) > 120) {
            $errors['sender_contact'] = 'Kontak atau email maksimal 120 karakter.';
        }
        if (mb_strlen($pageUrl) > 255) {
            $pageUrl = mb_substr($pageUrl, 0, 255);
        }

        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        // Jika pengguna kebetulan login, cek apakah akun admin_tester (diblokir keras dari aksi tulis)
        $optionalUser = $this->resolveOptionalAuthUser();
        $db           = Database::connect('default');

        if ($optionalUser !== null) {
            $dbUser = $db->query(
                'SELECT role FROM anitrack.app_user WHERE user_id = ? LIMIT 1',
                [(int) $optionalUser['user_id']]
            )->getRowArray();

            if ($dbUser !== null && (string) $dbUser['role'] === 'admin_tester') {
                return $this->respondError(
                    'Anda hanya tester (mode hanya baca). Pengiriman masukan dinonaktifkan pada akun tester.',
                    403
                );
            }
        }

        $userId = $optionalUser !== null ? (int) $optionalUser['user_id'] : null;
        if ($senderName === '' && $optionalUser !== null && ! empty($optionalUser['username'])) {
            $senderName = (string) $optionalUser['username'];
        }

        try {
            $db->transBegin();
            if ($optionalUser !== null) {
                RlsContextService::applyTransactionContext($db, $optionalUser);
            } else {
                $db->query("SELECT set_config('app.user_id', 'guest', true)");
                $db->query("SELECT set_config('app.user_role', 'guest', true)");
            }

            $inserted = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.user_feedback (
                        user_id, sender_name, sender_contact, category, message, page_url, status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, 'NEW')
                    RETURNING feedback_id, category, status, created_at
                SQL,
                [
                    $userId,
                    $senderName !== '' ? $senderName : null,
                    $senderContact !== '' ? $senderContact : null,
                    $category,
                    $message,
                    $pageUrl !== '' ? $pageUrl : null,
                ]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Feedback::create] ' . $e->getMessage());

            return $this->respondError('Gagal mengirim masukan. Silakan coba beberapa saat lagi.', 500);
        }

        return $this->respondSuccess([
            'feedback_id' => (int) ($inserted['feedback_id'] ?? 0),
            'category'    => (string) ($inserted['category'] ?? $category),
            'status'      => (string) ($inserted['status'] ?? 'NEW'),
            'created_at'  => $inserted['created_at'] ?? null,
        ], 'Terima kasih! Masukan Anda berhasil dikirim ke tim AniCine.', 201);
    }

    /**
     * GET /api/v1/admin/feedback
     * Daftar masukan & saran untuk Panel Admin beserta filter status, kategori, dan pencarian.
     */
    public function adminIndex()
    {
        $status   = strtoupper(trim((string) ($this->request->getGet('status') ?? 'ALL')));
        $category = strtoupper(trim((string) ($this->request->getGet('category') ?? 'ALL')));
        $q        = trim((string) ($this->request->getGet('q') ?? ''));
        $page     = $this->getPage();
        $perPage  = $this->getPerPage(20, 50);
        $offset   = ($page - 1) * $perPage;

        $where  = [];
        $params = [];

        if (in_array($status, self::ALLOWED_STATUSES, true)) {
            $where[]  = 'f.status = ?';
            $params[] = $status;
        }
        if (in_array($category, self::ALLOWED_CATEGORIES, true)) {
            $where[]  = 'f.category = ?';
            $params[] = $category;
        }
        if ($q !== '') {
            $where[]  = '(f.message ILIKE ? OR COALESCE(f.sender_name, \'\') ILIKE ? OR COALESCE(f.sender_contact, \'\') ILIKE ? OR COALESCE(f.page_url, \'\') ILIKE ? OR COALESCE(u.username, \'\') ILIKE ?)';
            $like     = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $db       = Database::connect('default');

        $countsRow = $db->query(<<<'SQL'
            SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE status = 'NEW') AS new_count,
                COUNT(*) FILTER (WHERE status = 'READ') AS read_count,
                COUNT(*) FILTER (WHERE status = 'RESOLVED') AS resolved_count
            FROM anitrack.user_feedback
        SQL)->getRowArray();

        $totalData = (int) ($db->query(
            <<<SQL
                SELECT COUNT(*) AS cnt
                FROM anitrack.user_feedback f
                LEFT JOIN anitrack.app_user u ON u.user_id = f.user_id
                {$whereSql}
            SQL,
            $params
        )->getRowArray()['cnt'] ?? 0);

        $rows = $db->query(
            <<<SQL
                SELECT
                    f.feedback_id,
                    f.user_id,
                    u.username AS account_username,
                    f.sender_name,
                    f.sender_contact,
                    f.category,
                    f.message,
                    f.page_url,
                    f.status,
                    f.admin_note,
                    f.resolved_by,
                    ru.username AS resolved_by_username,
                    f.created_at,
                    f.updated_at
                FROM anitrack.user_feedback f
                LEFT JOIN anitrack.app_user u ON u.user_id = f.user_id
                LEFT JOIN anitrack.app_user ru ON ru.user_id = f.resolved_by
                {$whereSql}
                ORDER BY
                    CASE WHEN f.status = 'NEW' THEN 0 WHEN f.status = 'READ' THEN 1 ELSE 2 END,
                    f.created_at DESC,
                    f.feedback_id DESC
                LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        foreach ($rows as &$row) {
            $row['feedback_id'] = (int) $row['feedback_id'];
            $row['user_id']     = $row['user_id'] !== null ? (int) $row['user_id'] : null;
            $row['resolved_by'] = $row['resolved_by'] !== null ? (int) $row['resolved_by'] : null;
        }
        unset($row);

        return $this->respondSuccess($rows, 'Daftar masukan dan saran pengguna.', 200, [
            'counts' => [
                'total'    => (int) ($countsRow['total'] ?? 0),
                'new'      => (int) ($countsRow['new_count'] ?? 0),
                'read'     => (int) ($countsRow['read_count'] ?? 0),
                'resolved' => (int) ($countsRow['resolved_count'] ?? 0),
            ],
            'pager' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => max(1, (int) ceil($totalData / $perPage)),
            ],
        ]);
    }

    /**
     * PATCH /api/v1/admin/feedback/{id}
     * Admin memperbarui status (`NEW`/`READ`/`RESOLVED`) dan catatan tindak lanjut.
     */
    public function adminUpdate($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Masukan tidak ditemukan.', 404);
        }

        $feedbackId = (int) $id;
        $input      = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $db       = Database::connect('default');
        $existing = $db->query(
            'SELECT * FROM anitrack.user_feedback WHERE feedback_id = ? LIMIT 1',
            [$feedbackId]
        )->getRowArray();

        if ($existing === null) {
            return $this->respondError('Data masukan tidak ditemukan.', 404);
        }

        $status = isset($input['status'])
            ? strtoupper(trim((string) $input['status']))
            : (string) $existing['status'];
        $adminNote = array_key_exists('admin_note', $input)
            ? (trim((string) $input['admin_note']) === '' ? null : trim((string) $input['admin_note']))
            : $existing['admin_note'];

        $errors = [];
        if (! in_array($status, self::ALLOWED_STATUSES, true)) {
            $errors['status'] = 'Status harus salah satu dari: NEW, READ, atau RESOLVED.';
        }
        if ($adminNote !== null && mb_strlen($adminNote) > 400) {
            $errors['admin_note'] = 'Catatan admin maksimal 400 karakter.';
        }

        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $authUser   = $this->getAuthUser();
        $resolvedBy = $status === 'RESOLVED' ? (int) $authUser['user_id'] : null;

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $updated = $db->query(
                <<<'SQL'
                    UPDATE anitrack.user_feedback
                    SET status = ?, admin_note = ?, resolved_by = ?, updated_at = now()
                    WHERE feedback_id = ?
                    RETURNING *
                SQL,
                [$status, $adminNote, $resolvedBy, $feedbackId]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Feedback::adminUpdate] ' . $e->getMessage());

            return $this->respondError('Gagal memperbarui status masukan.', 500);
        }

        $updated['feedback_id'] = (int) $updated['feedback_id'];

        return $this->respondSuccess($updated, 'Status masukan berhasil diperbarui.');
    }

    /**
     * DELETE /api/v1/admin/feedback/{id}
     * Admin menghapus data masukan (misal spam atau duplikat).
     */
    public function adminDelete($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Masukan tidak ditemukan.', 404);
        }

        $feedbackId = (int) $id;
        $db         = Database::connect('default');

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            $deleted = $db->query(
                'DELETE FROM anitrack.user_feedback WHERE feedback_id = ? RETURNING feedback_id',
                [$feedbackId]
            )->getRowArray();

            if ($deleted === null) {
                $db->transRollback();

                return $this->respondError('Data masukan tidak ditemukan.', 404);
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Feedback::adminDelete] ' . $e->getMessage());

            return $this->respondError('Gagal menghapus data masukan.', 500);
        }

        return $this->respondSuccess(['feedback_id' => $feedbackId], 'Masukan berhasil dihapus.');
    }

    /**
     * Membaca token JWT opsional bila pengirim masukan sedang login.
     *
     * @return array<string, mixed>|null
     */
    private function resolveOptionalAuthUser(): ?array
    {
        $authHeader = $this->request->getHeaderLine('Authorization');
        if (! preg_match('/^Bearer\s+(\S+)$/i', trim($authHeader), $matches)) {
            return null;
        }

        try {
            return (new JwtService())->verifyToken($matches[1]);
        } catch (Throwable $e) {
            return null;
        }
    }
}
