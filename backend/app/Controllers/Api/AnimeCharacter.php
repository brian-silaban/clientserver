<?php

namespace App\Controllers\Api;

use App\Models\AnimeModel;
use App\Services\RlsContextService;
use Config\Database;
use Throwable;

/**
 * Controller API Manajemen Karakter & Pengisi Suara Admin (`/api/v1/admin/anime/{id}/characters*`)
 *
 * Seluruh endpoint pada controller ini dilindungi filter `jwt:admin`.
 * Mengelola tabel ternormalisasi 3NF:
 * - `anitrack.character`
 * - `anitrack.voice_actor`
 * - `anitrack.anime_character`
 */
class AnimeCharacter extends BaseApiController
{
    private const ALLOWED_ROLES = ['MAIN', 'SUPPORTING'];

    /**
     * GET /api/v1/admin/anime/{anime_id}/characters
     * Mengambil daftar karakter & pengisi suara untuk satu judul anime.
     */
    public function index($animeIdParam = null)
    {
        if (! ctype_digit((string) $animeIdParam)) {
            return $this->respondError('Anime tidak ditemukan.', 404);
        }

        $animeId = (int) $animeIdParam;
        $db      = Database::connect('default');
        $anime   = $db->query(
            'SELECT anime_id, title, image_url FROM anitrack.anime WHERE anime_id = ? LIMIT 1',
            [$animeId]
        )->getRowArray();

        if ($anime === null) {
            return $this->respondError("Anime dengan ID {$animeId} tidak ditemukan.", 404);
        }

        $characters = (new AnimeModel())->getCharacters($animeId);

        return $this->respondSuccess([
            'anime' => [
                'anime_id'  => (int) $anime['anime_id'],
                'title'     => (string) $anime['title'],
                'image_url' => $anime['image_url'] ?? null,
            ],
            'characters' => $characters,
        ], 'Daftar karakter dan pengisi suara anime.');
    }

    /**
     * GET /api/v1/admin/voice-actors?q=...
     * Pencarian autocomplete pengisi suara (seiyuu) yang sudah terdaftar di database.
     */
    public function voiceActors()
    {
        $q  = trim((string) ($this->request->getGet('q') ?? ''));
        $db = Database::connect('default');

        if ($q !== '') {
            $rows = $db->query(
                <<<'SQL'
                    SELECT va_id, name, language, image_url
                    FROM anitrack.voice_actor
                    WHERE name ILIKE ?
                    ORDER BY name ASC
                    LIMIT 15
                SQL,
                ['%' . $q . '%']
            )->getResultArray();
        } else {
            $rows = $db->query(
                <<<'SQL'
                    SELECT va_id, name, language, image_url
                    FROM anitrack.voice_actor
                    ORDER BY va_id DESC
                    LIMIT 15
                SQL
            )->getResultArray();
        }

        foreach ($rows as &$row) {
            $row['va_id'] = (int) $row['va_id'];
        }
        unset($row);

        return $this->respondSuccess($rows, 'Daftar pengisi suara anime.');
    }

