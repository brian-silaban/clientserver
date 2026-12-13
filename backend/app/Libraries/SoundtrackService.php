<?php

namespace App\Libraries;

use Config\Services;
use Throwable;

/**
 * SoundtrackService (Read-Only Adapter Khusus Anime — AniCine v2.2)
 *
 * Adapter integrasi READ-ONLY ke Soundtrack Catalog REST API milik partner
 * (`https://api-belakanglayar.vulnera.web.id/`).
 *
 * Prinsip ketat integrasi:
 * 1. HANYA menarik data bertipe `media_type = ANIME` (film bioskop non-anime otomatis disaring).
 * 2. Menggunakan endpoint lookup partner resmi `GET /api/partners/ANITRACK/ANIME/{animeId}/soundtracks`
 *    dengan fallback cerdas via `GET /api/works?media_type=ANIME&q=...` (cocokkan `external_id_mal` / judul)
 *    untuk judul anime yang di database partner belum memiliki `partner_source = 'ANITRACK'`.
 * 3. Menggunakan CI4 Cache (file cache + stale backup) agar tidak membebani server partner maupun latensi halaman.
 */
class SoundtrackService
{
    private const CACHE_TTL_ANIME   = 600;
    private const CACHE_TTL_CATALOG = 300;
    private const CACHE_TTL_DETAIL  = 600;
    private const CACHE_TTL_STATUS  = 120;
    private const CACHE_TTL_STALE   = 3600;
    private const HTTP_TIMEOUT_SEC  = 5;

    /**
     * Daftar nilai valid `usage_type` sesuai dokumentasi Soundtrack Catalog REST API.
     *
     * @var list<string>
     */
    public const VALID_USAGE_TYPES = [
        'OPENING',
        'ENDING',
        'THEME_SONG',
        'INSERT_SONG',
        'BGM',
        'OST_TRACK',
        'OST_ALBUM',
        'SCORE_COMPOSER',
    ];

    /**
     * Urutan prioritas tampilan kategori lagu di halaman detail anime.
     *
     * @var array<string, int>
     */
    private const USAGE_SORT_ORDER = [
        'OPENING'        => 1,
        'ENDING'         => 2,
        'THEME_SONG'     => 3,
        'INSERT_SONG'    => 4,
        'BGM'            => 5,
        'OST_TRACK'      => 6,
        'OST_ALBUM'      => 7,
        'SCORE_COMPOSER' => 8,
    ];

    protected string $baseUrl;
    protected string $apiBaseUrl;
    protected string $serviceIdentifier;
    protected string $servicePassword;

    public function __construct()
    {
        $raw = rtrim((string) env('soundtrack.api.baseURL', 'https://api-belakanglayar.vulnera.web.id'), '/');
        if (str_ends_with($raw, '/api')) {
            $this->apiBaseUrl = $raw;
            $this->baseUrl    = substr($raw, 0, -4);
        } else {
            $this->baseUrl    = $raw;
            $this->apiBaseUrl = $raw !== '' ? $raw . '/api' : '';
        }

        $this->serviceIdentifier = trim((string) env('soundtrack.api.identifier', ''));
        $this->servicePassword   = (string) env('soundtrack.api.password', '');
    }

