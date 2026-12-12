<?php

namespace App\Controllers\Api;

use App\Libraries\SoundtrackService;
use Config\Database;

/**
 * Controller API Soundtrack Anime (`/api/v1/soundtracks/*` & `/api/v1/anime/{id}/soundtracks`)
 *
 * Menyediakan layanan baca (READ-ONLY) katalog OST, Opening, Ending, Insert Song, dan BGM
 * KHUSUS ANIME yang ditarik dari Soundtrack Catalog REST API partner (`BelakangLayar`).
 * Seluruh soundtrack film non-anime otomatis disaring oleh `SoundtrackService`.
 */
class Soundtrack extends BaseApiController
{
    private SoundtrackService $soundtrack;

    public function __construct()
    {
        $this->soundtrack = new SoundtrackService();
    }

    /**
     * GET /api/v1/soundtracks/status
     * Status koneksi layanan API Soundtrack partner (khusus anime).
     */
    public function status()
    {
        $response = $this->respondSuccess(
            $this->soundtrack->getStatus(),
            'Status layanan integrasi soundtrack anime.'
        );

        return $this->withPublicCache($response, 60, 180);
    }

    /**
     * GET /api/v1/soundtracks
     * Katalog soundtrack KHUSUS ANIME dengan paginasi, pencarian, dan filter `usage_type`.
     * Query params: `?page=`, `?limit=`, `?q=`, `?usage_type=`, `?has_audio=`, `?partner_only=`
     */
    public function index()
    {
        $page        = $this->getPage();
        $limit       = max(1, min(50, (int) ($this->request->getGet('limit') ?? $this->request->getGet('per_page') ?? 18)));
        $q           = trim((string) ($this->request->getGet('q') ?? ''));
        $usageType   = strtoupper(trim((string) ($this->request->getGet('usage_type') ?? '')));
        $hasAudioRaw = $this->request->getGet('has_audio');
        $partnerOnly = filter_var($this->request->getGet('partner_only') ?? false, FILTER_VALIDATE_BOOLEAN);

        $hasAudio = null;
        if ($hasAudioRaw !== null && $hasAudioRaw !== '') {
            $hasAudio = filter_var($hasAudioRaw, FILTER_VALIDATE_BOOLEAN);
        }

        if ($usageType !== '' && ! in_array($usageType, SoundtrackService::VALID_USAGE_TYPES, true)) {
            return $this->respondValidationError([
                'usage_type' => 'Kategori pemakaian lagu tidak valid.',
            ]);
        }

        $result = $this->soundtrack->getCatalog([
            'page'         => $page,
            'limit'        => $limit,
            'q'            => $q,
            'usage_type'   => $usageType,
            'has_audio'    => $hasAudio,
            'partner_only' => $partnerOnly,
        ]);

        $response = $this->respondSuccess(
            $result['items'],
            'Daftar katalog soundtrack khusus anime.',
            200,
            [
                'pager'               => $result['pagination'],
                'anime_only_enforced' => true,
                'online'              => $result['online'],
            ]
        );

        return $this->withPublicCache($response, 120, 300);
    }

    /**
     * GET /api/v1/soundtracks/{slugOrId}
     * Detail lengkap 1 soundtrack KHUSUS ANIME (termasuk daftar artis dan kemunculan adegan).
     */
    public function show($slugOrId = null)
    {
        $key = trim((string) $slugOrId);
        if ($key === '') {
            return $this->respondError('Soundtrack anime tidak ditemukan.', 404);
        }

        $detail = $this->soundtrack->getTrackDetail($key);
        if ($detail === null) {
            return $this->respondError('Soundtrack anime tidak ditemukan.', 404);
        }

        $response = $this->respondSuccess($detail, 'Detail lengkap soundtrack anime.');

        return $this->withPublicCache($response, 180, 600);
    }

    /**
     * GET /api/v1/anime/{id}/soundtracks
     * Daftar soundtrack (Opening, Ending, Insert Song, BGM) untuk satu judul anime di katalog AniCine.
     */
    public function byAnime($id = null)
    {
        if (! ctype_digit((string) $id)) {
            return $this->respondError('Anime tidak ditemukan.', 404);
        }

        $animeId = (int) $id;
        $db      = Database::connect('default');
        $anime   = $db->query(
            'SELECT anime_id, title, title_english FROM anitrack.anime WHERE anime_id = ? LIMIT 1',
            [$animeId]
        )->getRowArray();

        if ($anime === null) {
            return $this->respondError("Anime dengan ID {$animeId} tidak ditemukan.", 404);
        }

        $result = $this->soundtrack->getByAnimeId(
            $animeId,
            $anime['title'] ?? null,
            $anime['title_english'] ?? null
        );

        $response = $this->respondSuccess(
            $result,
            $result['total'] > 0
                ? 'Daftar soundtrack anime berhasil dimuat.'
                : 'Belum ada data soundtrack untuk judul anime ini.',
            200,
            ['total' => $result['total']]
        );

        return $this->withPublicCache($response, 180, 600);
    }

    /**
     * GET /api/v1/soundtracks/{slugOrId}/audio (Member & Admin — JWT)
     * Mengambil URL audio preview terproteksi untuk satu soundtrack ANIME.
     */
    public function audio($slugOrId = null)
    {
        $key = trim((string) $slugOrId);
        if ($key === '') {
            return $this->respondError('Soundtrack anime tidak ditemukan.', 404);
        }

        $result = $this->soundtrack->getProtectedAudio($key);
        if (! $result['ok']) {
            return $this->respondError($result['message'], $result['status']);
        }

        return $this->respondSuccess($result['data'] ?? [], $result['message']);
    }
}
