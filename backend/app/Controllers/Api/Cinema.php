<?php

namespace App\Controllers\Api;

use App\Libraries\CinemaService;

/**
 * Controller API Cinema (`/api/v1/cinema/*`)
 * Menyediakan layanan baca (READ-ONLY) informasi film anime bioskop, jadwal penayangan,
 * serta daftar lokasi bioskop & studio di Kota Medan melalui `CinemaService`.
 */
class Cinema extends BaseApiController
{
    private CinemaService $cinema;

    public function __construct()
    {
        $this->cinema = new CinemaService();
    }

    /**
     * GET /api/v1/cinema/status
     * Status koneksi integrasi bioskop (EXTERNAL_API NontonYuk vs LOCAL_FALLBACK Read-Only).
     */
    public function status()
    {
        $response = $this->respondSuccess($this->cinema->getStatus(), 'Status layanan informasi bioskop Medan.');

        return $this->withPublicCache($response, 60, 180);
    }

    /**
     * GET /api/v1/cinema/movies
     * Daftar film bioskop. Default `anime_only=1` agar client HANYA melihat film anime.
     */
    public function movies()
    {
        $q            = $this->request->getGet('q');
        $animeOnlyRaw = $this->request->getGet('anime_only');
        $animeOnly    = ($animeOnlyRaw === null) ? true : filter_var($animeOnlyRaw, FILTER_VALIDATE_BOOLEAN);
        $movies       = $this->cinema->getMovies($q !== null ? (string) $q : null, $animeOnly);

        $response = $this->respondSuccess($movies, 'Daftar film anime di bioskop Medan.', 200, [
            'total'               => count($movies),
            'anime_only_enforced' => $animeOnly,
        ]);

        return $this->withPublicCache($response, 120, 300);
    }

    /**
     * GET /api/v1/cinema/showtimes
     * Jadwal penayangan KHUSUS film anime di bioskop Medan (tanpa denah kursi/booking).
     * Query params: `?anime_id=`, `?movie_id=`, `?date=YYYY-MM-DD`, `?cinema=`
     */
    public function showtimes()
    {
        $animeId = $this->request->getGet('anime_id');
        $movieId = $this->request->getGet('movie_id');
        $date    = $this->request->getGet('date');
        $cinema  = $this->request->getGet('cinema');

        $resolvedMovieId = null;

        if ($movieId !== null && ctype_digit((string) $movieId)) {
            $resolvedMovieId = (int) $movieId;
        } elseif ($animeId !== null && ctype_digit((string) $animeId)) {
            $mapped = $this->cinema->getMappedMoviesByCinemaId(true);
            foreach ($mapped as $cMovieId => $row) {
                if ((int) $row['anime_id'] === (int) $animeId) {
                    $resolvedMovieId = (int) $cMovieId;
                    break;
                }
            }

            if ($resolvedMovieId === null) {
                $response = $this->respondSuccess([], 'Anime ini belum memiliki jadwal tayang aktif di bioskop Medan.', 200, [
                    'total'               => 0,
                    'anime_only_enforced' => true,
                ]);

                return $this->withPublicCache($response, 60, 180);
            }
        }

        $showtimes = $this->cinema->getShowtimes(
            $resolvedMovieId,
            $date ? (string) $date : null,
            $cinema ? (string) $cinema : null,
            true
        );

        $response = $this->respondSuccess($showtimes, 'Jadwal tayang anime di bioskop Medan.', 200, [
            'total'               => count($showtimes),
            'anime_only_enforced' => true,
        ]);

        return $this->withPublicCache($response, 60, 180);
    }

    /**
     * GET /api/v1/cinema/studios
     * Daftar jaringan bioskop, alamat, kecamatan, dan studio di Kota Medan.
     */
    public function studios()
    {
        $summary = $this->cinema->getStudiosSummary();
        $studios = $summary['studios'] ?? [];

        $response = $this->respondSuccess($studios, 'Daftar jaringan bioskop dan studio di Kota Medan.', 200, [
            'total'        => count($studios),
            'cinemas'      => $summary['cinemas'] ?? [],
            'kecamatan'    => $summary['kecamatan'] ?? [],
            'studio_types' => $summary['studio_types'] ?? [],
            'data_source'  => $summary['data_source'] ?? 'nontonyuk_api',
        ]);

        return $this->withPublicCache($response, 300, 600);
    }
}
