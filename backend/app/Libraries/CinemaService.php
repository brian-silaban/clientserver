<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use Exception;

/**
 * CinemaService (Read-Only Adapter — AniCine v2.1)
 *
 * Adapter integrasi READ-ONLY ke layanan informasi bioskop Medan milik partner (NontonYuk / Satria).
 * Seluruh fitur transaksional kursi/booking telah dihapus; layanan ini hanya menyajikan:
 * - Daftar film anime yang sedang/akan tayang di bioskop Medan
 * - Jadwal tayang (tanggal, jam WIB, estimasi harga tiket)
 * - Informasi lokasi bioskop & studio di Kota Medan
 *
 * Mendukung 2 mode (Hybrid & Fail-Safe):
 * 1. EXTERNAL_API   : Konsumsi endpoint publik REST API NontonYuk (`GET /movies`, `GET /showtimes`, `GET /studios`).
 * 2. LOCAL_FALLBACK : Mode cadangan READ-ONLY ke `db_bioskop` lokal bila `cinema.api.baseURL` kosong atau server offline.
 */
class CinemaService
{
    protected string $externalBaseUrl;
    protected ?BaseConnection $bioskopDb  = null;
    protected ?BaseConnection $anitrackDb = null;

    public function __construct()
    {
        $this->externalBaseUrl = rtrim((string) env('cinema.api.baseURL', ''), '/');
    }

    /**
     * Koneksi READ-ONLY ke database bioskop partner (hanya untuk mode LOCAL_FALLBACK).
     */
    protected function getBioskopDb(): BaseConnection
    {
        if ($this->bioskopDb === null) {
            $this->bioskopDb = Database::connect('bioskop');
        }

        return $this->bioskopDb;
    }

    /**
     * Koneksi ke database utama AniCine (`db_anitrack`).
     */
    protected function getAnitrackDb(): BaseConnection
    {
        if ($this->anitrackDb === null) {
            $this->anitrackDb = Database::connect('default');
        }

        return $this->anitrackDb;
    }

    /**
     * Mengambil pemetaan dinamis anime <-> movie bioskop dari `anitrack.anime_cinema_map`.
     *
     * @param bool $activeOnly Jika true, hanya mengambil status NOW_SHOWING & UPCOMING.
     * @return array<int, array<string, mixed>> Diindeks berdasarkan cinema_movie_id.
     */
    public function getMappedMoviesByCinemaId(bool $activeOnly = true): array
    {
        $sql = 'SELECT m.map_id, m.anime_id, m.cinema_movie_id, m.screening_status, m.is_featured, m.release_note, a.title AS anime_title, a.image_url AS anime_image_url '
            . 'FROM anitrack.anime_cinema_map m '
            . 'JOIN anitrack.anime a ON a.anime_id = m.anime_id ';

        if ($activeOnly) {
            $sql .= "WHERE m.screening_status IN ('NOW_SHOWING', 'UPCOMING') ";
        }

        $sql .= 'ORDER BY m.is_featured DESC, m.map_id ASC';

        $rows = $this->getAnitrackDb()->query($sql)->getResultArray();
        $map  = [];
        foreach ($rows as $row) {
            $map[(int) $row['cinema_movie_id']] = $row;
        }

        return $map;
    }

    /**
     * Memeriksa status koneksi layanan informasi bioskop (External API NontonYuk vs Fallback Read-Only).
     */
    public function getStatus(): array
    {
        $hasExternal    = $this->externalBaseUrl !== '';
        $externalOnline = false;

        if ($hasExternal) {
            try {
                $client         = Services::curlrequest(['timeout' => 2]);
                $response       = $client->get($this->externalBaseUrl . '/movies?limit=1');
                $externalOnline = ($response->getStatusCode() === 200);
            } catch (Exception $e) {
                $externalOnline = false;
            }
        }

        $localOnline = false;
        try {
            $row         = $this->getBioskopDb()->query('SELECT 1')->getRow();
            $localOnline = ($row !== null);
        } catch (Exception $e) {
            $localOnline = false;
        }

        $activeMode = ($hasExternal && $externalOnline) ? 'EXTERNAL_API' : 'LOCAL_FALLBACK';

        return [
            'mode'            => $activeMode,
            'external_url'    => $hasExternal ? $this->externalBaseUrl : '(Mode Lokal — kompatibel dengan API NontonYuk)',
            'external_online' => $externalOnline,
            'local_db_online' => $localOnline,
            'partner_write'   => $activeMode === 'EXTERNAL_API' ? 'READ_ONLY_EXTERNAL_API' : 'READ_ONLY_LOCAL_FALLBACK',
            'city_target'     => 'Medan (Sumatera Utara)',
        ];
    }

