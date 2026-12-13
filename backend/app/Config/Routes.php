<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// ============================================================================
// REST API v1 — AniCine v2.1 (Port 8083)
// ============================================================================
// Tangani seluruh CORS preflight OPTIONS agar browser tidak menerima 404 sebelum filter Cors berjalan
$routes->options('api/v1/(:any)', static function () {
    return service('response')->setStatusCode(204);
});

$routes->group('api/v1', ['namespace' => 'App\Controllers\Api'], static function ($routes) {
    // ------------------------------------------------------------------------
    // 1. Autentikasi Publik (Rate Limited via ThrottleFilter)
    // ------------------------------------------------------------------------
    $routes->post('auth/register', 'Auth::register', ['filter' => 'throttle:10,60']);
    $routes->post('auth/login', 'Auth::login', ['filter' => 'throttle:15,60']);

    // ------------------------------------------------------------------------
    // 2. Katalog Anime, Ulasan, Tonton Legal & Jadwal Bioskop (Read-Only Publik)
    // ------------------------------------------------------------------------
    $routes->get('anime', 'Anime::index');
    $routes->get('anime/meta', 'Anime::meta');
    $routes->get('anime/trending', 'Anime::trending');
    $routes->get('anime/upcoming', 'Anime::upcoming');
    $routes->get('anime/theatrical', 'Anime::theatrical');
    $routes->get('anime/tahun/(:num)', 'Anime::byYear/$1');
    $routes->get('anime/(:num)/characters', 'Anime::characters/$1');
    $routes->get('anime/(:num)/recommendations', 'Anime::recommendations/$1');
    $routes->get('anime/(:num)/soundtracks', 'Soundtrack::byAnime/$1');
    $routes->get('anime/(:num)/reviews', 'Review::byAnime/$1');
    $routes->get('anime/(:num)/streaming-links', 'StreamingLink::byAnime/$1');
    $routes->get('anime/(:num)', 'Anime::show/$1');

    $routes->get('cinema/status', 'Cinema::status');
    $routes->get('cinema/movies', 'Cinema::movies');
    $routes->get('cinema/showtimes', 'Cinema::showtimes');
    $routes->get('cinema/studios', 'Cinema::studios');

    // Soundtrack Anime Partner API (Read-Only, khusus media_type=ANIME)
    $routes->get('soundtracks/status', 'Soundtrack::status');
    $routes->get('soundtracks', 'Soundtrack::index');
    $routes->get('soundtracks/(:segment)', 'Soundtrack::show/$1');

    // Profil publik pengguna (hanya mengekspos data publik; tanpa email/birth_date)
    $routes->get('users/(:segment)', 'Profile::show/$1');

    // Masukan & Saran pengunjung publik (tanpa wajib login, dilindungi Rate Limiting & honeypot)
    $routes->post('feedback', 'Feedback::create', ['filter' => 'throttle:5,300']);

    // ------------------------------------------------------------------------
    // 3. Endpoint Member & Admin (Wajib Login — JWT role: user atau admin)
    // ------------------------------------------------------------------------
    $routes->group('', ['filter' => 'jwt:user,admin'], static function ($routes) {
        $routes->get('auth/me', 'Auth::me');
        $routes->put('auth/me', 'Auth::updateMe');
        $routes->post('auth/avatar', 'Auth::uploadAvatar');
        $routes->delete('auth/avatar', 'Auth::deleteAvatar');

        $routes->get('watchlist', 'Watchlist::index');
        $routes->put('watchlist/(:num)', 'Watchlist::upsert/$1');
        $routes->delete('watchlist/(:num)', 'Watchlist::delete/$1');

        $routes->get('reviews/me', 'Review::myReviews');
        $routes->put('reviews/(:num)', 'Review::update/$1');
        $routes->delete('reviews/(:num)', 'Review::delete/$1');

        // Interaksi ulasan (Bermanfaat & Balasan komentar 1 tingkat)
        $routes->post('reviews/(:num)/helpful', 'ReviewInteraction::toggleHelpful/$1');
        $routes->post('reviews/(:num)/replies', 'ReviewInteraction::addReply/$1');
        $routes->delete('replies/(:num)', 'ReviewInteraction::deleteReply/$1');

        // Akses audio preview terproteksi soundtrack anime (opsional jika kredensial layanan aktif)
        $routes->get('soundtracks/(:segment)/audio', 'Soundtrack::audio/$1');
    });

    // Pembuatan ulasan & pelaporan dilindungi JWT + Rate Limiting
    $routes->post('anime/(:num)/reviews', 'Review::create/$1', ['filter' => ['jwt:user,admin', 'throttle:20,60']]);
    $routes->post('reviews/(:num)/report', 'ReviewInteraction::reportReview/$1', ['filter' => ['jwt:user,admin', 'throttle:15,60']]);
    $routes->post('users/(:segment)/report', 'Profile::report/$1', ['filter' => ['jwt:user,admin', 'throttle:15,60']]);

    // ------------------------------------------------------------------------
    // 4. Endpoint Khusus Administrator (Wajib Login — JWT role: admin)
    // ------------------------------------------------------------------------
    $routes->group('', ['filter' => 'jwt:admin'], static function ($routes) {
        // CRUD Katalog Anime (dengan Optimistic Locking & Audit Log)
        $routes->post('anime', 'Anime::create');
        $routes->put('anime/(:num)', 'Anime::update/$1');
        $routes->patch('anime/(:num)', 'Anime::update/$1');
        $routes->delete('anime/(:num)', 'Anime::delete/$1');

        // CRUD Karakter & Pengisi Suara (Seiyuu) per Anime
        $routes->get('admin/voice-actors', 'AnimeCharacter::voiceActors');
        $routes->get('admin/anime/(:num)/characters', 'AnimeCharacter::index/$1');
        $routes->post('admin/anime/(:num)/characters', 'AnimeCharacter::create/$1');
        $routes->put('admin/anime/(:num)/characters/(:num)', 'AnimeCharacter::update/$1/$2');
        $routes->delete('admin/anime/(:num)/characters/(:num)', 'AnimeCharacter::delete/$1/$2');

        // Manajemen Admin
        $routes->get('admin/dashboard', 'Admin::dashboard');
        $routes->get('admin/theatrical', 'Admin::theatricalList');
        $routes->post('admin/theatrical', 'Admin::createTheatrical');
        $routes->put('admin/theatrical/(:num)', 'Admin::updateTheatrical/$1');
        $routes->delete('admin/theatrical/(:num)', 'Admin::deleteTheatrical/$1');

        // Moderasi Ulasan & Pusat Laporan Pengguna
        $routes->get('admin/reviews', 'Admin::reviews');
        $routes->patch('admin/reviews/(:num)/visibility', 'Admin::updateReviewVisibility/$1');
        $routes->get('admin/reports', 'Admin::reports');
        $routes->patch('admin/reports/review/(:num)', 'Admin::resolveReviewReport/$1');
        $routes->patch('admin/reports/profile/(:num)', 'Admin::resolveProfileReport/$1');

        // Manajemen Masukan & Saran Pengunjung
        $routes->get('admin/feedback', 'Feedback::adminIndex');
        $routes->patch('admin/feedback/(:num)', 'Feedback::adminUpdate/$1');
        $routes->delete('admin/feedback/(:num)', 'Feedback::adminDelete/$1');

        // Manajemen Tautan Platform Tonton Legal
        $routes->get('admin/streaming-links', 'StreamingLink::adminIndex');
        $routes->post('admin/streaming-links', 'StreamingLink::create');
        $routes->put('admin/streaming-links/(:num)', 'StreamingLink::update/$1');
        $routes->delete('admin/streaming-links/(:num)', 'StreamingLink::delete/$1');

        $routes->get('admin/users', 'Admin::users');
        $routes->patch('admin/users/(:num)', 'Admin::updateUser/$1');

        $routes->get('admin/audit-logs', 'Admin::auditLogs');

        // Backup & Verifikasi Database (Admin Only — tanpa restore/unduh publik)
        $routes->get('backups', 'Backup::index');
        $routes->get('backups/(:segment)/verify', 'Backup::verify/$1');
    });

    // Pemicu backup dilindungi JWT Admin + Rate Limiting ketat
    $routes->post('backups', 'Backup::create', ['filter' => ['jwt:admin', 'throttle:5,60']]);
});
