<?php

namespace App\Controllers\Api;

use App\Services\JwtService;
use App\Services\RlsContextService;
use App\Services\UserRankService;
use Config\Database;
use Throwable;

/**
 * Controller API Auth (`/api/v1/auth/*`)
 * Menangani registrasi akun baru, login JWT, profil pengguna aktif (`fn_hitung_umur`),
 * progres XP & 6 tingkatan gelar, unggah/hapus foto profil (maks 1 MB),
 * serta pembaruan profil / ganti username / ganti kata sandi (User & Admin).
 */
class Auth extends BaseApiController
{
    private const MAX_AVATAR_BYTES = 1048576; // 1 MB

    private const ALLOWED_AVATAR_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * POST /api/v1/auth/register
     * Mendaftarkan akun member baru (`role: user`) dan langsung menerbitkan JWT.
     */
    public function register()
    {
        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $username  = trim((string) ($input['username'] ?? ''));
        $email     = strtolower(trim((string) ($input['email'] ?? '')));
        $password  = (string) ($input['password'] ?? '');
        $gender    = isset($input['gender']) && $input['gender'] !== '' ? trim((string) $input['gender']) : null;
        $location  = isset($input['location']) && $input['location'] !== '' ? trim((string) $input['location']) : null;
        $birthDate = isset($input['birth_date']) && $input['birth_date'] !== '' ? trim((string) $input['birth_date']) : null;

        $errors = [];

        if ($username === '' || strlen($username) < 3 || strlen($username) > 30 || ! preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {
            $errors['username'] = 'Username wajib 3–30 karakter dan hanya boleh huruf, angka, titik, garis bawah, atau tanda hubung.';
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
            $errors['email'] = 'Format alamat email tidak valid.';
        }

        if (strlen($password) < 8) {
            $errors['password'] = 'Kata sandi minimal 8 karakter.';
        }

        if ($gender !== null && ! in_array($gender, ['Male', 'Female', 'Non-Binary'], true)) {
            $errors['gender'] = 'Gender harus salah satu dari: Male, Female, atau Non-Binary.';
        }

        if ($birthDate !== null) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) || strtotime($birthDate) === false) {
                $errors['birth_date'] = 'Format tanggal lahir harus YYYY-MM-DD.';
            } elseif ($birthDate > date('Y-m-d')) {
                $errors['birth_date'] = 'Tanggal lahir tidak boleh melebihi hari ini.';
            } elseif ($birthDate < '1900-01-01') {
                $errors['birth_date'] = 'Tanggal lahir tidak valid (minimal tahun 1900).';
            }
        }

        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $db = Database::connect('default');

        // Cek duplikasi username atau email secara case-insensitive
        $dupUsername = $db->query(
            'SELECT 1 FROM anitrack.app_user WHERE lower(username) = lower(?) LIMIT 1',
            [$username]
        )->getRow();

        if ($dupUsername !== null) {
            return $this->respondValidationError(['username' => 'Username sudah digunakan oleh akun lain.']);
        }

        $dupEmail = $db->query(
            'SELECT 1 FROM anitrack.app_user WHERE lower(email) = lower(?) LIMIT 1',
            [$email]
        )->getRow();

        if ($dupEmail !== null) {
            return $this->respondValidationError(['email' => 'Email sudah terdaftar. Silakan masuk menggunakan akun Anda.']);
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);

        try {
            $db->transBegin();
            $db->query("SELECT set_config('app.user_id', ?, true)", ['register:' . $username]);

            // Role selalu ditetapkan 'user' dari server untuk mencegah privilege escalation
            $created = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.app_user (
                        username, email, password_hash, role, gender, location, birth_date, is_active, last_online
                    )
                    VALUES (?, ?, ?, 'user', ?, ?, ?, true, now())
                    RETURNING user_id, username, email, role, gender, location, birth_date, join_date,
                              is_active, avatar_url, bio, xp, level,
                              anitrack.fn_hitung_umur(birth_date) AS age
                SQL,
                [$username, $email, $passwordHash, $gender, $location, $birthDate]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Auth::register] Gagal mendaftarkan user: ' . $e->getMessage());

            return $this->respondError('Gagal mendaftarkan akun baru. Silakan coba lagi.', 500);
        }

        $tokenData = (new JwtService())->issueToken($created);

        return $this->respondSuccess([
            'token' => $tokenData,
            'user'  => $this->formatUserProfile($created),
        ], 'Registrasi berhasil. Selamat datang di AniCine!', 201);
    }

    /**
     * POST /api/v1/auth/login
     * Masuk menggunakan email atau username + password, mengembalikan JWT.
     */
    public function login()
    {
        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? $input['username'] ?? ''));
        $password   = (string) ($input['password'] ?? '');

        $errors = [];
        if ($identifier === '') {
            $errors['identifier'] = 'Email atau username wajib diisi.';
        }
        if ($password === '') {
            $errors['password'] = 'Kata sandi wajib diisi.';
        }
        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        $db   = Database::connect('default');
        $user = $db->query(
            <<<'SQL'
                SELECT user_id, username, email, password_hash, role, gender, location,
                       birth_date, join_date, is_active, avatar_url, bio, xp, level,
                       anitrack.fn_hitung_umur(birth_date) AS age
                FROM anitrack.app_user
                WHERE email IS NOT NULL
                  AND (lower(email) = lower(?) OR lower(username) = lower(?))
                LIMIT 1
            SQL,
            [$identifier, $identifier]
        )->getRowArray();

        if ($user === null || empty($user['password_hash']) || ! password_verify($password, (string) $user['password_hash'])) {
            return $this->respondError('Email/username atau kata sandi tidak sesuai.', 401);
        }

        if ($user['is_active'] !== true && $user['is_active'] !== 't') {
            return $this->respondError('Akun Anda sedang dinonaktifkan. Hubungi administrator.', 403);
        }

        // Perbarui waktu login terakhir (lewati untuk akun admin_tester agar 100% read-only tanpa tulis DB)
        if ((string) ($user['role'] ?? 'user') !== 'admin_tester') {
            try {
                $db->transBegin();
                $db->query("SELECT set_config('app.user_id', ?, true)", [(string) $user['user_id']]);
                $db->query('UPDATE anitrack.app_user SET last_online = now() WHERE user_id = ?', [(int) $user['user_id']]);
                $db->transCommit();
            } catch (Throwable $e) {
                $db->transRollback();
            }
        }

        $tokenData = (new JwtService())->issueToken($user);

        return $this->respondSuccess([
            'token' => $tokenData,
            'user'  => $this->formatUserProfile($user),
        ], 'Berhasil masuk ke akun AniCine.');
    }

    /**
     * GET /api/v1/auth/me
     * Mengambil profil pengguna aktif beserta umur, XP & gelar, statistik watchlist & ulasan, serta panduan 6 gelar.
     */
    public function me()
    {
        $authUser = $this->getAuthUser();
        if ($authUser === null) {
            return $this->respondError('Tidak terautentikasi.', 401);
        }

        $db = Database::connect('default');

        $db->transBegin();
        RlsContextService::applyTransactionContext($db, $authUser);

        $user = $db->query(
            <<<'SQL'
                SELECT user_id, username, email, role, gender, location,
                       birth_date, join_date, last_online, is_active, version,
                       avatar_url, bio, xp, level,
                       anitrack.fn_hitung_umur(birth_date) AS age
                FROM anitrack.app_user
                WHERE user_id = ?
                LIMIT 1
            SQL,
            [$authUser['user_id']]
        )->getRowArray();

        $stats = $db->query(
            'SELECT * FROM anitrack.v_user_stats WHERE user_id = ? LIMIT 1',
            [$authUser['user_id']]
        )->getRowArray();

        $reviewStats = $db->query(
            <<<'SQL'
                SELECT
                    (
                        SELECT COUNT(*)
                        FROM anitrack.anime_review
                        WHERE user_id = ? AND is_hidden = false
                    ) AS total_reviews,
                    (
                        SELECT COUNT(*)
                        FROM anitrack.review_reaction rr
                        JOIN anitrack.anime_review r ON r.review_id = rr.review_id
                        WHERE r.user_id = ? AND r.is_hidden = false
                    ) AS helpful_received,
                    (
                        SELECT COUNT(*)
                        FROM anitrack.user_anime_list
                        WHERE user_id = ? AND status_id = 2
                    ) AS completed_anime
            SQL,
            [$authUser['user_id'], $authUser['user_id'], $authUser['user_id']]
        )->getRowArray();

        $db->transCommit();

        if ($user === null) {
            return $this->respondError('Akun pengguna tidak ditemukan.', 404);
        }

        return $this->respondSuccess([
            'user'         => $this->formatUserProfile($user),
            'watch_stats'  => $stats,
            'review_stats' => [
                'total_reviews'    => (int) ($reviewStats['total_reviews'] ?? 0),
                'helpful_received' => (int) ($reviewStats['helpful_received'] ?? 0),
                'completed_anime'  => (int) ($reviewStats['completed_anime'] ?? 0),
            ],
            'rank_tiers'   => UserRankService::allTiers(),
        ], 'Profil pengguna aktif.');
    }

    /**
     * PUT /api/v1/auth/me
     * Memperbarui profil pribadi (username, bio, gender, location, birth_date) atau mengganti kata sandi (User & Admin).
     * Bila username berubah, server menerbitkan JWT baru agar sesi langsung ter-sync.
     */
    public function updateMe()
    {
        $authUser = $this->getAuthUser();
        if ($authUser === null) {
            return $this->respondError('Tidak terautentikasi.', 401);
        }

        $input = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $db      = Database::connect('default');
        $current = $db->query(
            <<<'SQL'
                SELECT user_id, username, email, password_hash, role, gender, location,
                       birth_date, bio, avatar_url, xp, level
                FROM anitrack.app_user
                WHERE user_id = ?
                LIMIT 1
            SQL,
            [$authUser['user_id']]
        )->getRowArray();

        if ($current === null) {
            return $this->respondError('Akun pengguna tidak ditemukan.', 404);
        }

        $usernameChanged = false;
        $username        = (string) $current['username'];
        if (array_key_exists('username', $input)) {
            $candidateUsername = trim((string) $input['username']);
            if ($candidateUsername !== $username) {
                $usernameChanged = true;
                $username        = $candidateUsername;
            }
        }

        $bio       = array_key_exists('bio', $input) ? (trim((string) $input['bio']) === '' ? null : trim((string) $input['bio'])) : $current['bio'];
        $gender    = array_key_exists('gender', $input) ? (trim((string) $input['gender']) === '' ? null : trim((string) $input['gender'])) : $current['gender'];
        $location  = array_key_exists('location', $input) ? (trim((string) $input['location']) === '' ? null : trim((string) $input['location'])) : $current['location'];
        $birthDate = array_key_exists('birth_date', $input) ? (trim((string) $input['birth_date']) === '' ? null : trim((string) $input['birth_date'])) : $current['birth_date'];

        $errors = [];

        if ($usernameChanged) {
            if ($username === '' || strlen($username) < 3 || strlen($username) > 30 || ! preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {
                $errors['username'] = 'Username wajib 3–30 karakter dan hanya boleh huruf, angka, titik, garis bawah, atau tanda hubung.';
            }
        }

        if ($bio !== null && mb_strlen($bio) > 300) {
            $errors['bio'] = 'Bio singkat maksimal 300 karakter.';
        }

        if ($location !== null && mb_strlen($location) > 100) {
            $errors['location'] = 'Lokasi maksimal 100 karakter.';
        }

        if ($gender !== null && ! in_array($gender, ['Male', 'Female', 'Non-Binary'], true)) {
            $errors['gender'] = 'Gender harus salah satu dari: Male, Female, atau Non-Binary.';
        }

        if ($birthDate !== null) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) || strtotime($birthDate) === false) {
                $errors['birth_date'] = 'Format tanggal lahir harus YYYY-MM-DD.';
            } elseif ($birthDate > date('Y-m-d')) {
                $errors['birth_date'] = 'Tanggal lahir tidak boleh melebihi hari ini.';
            } elseif ($birthDate < '1900-01-01') {
                $errors['birth_date'] = 'Tanggal lahir tidak valid (minimal tahun 1900).';
            }
        }

        $newPasswordHash = null;
        if (array_key_exists('new_password', $input) && (string) $input['new_password'] !== '') {
            $currentPassword = (string) ($input['current_password'] ?? '');
            $newPassword     = (string) $input['new_password'];

            if ($currentPassword === '' || ! password_verify($currentPassword, (string) $current['password_hash'])) {
                $errors['current_password'] = 'Kata sandi saat ini tidak sesuai.';
            }
            if (strlen($newPassword) < 8) {
                $errors['new_password'] = 'Kata sandi baru minimal 8 karakter.';
            }
            if (array_key_exists('new_password_confirm', $input) && (string) $input['new_password_confirm'] !== $newPassword) {
                $errors['new_password_confirm'] = 'Konfirmasi kata sandi baru tidak cocok.';
            }

            if ($errors === []) {
                $newPasswordHash = password_hash($newPassword, PASSWORD_BCRYPT);
            }
        }

        if ($errors !== []) {
            return $this->respondValidationError($errors);
        }

        // Cek keunikan username secara case-insensitive (selain akun sendiri) -> 409 Conflict
        if ($usernameChanged) {
            $dupUsername = $db->query(
                'SELECT 1 FROM anitrack.app_user WHERE lower(username) = lower(?) AND user_id <> ? LIMIT 1',
                [$username, $authUser['user_id']]
            )->getRow();

            if ($dupUsername !== null) {
                return $this->respondError('Username sudah digunakan oleh pengguna lain. Silakan pilih username berbeda.', 409);
            }
        }

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            if ($newPasswordHash !== null) {
                $updated = $db->query(
                    <<<'SQL'
                        UPDATE anitrack.app_user
                        SET username = ?, bio = ?, gender = ?, location = ?, birth_date = ?,
                            password_hash = ?, version = version + 1, updated_at = now()
                        WHERE user_id = ?
                        RETURNING user_id, username, email, role, gender, location, birth_date,
                                  join_date, is_active, version, avatar_url, bio, xp, level,
                                  anitrack.fn_hitung_umur(birth_date) AS age
                    SQL,
                    [$username, $bio, $gender, $location, $birthDate, $newPasswordHash, $authUser['user_id']]
                )->getRowArray();
            } else {
                $updated = $db->query(
                    <<<'SQL'
                        UPDATE anitrack.app_user
                        SET username = ?, bio = ?, gender = ?, location = ?, birth_date = ?,
                            version = version + 1, updated_at = now()
                        WHERE user_id = ?
                        RETURNING user_id, username, email, role, gender, location, birth_date,
                                  join_date, is_active, version, avatar_url, bio, xp, level,
                                  anitrack.fn_hitung_umur(birth_date) AS age
                    SQL,
                    [$username, $bio, $gender, $location, $birthDate, $authUser['user_id']]
                )->getRowArray();
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Auth::updateMe] Gagal memperbarui profil: ' . $e->getMessage());

            return $this->respondError('Gagal memperbarui profil pengguna.', 500);
        }

        $responseData = [
            'user' => $this->formatUserProfile($updated),
        ];

        // Terbitkan JWT baru jika username berubah agar klaim token selalu sinkron
        if ($usernameChanged) {
            $responseData['token'] = (new JwtService())->issueToken($updated);
        }

        $message = $newPasswordHash !== null
            ? 'Kata sandi dan pengaturan akun berhasil diperbarui.'
            : 'Profil berhasil diperbarui.';

        return $this->respondSuccess($responseData, $message);
    }

    /**
     * POST /api/v1/auth/avatar
     * Mengunggah foto profil baru (maks 1 MB; ketat hanya JPG, PNG, WebP).
     * Foto lama akan dihapus otomatis dari penyimpanan lokal.
     */
    public function uploadAvatar()
    {
        $authUser = $this->getAuthUser();
        if ($authUser === null) {
            return $this->respondError('Tidak terautentikasi.', 401);
        }

        $file = $this->request->getFile('avatar');
        if ($file === null) {
            return $this->respondValidationError(['avatar' => 'Pilih file foto profil terlebih dahulu.']);
        }

        $uploadError = $file->getError();
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            return $this->respondValidationError(['avatar' => 'Ukuran foto profil tidak boleh melebihi 1 MB.']);
        }

        if (! $file->isValid() || $file->hasMoved()) {
            return $this->respondValidationError(['avatar' => 'File foto profil tidak valid atau gagal diunggah.']);
        }

        if ($file->getSize() > self::MAX_AVATAR_BYTES) {
            return $this->respondValidationError(['avatar' => 'Ukuran foto profil tidak boleh melebihi 1 MB.']);
        }

        $tmpPath = $file->getTempName();
        $finfo   = finfo_open(FILEINFO_MIME_TYPE);
        $mime    = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        if (! array_key_exists($mime, self::ALLOWED_AVATAR_MIMES)) {
            return $this->respondValidationError([
                'avatar' => 'Format foto profil hanya mendukung JPG, PNG, atau WebP.',
            ]);
        }

        // Pastikan file benar-benar gambar biner valid (mencegah spoofing header/script)
        $imageInfo = @getimagesize($tmpPath);
        if ($imageInfo === false) {
            return $this->respondValidationError([
                'avatar' => 'File gambar rusak atau bukan format gambar yang valid.',
            ]);
        }

        $extension = self::ALLOWED_AVATAR_MIMES[$mime];
        $uploadDir = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars';
        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0755, true) && ! is_dir($uploadDir)) {
            return $this->respondError('Folder penyimpanan foto profil tidak tersedia.', 500);
        }

        $fileName  = sprintf('avatar_%d_%s.%s', $authUser['user_id'], bin2hex(random_bytes(8)), $extension);
        $avatarUrl = '/uploads/avatars/' . $fileName;

        try {
            $file->move($uploadDir, $fileName);
        } catch (Throwable $e) {
            log_message('error', '[Auth::uploadAvatar] Gagal memindahkan file: ' . $e->getMessage());

            return $this->respondError('Gagal menyimpan foto profil ke server.', 500);
        }

        $db           = Database::connect('default');
        $oldAvatarUrl = null;

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $prev = $db->query(
                'SELECT avatar_url FROM anitrack.app_user WHERE user_id = ? FOR UPDATE',
                [$authUser['user_id']]
            )->getRowArray();

            if ($prev === null) {
                $db->transRollback();
                $this->removeLocalAvatarFile($avatarUrl);

                return $this->respondError('Akun pengguna tidak ditemukan.', 404);
            }

            $oldAvatarUrl = $prev['avatar_url'] ?? null;

            $updated = $db->query(
                <<<'SQL'
                    UPDATE anitrack.app_user
                    SET avatar_url = ?, version = version + 1, updated_at = now()
                    WHERE user_id = ?
                    RETURNING user_id, username, email, role, gender, location, birth_date,
                              join_date, is_active, version, avatar_url, bio, xp, level,
                              anitrack.fn_hitung_umur(birth_date) AS age
                SQL,
                [$avatarUrl, $authUser['user_id']]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            $this->removeLocalAvatarFile($avatarUrl);
            log_message('error', '[Auth::uploadAvatar] Gagal memperbarui avatar_url: ' . $e->getMessage());

            return $this->respondError('Gagal memperbarui foto profil.', 500);
        }

        // Hapus foto lama agar penyimpanan tetap rapi
        if (is_string($oldAvatarUrl) && $oldAvatarUrl !== '' && $oldAvatarUrl !== $avatarUrl) {
            $this->removeLocalAvatarFile($oldAvatarUrl);
        }

        return $this->respondSuccess([
            'avatar_url' => $avatarUrl,
            'user'       => $this->formatUserProfile($updated),
        ], 'Foto profil berhasil diperbarui.');
    }

    /**
     * DELETE /api/v1/auth/avatar
     * Menghapus foto profil aktif pengguna dan mengembalikannya ke avatar inisial.
     */
    public function deleteAvatar()
    {
        $authUser = $this->getAuthUser();
        if ($authUser === null) {
            return $this->respondError('Tidak terautentikasi.', 401);
        }

        $db           = Database::connect('default');
        $oldAvatarUrl = null;

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $authUser);

            $prev = $db->query(
                'SELECT avatar_url FROM anitrack.app_user WHERE user_id = ? FOR UPDATE',
                [$authUser['user_id']]
            )->getRowArray();

            if ($prev === null) {
                $db->transRollback();

                return $this->respondError('Akun pengguna tidak ditemukan.', 404);
            }

            $oldAvatarUrl = $prev['avatar_url'] ?? null;

            $updated = $db->query(
                <<<'SQL'
                    UPDATE anitrack.app_user
                    SET avatar_url = NULL, version = version + 1, updated_at = now()
                    WHERE user_id = ?
                    RETURNING user_id, username, email, role, gender, location, birth_date,
                              join_date, is_active, version, avatar_url, bio, xp, level,
                              anitrack.fn_hitung_umur(birth_date) AS age
                SQL,
                [$authUser['user_id']]
            )->getRowArray();

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Auth::deleteAvatar] Gagal menghapus foto profil: ' . $e->getMessage());

            return $this->respondError('Gagal menghapus foto profil.', 500);
        }

        if (is_string($oldAvatarUrl) && $oldAvatarUrl !== '') {
            $this->removeLocalAvatarFile($oldAvatarUrl);
        }

        return $this->respondSuccess([
            'user' => $this->formatUserProfile($updated),
        ], 'Foto profil berhasil dihapus.');
    }

    /**
     * Menghapus file avatar lokal secara aman (anti path-traversal).
     */
    private function removeLocalAvatarFile(?string $avatarUrl): void
    {
        if ($avatarUrl === null || ! str_starts_with($avatarUrl, '/uploads/avatars/')) {
            return;
        }

        $baseName = basename($avatarUrl);
        if (! preg_match('/^[a-zA-Z0-9_.-]+$/', $baseName)) {
            return;
        }

        $fullPath = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars' . DIRECTORY_SEPARATOR . $baseName;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    /**
     * Memformat data profil user lengkap dengan gelar & progres XP tanpa pernah menyertakan password_hash.
     */
    private function formatUserProfile(array $row): array
    {
        $role     = (string) ($row['role'] ?? 'user');
        $rankInfo = UserRankService::resolve(
            (int) ($row['xp'] ?? 0),
            $role,
            isset($row['level']) ? (int) $row['level'] : null,
            isset($row['email']) ? (string) $row['email'] : null
        );

        return [
            'user_id'     => (int) $row['user_id'],
            'username'    => (string) $row['username'],
            'email'       => (string) ($row['email'] ?? ''),
            'role'        => $role,
            'is_admin'    => in_array($role, ['admin', 'admin_tester'], true),
            'is_readonly' => ($role === 'admin_tester'),
            'avatar_url'  => $row['avatar_url'] ?? null,
            'bio'        => $row['bio'] ?? null,
            'gender'     => $row['gender'] ?? null,
            'location'   => $row['location'] ?? null,
            'birth_date' => $row['birth_date'] ?? null,
            'age'        => isset($row['age']) ? (int) $row['age'] : null,
            'join_date'  => $row['join_date'] ?? null,
            'is_active'  => ($row['is_active'] === true || $row['is_active'] === 't'),
            'xp'         => $rankInfo['xp'],
            'level'      => $rankInfo['level'],
            'rank_key'   => $rankInfo['rank_key'],
            'rank_title' => $rankInfo['rank_title'],
            'rank_info'  => $rankInfo,
        ];
    }
}