    /**
     * POST /api/v1/admin/anime/{anime_id}/characters
     * Menambahkan karakter baru beserta pengisi suara (opsional) pada anime tertentu.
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

        $validated = $this->validateCharacterPayload($input);
        if ($validated['errors'] !== []) {
            return $this->respondValidationError($validated['errors']);
        }
        $data = $validated['data'];

        $db = Database::connect('default');
        $animeExists = $db->query(
            'SELECT 1 FROM anitrack.anime WHERE anime_id = ? LIMIT 1',
            [$animeId]
        )->getRowArray();

        if ($animeExists === null) {
            return $this->respondError("Anime dengan ID {$animeId} tidak ditemukan.", 404);
        }

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            // Tentukan urutan tampil otomatis bila tidak diisi
            $displayOrder = $data['display_order'];
            if ($displayOrder === null) {
                $maxRow       = $db->query(
                    'SELECT COALESCE(MAX(display_order), 0) AS max_ord FROM anitrack.anime_character WHERE anime_id = ?',
                    [$animeId]
                )->getRowArray();
                $displayOrder = min(32767, ((int) ($maxRow['max_ord'] ?? 0)) + 1);
            }

            // 1. Buat baris karakter baru
            $charRow = $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.character (name, image_url)
                    VALUES (?, ?)
                    RETURNING character_id, name, image_url
                SQL,
                [$data['character_name'], $data['character_image_url']]
            )->getRowArray();

            $characterId = (int) $charRow['character_id'];

            // 2. Resolve atau buat pengisi suara (seiyuu) bila diisi
            $vaId = $this->resolveOrUpsertVoiceActor(
                $db,
                $data['va_name'],
                $data['va_language'],
                $data['va_image_url']
            );

            // 3. Hubungkan pada tabel relasi 3NF anitrack.anime_character
            $db->query(
                <<<'SQL'
                    INSERT INTO anitrack.anime_character (anime_id, character_id, va_id, role, display_order)
                    VALUES (?, ?, ?, ?, ?)
                SQL,
                [$animeId, $characterId, $vaId, $data['role'], $displayOrder]
            );

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[AnimeCharacter::create] ' . $e->getMessage());

            return $this->respondError('Gagal menambahkan karakter dan pengisi suara.', 500);
        }

        $characters = (new AnimeModel())->getCharacters($animeId);

        return $this->respondSuccess([
            'character_id' => $characterId,
            'characters'   => $characters,
        ], 'Karakter dan pengisi suara berhasil ditambahkan.', 201);
    }

    /**
     * PUT /api/v1/admin/anime/{anime_id}/characters/{character_id}
     * Memperbarui data karakter, peran, urutan tampil, dan pengisi suaranya.
     */
    public function update($animeIdParam = null, $characterIdParam = null)
    {
        if (! ctype_digit((string) $animeIdParam) || ! ctype_digit((string) $characterIdParam)) {
            return $this->respondError('Data karakter tidak ditemukan.', 404);
        }

        $animeId     = (int) $animeIdParam;
        $characterId = (int) $characterIdParam;
        $input       = $this->getJsonInput();
        if ($input === null) {
            return $this->respondError('Body request harus berupa JSON dan tidak boleh kosong.', 400);
        }

        $validated = $this->validateCharacterPayload($input);
        if ($validated['errors'] !== []) {
            return $this->respondValidationError($validated['errors']);
        }
        $data = $validated['data'];

        $db       = Database::connect('default');
        $existing = $db->query(
            'SELECT anime_id, character_id, va_id, display_order FROM anitrack.anime_character WHERE anime_id = ? AND character_id = ? LIMIT 1',
            [$animeId, $characterId]
        )->getRowArray();

        if ($existing === null) {
            return $this->respondError('Karakter tidak ditemukan pada anime ini.', 404);
        }

        $displayOrder = $data['display_order'] ?? (int) ($existing['display_order'] ?? 1);

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            // 1. Perbarui identitas karakter
            $db->query(
                'UPDATE anitrack.character SET name = ?, image_url = ? WHERE character_id = ?',
                [$data['character_name'], $data['character_image_url'], $characterId]
            );

            // 2. Resolve atau buat/perbarui pengisi suara
            $vaId = $this->resolveOrUpsertVoiceActor(
                $db,
                $data['va_name'],
                $data['va_language'],
                $data['va_image_url'],
                $existing['va_id'] !== null ? (int) $existing['va_id'] : null
            );

            // 3. Perbarui relasi anime_character
            $db->query(
                <<<'SQL'
                    UPDATE anitrack.anime_character
                    SET va_id = ?, role = ?, display_order = ?
                    WHERE anime_id = ? AND character_id = ?
                SQL,
                [$vaId, $data['role'], $displayOrder, $animeId, $characterId]
            );

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[AnimeCharacter::update] ' . $e->getMessage());

            return $this->respondError('Gagal memperbarui data karakter dan pengisi suara.', 500);
        }