    /**
     * Mengambil daftar film bioskop (kompatibel kontrak `GET /api/movies?search=&limit=50` NontonYuk).
     * Untuk client publik, `animeOnly = true` menyaring agar hanya menampilkan film anime terpetakan aktif.
     */
    public function getMovies(?string $search = null, bool $animeOnly = true): array
    {
        $movies = null;

        // 1. Prioritas Utama: External REST API NontonYuk (data.movies)
        if ($this->externalBaseUrl !== '') {
            try {
                $client = Services::curlrequest(['timeout' => 3]);
                $query  = ['limit' => 50];
                if ($search !== null && $search !== '') {
                    $query['search'] = $search;
                }

                $response = $client->get($this->externalBaseUrl . '/movies?' . http_build_query($query));
                if ($response->getStatusCode() === 200) {
                    $json = json_decode($response->getBody(), true);
                    $data = $json['data']['movies'] ?? $json['data'] ?? $json;
                    if (is_array($data)) {
                        $movies = $data;
                    }
                }
            } catch (Exception $e) {
                // Lanjut ke fallback read-only lokal
            }
        }

        // 2. Fallback Read-Only ke db_bioskop lokal
        if ($movies === null) {
            $builder = $this->getBioskopDb()->table('public.v_movies_lengkap_3nf');
            if ($search !== null && $search !== '') {
                $builder->groupStart()
                    ->like('LOWER(title)', strtolower($search))
                    ->orLike('LOWER(original_title)', strtolower($search))
                    ->groupEnd();
            }

            $movies = $builder->orderBy('popularity', 'DESC')->get()->getResultArray();
        }

        return $this->enrichMoviesList($movies, $animeOnly);
    }

    /**
     * Memperkaya daftar film bioskop dengan metadata pemetaan dari `anitrack.anime_cinema_map`.
     */
    protected function enrichMoviesList(array $movies, bool $animeOnly = true): array
    {
        $mappedByCinemaId = $this->getMappedMoviesByCinemaId(true);
        $result           = [];

        foreach ($movies as $movie) {
            $movieId = (int) ($movie['movie_id'] ?? $movie['id'] ?? 0);
            $mapping = $mappedByCinemaId[$movieId] ?? null;
            $isAnime = ($mapping !== null);

            if ($animeOnly && ! $isAnime) {
                continue;
            }

            $movie['movie_id']         = $movieId;
            $movie['is_anime']         = $isAnime;
            $movie['matched_anime_id'] = $mapping ? (int) $mapping['anime_id'] : null;
            $movie['screening_status'] = $mapping['screening_status'] ?? null;
            $movie['is_featured']      = $mapping ? ($mapping['is_featured'] === true || $mapping['is_featured'] === 't') : false;
            $result[]                  = $movie;
        }

        return $result;
    }

