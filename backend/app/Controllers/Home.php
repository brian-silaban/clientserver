<?php

namespace App\Controllers;

use App\Libraries\CinemaService;
use CodeIgniter\HTTP\ResponseInterface;

class Home extends BaseController
{
    /**
     * Endpoint informasi root Server Backend AniCine v2.1 (REST API v1).
     */
    public function index(): ResponseInterface
    {
        $cinemaStatus = (new CinemaService())->getStatus();

        return $this->response->setJSON([
            'status'      => 200,
            'message'     => 'AniCine v2.3 REST API Server aktif',
            'version'     => 'v1',
            'api_base'    => '/api/v1',
            'cinema_mode' => $cinemaStatus['mode'],
            'endpoints'   => [
                'public' => [
                    'POST /api/v1/auth/register',
                    'POST /api/v1/auth/login',
                    'GET  /api/v1/anime',
                    'GET  /api/v1/anime/meta',
                    'GET  /api/v1/anime/trending',
                    'GET  /api/v1/anime/upcoming',
                    'GET  /api/v1/anime/theatrical',
                    'GET  /api/v1/anime/{id}',
                    'GET  /api/v1/anime/{id}/characters',
                    'GET  /api/v1/anime/{id}/recommendations',
                    'GET  /api/v1/anime/{id}/reviews',
                    'GET  /api/v1/anime/{id}/streaming-links',
                    'GET  /api/v1/users/{username}',
                    'GET  /api/v1/cinema/status',
                    'GET  /api/v1/cinema/movies',
                    'GET  /api/v1/cinema/showtimes',
                    'GET  /api/v1/cinema/studios',
                ],
                'member_jwt' => [
                    'GET|PUT /api/v1/auth/me',
                    'POST|DELETE /api/v1/auth/avatar',
                    'GET /api/v1/watchlist',
                    'PUT|DELETE /api/v1/watchlist/{anime_id}',
                    'GET /api/v1/reviews/me',
                    'POST /api/v1/anime/{anime_id}/reviews',
                    'PUT|DELETE /api/v1/reviews/{review_id}',
                    'POST /api/v1/reviews/{review_id}/helpful',
                    'POST /api/v1/reviews/{review_id}/replies',
                    'DELETE /api/v1/replies/{reply_id}',
                    'POST /api/v1/reviews/{review_id}/report',
                    'POST /api/v1/users/{username}/report',
                ],
                'admin_jwt' => [
                    'POST|PUT|DELETE /api/v1/anime',
                    'GET /api/v1/admin/dashboard',
                    'GET|POST|PUT|DELETE /api/v1/admin/theatrical',
                    'GET|PATCH /api/v1/admin/reviews',
                    'GET /api/v1/admin/reports',
                    'PATCH /api/v1/admin/reports/review/{id}',
                    'PATCH /api/v1/admin/reports/profile/{id}',
                    'GET|POST|PUT|DELETE /api/v1/admin/streaming-links',
                    'GET|PATCH /api/v1/admin/users',
                    'GET /api/v1/admin/audit-logs',
                    'GET|POST /api/v1/backups',
                    'GET /api/v1/backups/{name}/verify',
                ],
            ],
        ]);
    }
}