        $characters = (new AnimeModel())->getCharacters($animeId);

        return $this->respondSuccess([
            'character_id' => $characterId,
            'characters'   => $characters,
        ], 'Data karakter dan pengisi suara berhasil diperbarui.');
    }

    /**
     * DELETE /api/v1/admin/anime/{anime_id}/characters/{character_id}
     * Menghapus karakter dari anime (dan menghapus baris karakter bila tidak dipakai anime lain).
     */
    public function delete($animeIdParam = null, $characterIdParam = null)
    {
        if (! ctype_digit((string) $animeIdParam) || ! ctype_digit((string) $characterIdParam)) {
            return $this->respondError('Data karakter tidak ditemukan.', 404);
        }

        $animeId     = (int) $animeIdParam;
        $characterId = (int) $characterIdParam;
        $db          = Database::connect('default');

        $existing = $db->query(
            'SELECT 1 FROM anitrack.anime_character WHERE anime_id = ? AND character_id = ? LIMIT 1',
            [$animeId, $characterId]
        )->getRowArray();

        if ($existing === null) {
            return $this->respondError('Karakter tidak ditemukan pada anime ini.', 404);
        }

        try {
            $db->transBegin();
            RlsContextService::applyTransactionContext($db, $this->getAuthUser());

            $db->query(
                'DELETE FROM anitrack.anime_character WHERE anime_id = ? AND character_id = ?',
                [$animeId, $characterId]
            );

            // Bersihkan baris karakter yatim bila tidak terhubung dengan anime lain
            $remainingLinks = (int) ($db->query(
                'SELECT COUNT(*) AS cnt FROM anitrack.anime_character WHERE character_id = ?',
                [$characterId]
            )->getRowArray()['cnt'] ?? 0);

            if ($remainingLinks === 0) {
                $db->query('DELETE FROM anitrack.character WHERE character_id = ?', [$characterId]);
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[AnimeCharacter::delete] ' . $e->getMessage());

            return $this->respondError('Gagal menghapus karakter dari anime.', 500);
        }

        $characters = (new AnimeModel())->getCharacters($animeId);

        return $this->respondSuccess([
            'character_id' => $characterId,
            'characters'   => $characters,
        ], 'Karakter berhasil dihapus dari anime.');
    }

    /**
     * Memvalidasi payload tambah/ubah karakter dan pengisi suara.
     *
     * @param array<string, mixed> $input
     * @return array{data: array<string, mixed>, errors: array<string, string>}
     */
    private function validateCharacterPayload(array $input): array
    {
        $errors = [];

        $charName     = trim((string) ($input['character_name'] ?? ''));
        $charImageUrl = trim((string) ($input['character_image_url'] ?? ''));
        $role         = strtoupper(trim((string) ($input['role'] ?? 'SUPPORTING')));
        $orderRaw     = $input['display_order'] ?? null;

        $vaName     = trim((string) ($input['va_name'] ?? ''));
        $vaLanguage = trim((string) ($input['va_language'] ?? 'Japanese'));
        $vaImageUrl = trim((string) ($input['va_image_url'] ?? ''));

        if (mb_strlen($charName) < 1 || mb_strlen($charName) > 150) {
            $errors['character_name'] = 'Nama karakter wajib diisi (maksimal 150 karakter).';
        }
        if ($charImageUrl !== '' && ! preg_match('#^https?://#i', $charImageUrl)) {
            $errors['character_image_url'] = 'URL foto karakter harus diawali https:// atau http://.';
        } elseif (mb_strlen($charImageUrl) > 255) {
            $errors['character_image_url'] = 'URL foto karakter maksimal 255 karakter.';
        }

        if (! in_array($role, self::ALLOWED_ROLES, true)) {
            $errors['role'] = 'Peran karakter harus MAIN atau SUPPORTING.';
        }

        $displayOrder = null;
        if ($orderRaw !== null && $orderRaw !== '') {
            if (! ctype_digit((string) $orderRaw) || (int) $orderRaw < 1 || (int) $orderRaw > 32767) {
                $errors['display_order'] = 'Urutan tampil harus berupa angka positif (1–32767).';
            } else {
                $displayOrder = (int) $orderRaw;
            }
        }

        if ($vaName !== '' && mb_strlen($vaName) > 150) {
            $errors['va_name'] = 'Nama pengisi suara maksimal 150 karakter.';
        }
        if ($vaLanguage === '') {
            $vaLanguage = 'Japanese';
        } elseif (mb_strlen($vaLanguage) > 30) {
            $errors['va_language'] = 'Bahasa pengisi suara maksimal 30 karakter.';
        }
        if ($vaImageUrl !== '' && ! preg_match('#^https?://#i', $vaImageUrl)) {
            $errors['va_image_url'] = 'URL foto pengisi suara harus diawali https:// atau http://.';
        } elseif (mb_strlen($vaImageUrl) > 255) {
            $errors['va_image_url'] = 'URL foto pengisi suara maksimal 255 karakter.';
        }

        return [
            'errors' => $errors,
            'data'   => [
                'character_name'      => $charName,
                'character_image_url' => $charImageUrl !== '' ? $charImageUrl : null,
                'role'                => $role,
                'display_order'       => $displayOrder,
                'va_name'             => $vaName !== '' ? $vaName : null,
                'va_language'         => $vaLanguage,
                'va_image_url'        => $vaImageUrl !== '' ? $vaImageUrl : null,
            ],
        ];
    }

    /**
     * Menemukan pengisi suara yang cocok di `anitrack.voice_actor` atau menyisipkan yang baru.
     */
    private function resolveOrUpsertVoiceActor(
        $db,
        ?string $vaName,
        string $vaLanguage,
        ?string $vaImageUrl,
        ?int $currentVaId = null
    ): ?int {
        if ($vaName === null) {
            return null;
        }

        // Cek apakah pengisi suara dengan nama & bahasa sama sudah ada di tabel voice_actor
        $matched = $db->query(
            <<<'SQL'
                SELECT va_id, image_url
                FROM anitrack.voice_actor
                WHERE lower(name) = lower(?) AND lower(language) = lower(?)
                LIMIT 1
            SQL,
            [$vaName, $vaLanguage]
        )->getRowArray();

        if ($matched !== null) {
            $matchedId = (int) $matched['va_id'];
            // Perbarui foto jika admin mengisi URL foto baru
            if ($vaImageUrl !== null && $vaImageUrl !== ($matched['image_url'] ?? null)) {
                $db->query(
                    'UPDATE anitrack.voice_actor SET image_url = ? WHERE va_id = ?',
                    [$vaImageUrl, $matchedId]
                );
            }

            return $matchedId;
        }

        // Jika sedang mengedit dan VA lama hanya dipakai 1 karakter ini, perbarui langsung barisnya
        if ($currentVaId !== null) {
            $usageCnt = (int) ($db->query(
                'SELECT COUNT(*) AS cnt FROM anitrack.anime_character WHERE va_id = ?',
                [$currentVaId]
            )->getRowArray()['cnt'] ?? 0);

            if ($usageCnt <= 1) {
                $db->query(
                    'UPDATE anitrack.voice_actor SET name = ?, language = ?, image_url = ? WHERE va_id = ?',
                    [$vaName, $vaLanguage, $vaImageUrl, $currentVaId]
                );

                return $currentVaId;
            }
        }

        // Buat baris voice_actor baru
        $inserted = $db->query(
            <<<'SQL'
                INSERT INTO anitrack.voice_actor (name, language, image_url)
                VALUES (?, ?, ?)
                RETURNING va_id
            SQL,
            [$vaName, $vaLanguage, $vaImageUrl]
        )->getRowArray();

        return (int) $inserted['va_id'];
    }
}