    /**
     * Helper aman membaca cache CI4.
     */
    protected function cacheGet(string $key): mixed
    {
        try {
            return cache($key);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Helper aman menyimpan cache CI4.
     */
    protected function cacheSave(string $key, mixed $value, int $ttl): void
    {
        try {
            cache()->save($key, $value, $ttl);
        } catch (Throwable $e) {
            // Abaikan error cache agar layanan utama tetap jalan
        }
    }

    /**
     * Memastikan satu baris/objek respons dari API partner benar-benar bertipe ANIME.
     *
     * @param array<string, mixed> $item
     */
    protected function isAnimeRecord(array $item): bool
    {
        $mediaType = strtoupper(trim((string) ($item['media_type'] ?? ($item['media_work']['media_type'] ?? ''))));

        return $mediaType === 'ANIME';
    }

    /**
     * Menjalankan HTTP GET JSON ke API Soundtrack partner secara aman.
     *
     * @param array<string, string> $headers
     * @return array{status: int, json: ?array<string, mixed>}
     */
    protected function requestJson(string $url, array $headers = []): array
    {
        if ($this->baseUrl === '') {
            return ['status' => 0, 'json' => null];
        }

        try {
            $client   = Services::curlrequest([
                'timeout'         => self::HTTP_TIMEOUT_SEC,
                'connect_timeout' => 3,
                'http_errors'     => false,
            ]);
            $response = $client->get($url, [
                'headers' => array_merge(['Accept' => 'application/json'], $headers),
            ]);
            $code     = $response->getStatusCode();
            $decoded  = json_decode($response->getBody(), true);

            return [
                'status' => $code,
                'json'   => is_array($decoded) ? $decoded : null,
            ];
        } catch (Throwable $e) {
            log_message('warning', '[SoundtrackService::requestJson] ' . $e->getMessage());

            return ['status' => 0, 'json' => null];
        }
    }

    /**
     * Mendekode entitas HTML (seperti `&#039;`, `&amp;`, `&quot;`) agar teks judul lagu tampil bersih.
     */
    protected function decodeText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim($decoded);
    }

    /**
     * Menormalisasi satu entri track soundtrack anime menjadi struktur seragam dan aman.
     *
     * @param array<string, mixed> $track
     * @return array<string, mixed>
     */
    protected function normalizeTrack(array $track, ?array $workFallback = null): array
    {
        $artists = [];
        if (isset($track['artists_json']) && is_array($track['artists_json'])) {
            foreach ($track['artists_json'] as $artist) {
                if (! is_array($artist)) {
                    continue;
                }
                $artists[] = [
                    'artist_id'         => isset($artist['artist_id']) ? (int) $artist['artist_id'] : null,
                    'name'              => (string) ($artist['name'] ?? ''),
                    'role'              => (string) ($artist['role'] ?? 'PERFORMER'),
                    'photo_url'         => $artist['photo_url'] ?? null,
                    'short_description' => $artist['short_description'] ?? null,
                ];
            }
        }

        $partnerSource  = $track['partner_source'] ?? ($workFallback['partner_source'] ?? null);
        $partnerMediaId = $track['partner_media_id'] ?? ($workFallback['partner_media_id'] ?? null);
        $externalMalId  = $workFallback['external_id_mal'] ?? null;

        $linkedAnimeId = null;
        if (strtoupper((string) $partnerSource) === 'ANITRACK' && ctype_digit((string) $partnerMediaId)) {
            $linkedAnimeId = (int) $partnerMediaId;
        } elseif ($externalMalId !== null && ctype_digit((string) $externalMalId)) {
            $linkedAnimeId = (int) $externalMalId;
        }

        return [
            'track_id'         => (int) ($track['track_id'] ?? 0),
            'work_id'          => (int) ($track['work_id'] ?? ($workFallback['work_id'] ?? 0)),
            'slug'             => (string) ($track['slug'] ?? ''),
            'track_title'      => (string) $this->decodeText((string) ($track['track_title'] ?? '')),
            'usage_type'       => strtoupper((string) ($track['usage_type'] ?? 'OST_TRACK')),
            'sequence_number'  => isset($track['sequence_number']) && $track['sequence_number'] !== null ? (int) $track['sequence_number'] : null,
            'album_name'       => $this->decodeText(isset($track['album_name']) ? (string) $track['album_name'] : null),
            'duration_ms'      => isset($track['duration_ms']) && $track['duration_ms'] !== null ? (int) $track['duration_ms'] : null,
            'cover_image_url'  => $track['cover_image_url'] ?? ($track['poster_url'] ?? ($workFallback['poster_url'] ?? null)),
            'description'      => $this->decodeText(isset($track['description']) ? (string) $track['description'] : null),
            'episode_context'  => $this->decodeText(isset($track['episode_context']) ? (string) $track['episode_context'] : null),
            'scene_timestamp'  => $track['scene_timestamp'] ?? null,
            'scene_context'    => $this->decodeText(isset($track['scene_context']) ? (string) $track['scene_context'] : null),
            'is_audio_gated'   => (bool) ($track['is_audio_gated'] ?? true),
            'has_full_audio'   => (bool) ($track['has_full_audio'] ?? false),
            'source_name'      => $track['source_name'] ?? 'BelakangLayar API',
            'artists_credits'  => $this->decodeText(isset($track['artists_credits']) ? (string) $track['artists_credits'] : null),
            'artists'          => $artists,
            'media_type'       => 'ANIME',
            'media_title'      => (string) $this->decodeText((string) ($track['media_title'] ?? ($workFallback['title'] ?? ''))),
            'release_year'     => isset($track['release_year']) ? (int) $track['release_year'] : (isset($workFallback['release_year']) ? (int) $workFallback['release_year'] : null),
            'poster_url'       => $track['poster_url'] ?? ($workFallback['poster_url'] ?? null),
            'partner_source'   => $partnerSource,
            'partner_media_id' => $partnerMediaId !== null ? (string) $partnerMediaId : null,
            'anicine_anime_id' => $linkedAnimeId,
        ];
    }

    /**
     * Mengurutkan daftar lagu anime secara rapi: Opening -> Ending -> Theme -> Insert -> BGM/OST.
     *
     * @param list<array<string, mixed>> $tracks
     * @return list<array<string, mixed>>
     */
    protected function sortTracks(array $tracks): array
    {
        usort($tracks, static function (array $a, array $b): int {
            $orderA = self::USAGE_SORT_ORDER[$a['usage_type'] ?? ''] ?? 99;
            $orderB = self::USAGE_SORT_ORDER[$b['usage_type'] ?? ''] ?? 99;
            if ($orderA !== $orderB) {
                return $orderA <=> $orderB;
            }

            $seqA = $a['sequence_number'] ?? PHP_INT_MAX;
            $seqB = $b['sequence_number'] ?? PHP_INT_MAX;
            if ($seqA !== $seqB) {
                return $seqA <=> $seqB;
            }

            return ($a['track_id'] ?? 0) <=> ($b['track_id'] ?? 0);
        });

        return $tracks;
    }

    /**
     * Memeriksa status koneksi layanan Soundtrack Catalog REST API (khusus anime).
     *
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        $cached = $this->cacheGet('soundtrack_status_v1');
        if (is_array($cached)) {
            return $cached;
        }

        $configured       = $this->baseUrl !== '';
        $online           = false;
        $totalAnimeTracks = 0;

        if ($configured) {
            $root = $this->requestJson($this->baseUrl . '/');
            if ($root['status'] === 200 && ($root['json']['status'] ?? '') === 'ok') {
                $online = true;
            }

            if ($online) {
                $probe = $this->requestJson($this->apiBaseUrl . '/soundtracks?media_type=ANIME&limit=1');
                if ($probe['status'] === 200) {
                    $totalAnimeTracks = (int) ($probe['json']['pagination']['total'] ?? 0);
                }
            }
        }

        $status = [
            'mode'                   => $online ? 'EXTERNAL_API' : 'OFFLINE',
            'provider'               => 'BelakangLayar Soundtrack REST API',
            'external_url'           => $configured ? $this->baseUrl : '(Belum dikonfigurasi)',
            'external_online'        => $online,
            'anime_only_enforced'    => true,
            'total_anime_tracks'     => $totalAnimeTracks,
            'audio_proxy_configured' => ($this->serviceIdentifier !== '' && $this->servicePassword !== ''),
        ];

        $this->cacheSave('soundtrack_status_v1', $status, self::CACHE_TTL_STATUS);

        return $status;
    }

    /**
     * Mengambil daftar soundtrack KHUSUS ANIME untuk satu `anime_id` di AniCine.
     *
     * Strategi pencarian dua lapis:
     * 1. Endpoint partner langsung: `GET /api/partners/ANITRACK/ANIME/{animeId}/soundtracks`
     * 2. Fallback pencarian karya anime: `GET /api/works?media_type=ANIME&q={title}` dan cocokkan
     *    `external_id_mal === animeId` atau judul persis (khusus anime tanpa label `partner_source`).
     *
     * @return array<string, mixed>
     */
    public function getByAnimeId(int $animeId, ?string $title = null, ?string $titleEnglish = null): array
    {
        $cacheKey = 'soundtrack_anime_' . $animeId . '_v1';
        $staleKey = 'soundtrack_anime_stale_' . $animeId . '_v1';

        $cached = $this->cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $emptyResult = [
            'anime_id'               => $animeId,
            'matched'                => false,
            'match_method'           => null,
            'work'                   => null,
            'total'                  => 0,
            'soundtracks'            => [],
            'audio_proxy_configured' => ($this->serviceIdentifier !== '' && $this->servicePassword !== ''),
            'source'                 => 'belakanglayar_api',
        ];

        if ($this->apiBaseUrl === '') {
            return $emptyResult;
        }

        // Lapis 1: Endpoint partner resmi ANITRACK
        $partnerUrl = sprintf('%s/partners/ANITRACK/ANIME/%d/soundtracks', $this->apiBaseUrl, $animeId);
        $res        = $this->requestJson($partnerUrl);

        if ($res['status'] === 200 && is_array($res['json'])) {
            $work = is_array($res['json']['work'] ?? null) ? $res['json']['work'] : null;
            if ($work !== null && $this->isAnimeRecord($work)) {
                $rawTracks = is_array($res['json']['soundtracks'] ?? null) ? $res['json']['soundtracks'] : [];
                $tracks    = [];
                foreach ($rawTracks as $track) {
                    if (is_array($track) && $this->isAnimeRecord($track)) {
                        $tracks[] = $this->normalizeTrack($track, $work);
                    }
                }

                $tracks = $this->sortTracks($tracks);
                $result = [
                    'anime_id'               => $animeId,
                    'matched'                => true,
                    'match_method'           => 'partner_anitrack_id',
                    'work'                   => $this->normalizeWork($work),
                    'total'                  => count($tracks),
                    'soundtracks'            => $tracks,
                    'audio_proxy_configured' => ($this->serviceIdentifier !== '' && $this->servicePassword !== ''),
                    'source'                 => 'belakanglayar_api',
                ];

                $this->cacheSave($cacheKey, $result, self::CACHE_TTL_ANIME);
                $this->cacheSave($staleKey, $result, self::CACHE_TTL_STALE);

                return $result;
            }
        }

        // Jika error koneksi (bukan 404), coba stale cache sebelum lanjut
        if ($res['status'] === 0) {
            $stale = $this->cacheGet($staleKey);
            if (is_array($stale)) {
                return $stale;
            }

            return $emptyResult;
        }

        // Lapis 2: Fallback via /api/works?media_type=ANIME&q={title} untuk anime yang belum diberi partner_source
        $searchCandidates = array_values(array_unique(array_filter([
            $title !== null ? trim($title) : '',
            $titleEnglish !== null ? trim($titleEnglish) : '',
        ])));

        $matchedWork = null;
        foreach ($searchCandidates as $queryTitle) {
            $worksUrl = $this->apiBaseUrl . '/works?' . http_build_query([
                'media_type' => 'ANIME',
                'q'          => $queryTitle,
                'limit'      => 10,
            ]);
            $worksRes = $this->requestJson($worksUrl);
            if ($worksRes['status'] !== 200 || ! is_array($worksRes['json']['data'] ?? null)) {
                continue;
            }

            $matchedWork = $this->pickBestAnimeWork($worksRes['json']['data'], $animeId, $title, $titleEnglish);
            if ($matchedWork !== null) {
                break;
            }
        }

        if ($matchedWork !== null) {
            $workId    = (int) ($matchedWork['work_id'] ?? 0);
            $workTitle = (string) ($matchedWork['title'] ?? '');
            $tracks    = [];

            // Ambil metadata lengkap lagu dari /api/soundtracks?media_type=ANIME&q=... lalu saring ketat berdasarkan work_id
            if ($workTitle !== '') {
                $tracksUrl = $this->apiBaseUrl . '/soundtracks?' . http_build_query([
                    'media_type' => 'ANIME',
                    'q'          => $workTitle,
                    'limit'      => 100,
                ]);
                $tracksRes = $this->requestJson($tracksUrl);
                if ($tracksRes['status'] === 200 && is_array($tracksRes['json']['data'] ?? null)) {
                    foreach ($tracksRes['json']['data'] as $track) {
                        if (
                            is_array($track)
                            && $this->isAnimeRecord($track)
                            && (int) ($track['work_id'] ?? 0) === $workId
                        ) {
                            $tracks[] = $this->normalizeTrack($track, $matchedWork);
                        }
                    }
                }
            }

            // Fallback terakhir ke GET /api/works/{work_id} bila pencarian judul tidak mengembalikan baris
            if ($tracks === [] && $workId > 0) {
                $detailRes = $this->requestJson($this->apiBaseUrl . '/works/' . $workId);
                $workData  = $detailRes['json']['data'] ?? null;
                if ($detailRes['status'] === 200 && is_array($workData) && $this->isAnimeRecord($workData)) {
                    foreach (($workData['soundtracks'] ?? []) as $track) {
                        if (is_array($track)) {
                            $track['media_type'] = 'ANIME';
                            $tracks[]            = $this->normalizeTrack($track, $workData);
                        }
                    }
                }
            }

            $tracks = $this->sortTracks($tracks);
            $result = [
                'anime_id'               => $animeId,
                'matched'                => true,
                'match_method'           => ((int) ($matchedWork['external_id_mal'] ?? 0) === $animeId) ? 'external_mal_id' : 'title_match',
                'work'                   => $this->normalizeWork($matchedWork),
                'total'                  => count($tracks),
                'soundtracks'            => $tracks,
                'audio_proxy_configured' => ($this->serviceIdentifier !== '' && $this->servicePassword !== ''),
                'source'                 => 'belakanglayar_api',
            ];

            $this->cacheSave($cacheKey, $result, self::CACHE_TTL_ANIME);
            $this->cacheSave($staleKey, $result, self::CACHE_TTL_STALE);

            return $result;
        }

        // Cache hasil kosong sebentar (2 menit) agar tidak memanggil API eksternal berulang kali
        $this->cacheSave($cacheKey, $emptyResult, 120);

        return $emptyResult;
    }

    /**
     * Memilih kandidat karya ANIME paling akurat dari hasil pencarian `/api/works`.
     *
     * @param list<array<string, mixed>> $works
     * @return array<string, mixed>|null
     */
    protected function pickBestAnimeWork(
        array $works,
        int $animeId,
        ?string $title,
        ?string $titleEnglish
    ): ?array {
        $normMain = $this->normalizeComparableTitle($title);
        $normEng  = $this->normalizeComparableTitle($titleEnglish);

        // Prioritas 1: kecocokan persis external_id_mal
        foreach ($works as $work) {
            if (! is_array($work) || ! $this->isAnimeRecord($work)) {
                continue;
            }
            if ((int) ($work['external_id_mal'] ?? 0) === $animeId) {
                return $work;
            }
        }

        // Prioritas 2: kecocokan judul persis setelah normalisasi
        foreach ($works as $work) {
            if (! is_array($work) || ! $this->isAnimeRecord($work)) {
                continue;
            }
            $workNorm = $this->normalizeComparableTitle($work['title'] ?? null);
            if ($workNorm !== '' && ($workNorm === $normMain || ($normEng !== '' && $workNorm === $normEng))) {
                return $work;
            }
        }

        return null;
    }

    /**
     * Menormalisasi judul untuk perbandingan aman tanpa peka huruf besar/tanda baca.
     */
    protected function normalizeComparableTitle(?string $title): string
    {
        if ($title === null) {
            return '';
        }

        $clean = strtolower(trim($title));
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Menormalisasi metadata karya anime (`media_work`).
     *
     * @param array<string, mixed> $work
     * @return array<string, mixed>
     */
    protected function normalizeWork(array $work): array
    {
        return [
            'work_id'           => (int) ($work['work_id'] ?? 0),
            'media_type'        => 'ANIME',
            'partner_source'    => $work['partner_source'] ?? null,
            'partner_media_id'  => isset($work['partner_media_id']) ? (string) $work['partner_media_id'] : null,
            'title'             => (string) ($work['title'] ?? ''),
            'original_title'    => $work['original_title'] ?? null,
            'release_year'      => isset($work['release_year']) ? (int) $work['release_year'] : null,
            'studio_or_prod'    => $work['studio_or_prod'] ?? null,
            'format_or_genre'   => $work['format_or_genre'] ?? null,
            'external_id_mal'   => isset($work['external_id_mal']) && $work['external_id_mal'] !== null ? (int) $work['external_id_mal'] : null,
            'poster_url'        => $work['poster_url'] ?? null,
            'total_tracks'      => isset($work['total_tracks']) ? (int) $work['total_tracks'] : null,
        ];
    }

    /**
     * Mengambil katalog soundtrack KHUSUS ANIME dengan paginasi, pencarian, dan filter `usage_type`.
     *
     * @param array{page?: int, limit?: int, q?: string, usage_type?: string, has_audio?: ?bool, partner_only?: bool} $filters
     * @return array<string, mixed>
     */
    public function getCatalog(array $filters = []): array
    {
        $page      = max(1, (int) ($filters['page'] ?? 1));
        $limit     = max(1, min(50, (int) ($filters['limit'] ?? 18)));
        $q         = trim((string) ($filters['q'] ?? ''));
        $usageType = strtoupper(trim((string) ($filters['usage_type'] ?? '')));
        $hasAudio  = $filters['has_audio'] ?? null;

        // SELALU paksa `media_type = ANIME` agar tidak pernah menarik soundtrack film bioskop non-anime
        $query = [
            'page'       => $page,
            'limit'      => $limit,
            'media_type' => 'ANIME',
        ];

        if ($q !== '') {
            $query['q'] = $q;
        }
        if ($usageType !== '' && in_array($usageType, self::VALID_USAGE_TYPES, true)) {
            $query['usage_type'] = $usageType;
        }
        if ($hasAudio !== null) {
            $query['has_audio'] = $hasAudio ? 'true' : 'false';
        }
        if (! empty($filters['partner_only'])) {
            $query['partner_source'] = 'ANITRACK';
        }

        $cacheKey = 'soundtrack_catalog_' . md5(json_encode($query));
        $staleKey = 'soundtrack_catalog_stale_' . md5(json_encode($query));

        $cached = $this->cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $url = $this->apiBaseUrl . '/soundtracks?' . http_build_query($query);
        $res = $this->requestJson($url);

        if ($res['status'] !== 200 || ! is_array($res['json'])) {
            $stale = $this->cacheGet($staleKey);
            if (is_array($stale)) {
                return $stale;
            }

            return [
                'items'      => [],
                'pagination' => [
                    'current_page' => $page,
                    'per_page'     => $limit,
                    'total_data'   => 0,
                    'total_pages'  => 1,
                ],
                'online'     => false,
            ];
        }

        $rawItems = is_array($res['json']['data'] ?? null) ? $res['json']['data'] : [];
        $items    = [];
        foreach ($rawItems as $track) {
            if (is_array($track) && $this->isAnimeRecord($track)) {
                $items[] = $this->normalizeTrack($track);
            }
        }

        $pag    = is_array($res['json']['pagination'] ?? null) ? $res['json']['pagination'] : [];
        $result = [
            'items'      => $items,
            'pagination' => [
                'current_page' => (int) ($pag['page'] ?? $page),
                'per_page'     => (int) ($pag['limit'] ?? $limit),
                'total_data'   => (int) ($pag['total'] ?? count($items)),
                'total_pages'  => max(1, (int) ($pag['total_pages'] ?? 1)),
            ],
            'online'     => true,
        ];

        $this->cacheSave($cacheKey, $result, self::CACHE_TTL_CATALOG);
        $this->cacheSave($staleKey, $result, self::CACHE_TTL_STALE);

        return $result;
    }

    /**
     * Mengambil detail lengkap satu soundtrack KHUSUS ANIME (termasuk `scene_appearances` & profil artis).
     * Mengembalikan `null` apabila track tidak ditemukan atau bukan bertipe `ANIME`.
     *
     * @return array<string, mixed>|null
     */
    public function getTrackDetail(string $slugOrId): ?array
    {
        $clean = trim($slugOrId);
        if ($clean === '' || ! preg_match('/^[A-Za-z0-9_-]{1,160}$/', $clean)) {
            return null;
        }

        $cacheKey = 'soundtrack_detail_' . md5($clean);
        $cached   = $this->cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $url = $this->apiBaseUrl . '/soundtracks/' . rawurlencode($clean);
        $res = $this->requestJson($url);

        if ($res['status'] !== 200 || ! is_array($res['json']['data'] ?? null)) {
            return null;
        }

        $raw = $res['json']['data'];
        // Blokir ketat seluruh soundtrack non-anime (misalnya FILM / BIOSKOP)
        if (! $this->isAnimeRecord($raw)) {
            return null;
        }

        $mediaWork        = is_array($raw['media_work'] ?? null) ? $raw['media_work'] : null;
        $detail           = $this->normalizeTrack($raw, $mediaWork);
        $detail['work']   = $mediaWork !== null ? $this->normalizeWork($mediaWork) : null;
        $sceneAppearances = [];

        if (is_array($raw['scene_appearances'] ?? null)) {
            foreach ($raw['scene_appearances'] as $scene) {
                if (! is_array($scene)) {
                    continue;
                }
                $sceneAppearances[] = [
                    'appearance_id'       => isset($scene['appearance_id']) ? (int) $scene['appearance_id'] : null,
                    'episode_number'      => isset($scene['episode_number']) && $scene['episode_number'] !== null ? (int) $scene['episode_number'] : null,
                    'timestamp_start_sec' => $scene['timestamp_start_sec'] ?? null,
                    'timestamp_end_sec'   => $scene['timestamp_end_sec'] ?? null,
                    'scene_description'   => (string) $this->decodeText((string) ($scene['scene_description'] ?? '')),
                ];
            }
        }

        $detail['scene_appearances'] = $sceneAppearances;
        $this->cacheSave($cacheKey, $detail, self::CACHE_TTL_DETAIL);

        return $detail;
    }

    /**
     * Mengambil URL audio preview terproteksi untuk soundtrack ANIME (hanya bila kredensial layanan diset di .env).
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function getProtectedAudio(string $slugOrId): array
    {
        $detail = $this->getTrackDetail($slugOrId);
        if ($detail === null) {
            return [
                'ok'      => false,
                'status'  => 404,
                'message' => 'Soundtrack anime tidak ditemukan.',
            ];
        }

        if ($this->serviceIdentifier === '' || $this->servicePassword === '') {
            return [
                'ok'      => false,
                'status'  => 503,
                'message' => 'Pemutar audio terproteksi memerlukan kredensial layanan API Soundtrack di server.',
            ];
        }

        $token = $this->getServiceAccessToken();
        if ($token === null) {
            return [
                'ok'      => false,
                'status'  => 502,
                'message' => 'Gagal mengautentikasi sesi ke layanan API Soundtrack partner.',
            ];
        }

        $audioUrl = $this->apiBaseUrl . '/soundtracks/' . rawurlencode($slugOrId) . '/audio';
        $res      = $this->requestJson($audioUrl, ['Authorization' => 'Bearer ' . $token]);

        if ($res['status'] === 401) {
            // Token mungkin kedaluwarsa, muat ulang token 1 kali
            $token = $this->getServiceAccessToken(true);
            if ($token !== null) {
                $res = $this->requestJson($audioUrl, ['Authorization' => 'Bearer ' . $token]);
            }
        }

        if ($res['status'] === 200 && is_array($res['json']['data'] ?? null)) {
            return [
                'ok'      => true,
                'status'  => 200,
                'message' => 'Akses audio preview soundtrack anime diberikan.',
                'data'    => $res['json']['data'],
            ];
        }

        return [
            'ok'      => false,
            'status'  => $res['status'] === 404 ? 404 : 502,
            'message' => (string) ($res['json']['message'] ?? 'Audio preview tidak tersedia untuk lagu ini.'),
        ];
    }

    /**
     * Mendapatkan dan meng-cache Bearer Access Token untuk akun layanan API Soundtrack.
     */
    protected function getServiceAccessToken(bool $forceRefresh = false): ?string
    {
        $cacheKey = 'soundtrack_service_jwt_v1';
        if (! $forceRefresh) {
            $cached = $this->cacheGet($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        try {
            $client   = Services::curlrequest([
                'timeout'         => self::HTTP_TIMEOUT_SEC,
                'connect_timeout' => 3,
                'http_errors'     => false,
            ]);
            $response = $client->post($this->apiBaseUrl . '/auth/login', [
                'headers' => [
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/json',
                ],
                'body'    => json_encode([
                    'identifier' => $this->serviceIdentifier,
                    'password'   => $this->servicePassword,
                ]),
            ]);

            if ($response->getStatusCode() === 200) {
                $json  = json_decode($response->getBody(), true);
                $token = is_string($json['access_token'] ?? null) ? $json['access_token'] : null;
                $ttl   = max(60, ((int) ($json['expires_in'] ?? 3600)) - 300);

                if ($token !== null && $token !== '') {
                    $this->cacheSave($cacheKey, $token, $ttl);

                    return $token;
                }
            }
        } catch (Throwable $e) {
            log_message('warning', '[SoundtrackService::getServiceAccessToken] ' . $e->getMessage());
        }

        return null;
    }
}
