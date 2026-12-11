<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * SecurityHeadersFilter
 * Menyuntikkan HTTP Security Headers standar OWASP pada setiap respons REST API
 * untuk melindungi dari clickjacking, MIME-sniffing, protokol downgrade, dan XSS.
 */
class SecurityHeadersFilter implements FilterInterface
{
    /**
     * Tidak melakukan pemrosesan sebelum controller dieksekusi.
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    /**
     * Menambahkan 6 HTTP Security Headers utama dan menyembunyikan identitas versi PHP.
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (! headers_sent()) {
            @header_remove('X-Powered-By');
        }

        // 1. Paksa komunikasi HTTPS selama 1 tahun termasuk subdomain (diabaikan browser saat HTTP localhost)
        $response->setHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        // 2. Kebijakan ketat khusus endpoint REST API JSON (tanpa eksekusi skrip, objek, atau frame)
        $response->setHeader(
            'Content-Security-Policy',
            "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'"
        );

        // 3. Cegah respons API dimuat di dalam <frame> atau <iframe> (anti-clickjacking)
        $response->setHeader('X-Frame-Options', 'DENY');

        // 4. Cegah browser menebak MIME type di luar Content-Type resmi
        $response->setHeader('X-Content-Type-Options', 'nosniff');

        // 5. Batasi informasi Referer saat lintas domain
        $response->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        // 6. Nonaktifkan akses fitur perangkat keras/sensor browser pada domain API
        $response->setHeader(
            'Permissions-Policy',
            'accelerometer=(), autoplay=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()'
        );

        return $response;
    }
}