    /**
     * Mengambil jadwal tayang bioskop Medan (READ-ONLY — tanpa data kursi/booking).
     * Kompatibel penuh dengan respons `data.showtimes` milik API NontonYuk.
     */
    public function getShowtimes(
        ?int $movieId = null,
        ?string $date = null,
        ?string $cinemaName = null,
        bool $animeOnly = true
    ): array {
        $mappedByCinemaId = $this->getMappedMoviesByCinemaId(true);

        if ($animeOnly && $mappedByCinemaId === []) {
            return [];
        }

        $showtimes    = null;
        $fromExternal = false;

        // 1. Prioritas Utama: External REST API NontonYuk (GET /showtimes -> data.showtimes)
        if ($this->externalBaseUrl !== '') {
            try {
                $client = Services::curlrequest(['timeout' => 3]);
                $query  = [];
                if ($movieId !== null) {
                    $query['movie_id'] = $movieId;
                }
                if ($date !== null && $date !== '') {
                    $query['date'] = $date;
                }

                $url = $this->externalBaseUrl . '/showtimes';
                if ($query !== []) {
                    $url .= '?' . http_build_query($query);
                }

                $response = $client->get($url);
                if ($response->getStatusCode() === 200) {
                    $json = json_decode($response->getBody(), true);
                    $data = $json['data']['showtimes'] ?? $json['data'] ?? $json;
                    if (is_array($data)) {
                        $showtimes    = $data;
                        $fromExternal = true;
                    }
                }
            } catch (Exception $e) {
                // Fallback ke read-only db_bioskop
            }
        }

        // 2. Fallback Read-Only ke db_bioskop lokal (fokus jadwal, lokasi bioskop, studio, & harga)
        if ($showtimes === null) {
            $builder = $this->getBioskopDb()->table('public.showtimes sh')
                ->select('
                    sh.showtime_id,
                    sh.show_date,
                    sh.start_time,
                    sh.ticket_price,
                    sh.movie_id,
                    m.title AS movie_title,
                    m.age_rating,
                    m.duration_minutes,
                    m.poster_path,
                    st.studio_id,
                    st.cinema_name,
                    st.kecamatan,
                    st.address,
                    st.studio_name,
                    st.studio_type
                ')
                ->join('public.movies m', 'sh.movie_id = m.id')
                ->join('public.studios st', 'sh.studio_id = st.studio_id');

            if ($movieId !== null) {
                $builder->where('sh.movie_id', $movieId);
            } elseif ($animeOnly) {
                $builder->whereIn('sh.movie_id', array_keys($mappedByCinemaId));
            }

            if ($date !== null && $date !== '') {
                $builder->where('sh.show_date', $date);
            }

            if ($cinemaName !== null && $cinemaName !== '') {
                $builder->groupStart()
                    ->like('LOWER(st.cinema_name)', strtolower($cinemaName))
                    ->orLike('LOWER(st.kecamatan)', strtolower($cinemaName))
                    ->groupEnd();
            }

            $showtimes = $builder
                ->orderBy('sh.show_date', 'ASC')
                ->orderBy('sh.start_time', 'ASC')
                ->orderBy('st.cinema_name', 'ASC')
                ->get()
                ->getResultArray();
        }

        // Bila berasal dari External API NontonYuk (yang tidak menyertakan `address` di /showtimes),
        // perkaya alamat dari endpoint /studios agar kartu lokasi bioskop tetap lengkap.
        $studioAddressById = [];
        if ($fromExternal) {
            foreach ($this->getStudios() as $st) {
                $studioAddressById[(int) ($st['studio_id'] ?? 0)] = (string) ($st['address'] ?? '');
            }
        }

        $filtered = [];
        foreach ($showtimes as $row) {
            $rowMovieId = (int) ($row['movie_id'] ?? 0);
            $mapping    = $mappedByCinemaId[$rowMovieId] ?? null;

            if ($animeOnly && $mapping === null) {
                continue;
            }

            if ($cinemaName !== null && $cinemaName !== '') {
                $haystack = strtolower((string) ($row['cinema_name'] ?? '') . ' ' . (string) ($row['kecamatan'] ?? ''));
                if (strpos($haystack, strtolower($cinemaName)) === false) {
                    continue;
                }
            }

            $studioId = (int) ($row['studio_id'] ?? 0);
            $address  = trim((string) ($row['address'] ?? ''));
            if ($address === '' && isset($studioAddressById[$studioId])) {
                $address = $studioAddressById[$studioId];
            }

            $filtered[] = [
                'showtime_id'      => (int) ($row['showtime_id'] ?? 0),
                'movie_id'         => $rowMovieId,
                'anime_id'         => $mapping ? (int) $mapping['anime_id'] : null,
                'anime_title'      => $mapping['anime_title'] ?? ($row['movie_title'] ?? null),
                'anime_image_url'  => $mapping['anime_image_url'] ?? null,
                'movie_title'      => $row['movie_title'] ?? ($mapping['anime_title'] ?? null),
                'screening_status' => $mapping['screening_status'] ?? null,
                'age_rating'       => $row['age_rating'] ?? null,
                'duration_minutes' => isset($row['duration_minutes']) ? (int) $row['duration_minutes'] : null,
                'studio_id'        => $studioId,
                'cinema_name'      => (string) ($row['cinema_name'] ?? 'Bioskop Medan'),
                'kecamatan'        => (string) ($row['kecamatan'] ?? 'Medan'),
                'address'          => $address !== '' ? $address : 'Kota Medan, Sumatera Utara',
                'studio_name'      => (string) ($row['studio_name'] ?? ''),
                'studio_type'      => (string) ($row['studio_type'] ?? 'Regular 2D'),
                'show_date'        => (string) ($row['show_date'] ?? ''),
                'start_time'       => (string) ($row['start_time'] ?? ''),
                'ticket_price'     => (float) ($row['ticket_price'] ?? 0),
            ];
        }

        return $filtered;
    }

    /**
     * Mengambil daftar bioskop dan studio di Kota Medan (kompatibel `data.studios` NontonYuk).
     */
    public function getStudios(): array
    {
        if ($this->externalBaseUrl !== '') {
            try {
                $client   = Services::curlrequest(['timeout' => 3]);
                $response = $client->get($this->externalBaseUrl . '/studios');
                if ($response->getStatusCode() === 200) {
                    $json = json_decode($response->getBody(), true);
                    $data = $json['data']['studios'] ?? $json['data'] ?? $json;
                    if (is_array($data)) {
                        return $data;
                    }
                }
            } catch (Exception $e) {
                // Fallback ke read-only db_bioskop
            }
        }

        return $this->getBioskopDb()->table('public.studios')
            ->select('studio_id, cinema_name, kecamatan, address, studio_name, studio_type, capacity, base_price')
            ->orderBy('cinema_name', 'ASC')
            ->orderBy('studio_id', 'ASC')
            ->get()
            ->getResultArray();
    }
}
