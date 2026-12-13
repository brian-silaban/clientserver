<?php

namespace App\Filters;

use App\Services\JwtService;
use App\Services\RlsContextService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Throwable;

/**
 * JwtFilter
 * Middleware autentikasi Bearer JWT, verifikasi status akun real-time di database,
 * Role-Based Access Control (RBAC), serta pengunci keras Read-Only untuk `admin_tester`.
 *
 * Cara pemakaian pada Routes.php:
 * - `['filter' => 'jwt:user,admin']` : Member, Admin, atau Admin Tester (GET/HEAD saja).
 * - `['filter' => 'jwt:admin']`      : Khusus Administrator atau Admin Tester (GET/HEAD saja).
 */
class JwtFilter implements FilterInterface
{
    private const READ_ONLY_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * Memvalidasi header Authorization Bearer JWT, memverifikasi peran aktual di DB,
     * dan memblokir mutasi (POST/PUT/PATCH/DELETE) untuk akun `admin_tester`.
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        RlsContextService::setAuthUser(null);

        $method = strtoupper($request->getMethod());

        // Lewati preflight CORS OPTIONS
        if ($method === 'OPTIONS') {
            return null;
        }

        $authHeader = $request->getHeaderLine('Authorization');
        if (! preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $matches)) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 401,
                    'message' => 'Token autentikasi tidak ditemukan. Silakan masuk terlebih dahulu.',
                ]);
        }

        $jwt  = new JwtService();
        $user = $jwt->verifyToken($matches[1]);

        if ($user === null) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 401,
                    'message' => 'Token autentikasi tidak valid atau sudah kedaluwarsa. Silakan masuk kembali.',
                ]);
        }

        // Verifikasi peran & status aktif langsung terhadap database (anti token stale/escalation)
        $dbUser = $this->fetchActualUserRole((int) $user['user_id']);
        if ($dbUser === null) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 401,
                    'message' => 'Akun tidak ditemukan atau sudah tidak berlaku.',
                ]);
        }

        $isActive = ($dbUser['is_active'] === true || $dbUser['is_active'] === 't');
        if (! $isActive) {
            return service('response')
                ->setStatusCode(403)
                ->setJSON([
                    'status'  => 403,
                    'message' => 'Akun Anda sedang dinonaktifkan. Hubungi administrator.',
                ]);
        }

        $actualRole   = (string) $dbUser['role'];
        $user['role'] = $actualRole;

        // Benteng keras Read-Only untuk akun `admin_tester` (anti DevTools / Postman / method-override)
        if ($actualRole === 'admin_tester') {
            if (! $this->isStrictlyReadOnlyRequest($request, $method)) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON([
                        'status'  => 403,
                        'message' => 'Anda hanya tester (mode hanya baca). Aksi menambah, mengubah, atau menghapus data dinonaktifkan.',
                    ]);
            }

            // Pada request GET/HEAD, admin_tester boleh meninjau rute jwt:admin maupun jwt:user,admin
            $allowedForTester = empty($arguments)
                || in_array('admin', $arguments, true)
                || in_array('user', $arguments, true)
                || in_array('admin_tester', $arguments, true);

            if (! $allowedForTester) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON([
                        'status'  => 403,
                        'message' => 'Akses ditolak untuk akun tester pada endpoint ini.',
                    ]);
            }

            RlsContextService::setAuthUser($user);

            return null;
        }

        // Periksa kecocokan role untuk user/admin reguler
        if (! empty($arguments) && ! in_array($actualRole, $arguments, true)) {
            return service('response')
                ->setStatusCode(403)
                ->setJSON([
                    'status'  => 403,
                    'message' => 'Akses ditolak. Peran akun Anda tidak memiliki izin untuk endpoint ini.',
                ]);
        }

        // Simpan identitas user agar controller & RlsContextService dapat meneruskannya ke PostgreSQL
        RlsContextService::setAuthUser($user);

        return null;
    }

    /**
     * Membersihkan konteks autentikasi setelah respons selesai dibentuk.
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        RlsContextService::setAuthUser(null);
    }

    /**
     * Mengambil role dan status aktif aktual dari database.
     *
     * @return array<string, mixed>|null
     */
    private function fetchActualUserRole(int $userId): ?array
    {
        try {
            $db = Database::connect('default');

            return $db->query(
                'SELECT role, is_active FROM anitrack.app_user WHERE user_id = ? LIMIT 1',
                [$userId]
            )->getRowArray();
        } catch (Throwable $e) {
            log_message('error', '[JwtFilter::fetchActualUserRole] ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Memastikan request benar-benar GET/HEAD murni tanpa header atau parameter method-override.
     */
    private function isStrictlyReadOnlyRequest(RequestInterface $request, string $method): bool
    {
        if (! in_array($method, self::READ_ONLY_METHODS, true)) {
            return false;
        }

        $overrideHeaders = [
            'X-HTTP-Method-Override',
            'X-Method-Override',
            'X-HTTP-Method',
        ];
        foreach ($overrideHeaders as $headerName) {
            $override = strtoupper(trim($request->getHeaderLine($headerName)));
            if ($override !== '' && ! in_array($override, self::READ_ONLY_METHODS, true)) {
                return false;
            }
        }

        if (method_exists($request, 'getGet')) {
            $queryMethod = strtoupper(trim((string) ($request->getGet('_method') ?? '')));
            if ($queryMethod !== '' && ! in_array($queryMethod, self::READ_ONLY_METHODS, true)) {
                return false;
            }
        }

        return true;
    }
}
