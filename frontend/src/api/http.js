/**
 * HTTP Client AniCine v2.2 berbasis Fetch API.
 * - Otomatis menyisipkan Bearer JWT dari localStorage dan menormalisasi respons error API.
 * - Dilengkapi cache memori jangka pendek (default 45 detik) & deduplikasi request GET publik
 *   agar perpindahan antar halaman SPA terasa instan tanpa membebani server backend.
 * - Otomatis membersihkan cache saat terjadi mutasi (POST/PUT/PATCH/DELETE) atau perubahan sesi.
 */
const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8083/api/v1').replace(/\/+$/, '');
const API_ORIGIN = API_BASE_URL.replace(/\/api\/v1$/, '');
const TOKEN_STORAGE_KEY = 'anicine_access_token';

/** Prefix endpoint privat/admin yang tidak pernah di-cache di memori browser */
const NO_CACHE_PREFIXES = ['/auth/', '/watchlist', '/reviews/me', '/admin/', '/backups'];
const DEFAULT_GET_CACHE_TTL_MS = 45_000;
const MAX_CACHE_ENTRIES = 80;

const responseCache = new Map();
const inflightRequests = new Map();

export class ApiError extends Error {
  constructor(message, status = 500, errors = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }
}

let unauthorizedHandler = null;

/**
 * Mendaftarkan handler global ketika server mengembalikan 401 Unauthorized.
 */
export function setUnauthorizedHandler(callback) {
  unauthorizedHandler = callback;
}

/**
 * Menghapus seluruh cache GET di memori browser (dipanggil otomatis setelah mutasi data).
 */
export function clearApiCache() {
  responseCache.clear();
}

function isCacheableGetPath(path) {
  return !NO_CACHE_PREFIXES.some((prefix) => path.startsWith(prefix));
}

function writeCacheEntry(key, value, ttlMs) {
  if (responseCache.size >= MAX_CACHE_ENTRIES) {
    const oldestKey = responseCache.keys().next().value;
    if (oldestKey !== undefined) {
      responseCache.delete(oldestKey);
    }
  }
  responseCache.set(key, {
    value,
    expiresAt: Date.now() + ttlMs,
  });
}

/**
 * Menjalankan request HTTP ke Backend REST API v1 AniCine.
 *
 * @param {string} path - Endpoint relatif terhadap /api/v1 (contoh: '/anime?page=1')
 * @param {object} options - Opsi method, body, headers, skipAuthRedirect, cacheTtlMs, forceRefresh
 */
export async function apiRequest(path, options = {}) {
  const {
    method = 'GET',
    body = null,
    headers = {},
    skipAuthRedirect = false,
    cacheTtlMs = DEFAULT_GET_CACHE_TTL_MS,
    forceRefresh = false,
  } = options;

  const upperMethod = String(method).toUpperCase();
  const isMutation = upperMethod !== 'GET' && upperMethod !== 'HEAD';
  const token = localStorage.getItem(TOKEN_STORAGE_KEY);

  // Pengaman lapis frontend: blokir semua request tulis bila sesi aktif adalah Admin Tester (hanya baca)
  if (isMutation && !path.startsWith('/auth/login') && !path.startsWith('/auth/register')) {
    try {
      const rawUser = localStorage.getItem('anicine_auth_user');
      const parsedUser = rawUser ? JSON.parse(rawUser) : null;
      if (parsedUser && (parsedUser.role === 'admin_tester' || parsedUser.is_readonly)) {
        throw new ApiError(
          'Anda hanya tester (hanya baca). Aksi menambah, mengubah, atau menghapus data dinonaktifkan.',
          403
        );
      }
    } catch (err) {
      if (err instanceof ApiError) {
        throw err;
      }
    }
  }
  const canUseCache =
    upperMethod === 'GET' &&
    !forceRefresh &&
    cacheTtlMs > 0 &&
    isCacheableGetPath(path);
  const cacheKey = `${token ? 'auth' : 'pub'}:${path}`;

  if (canUseCache) {
    const cached = responseCache.get(cacheKey);
    if (cached && cached.expiresAt > Date.now()) {
      return cached.value;
    }
    if (cached) {
      responseCache.delete(cacheKey);
    }

    // Gabungkan permintaan GET identik yang sedang berjalan secara bersamaan
    if (inflightRequests.has(cacheKey)) {
      return inflightRequests.get(cacheKey);
    }
  }

  const requestHeaders = {
    Accept: 'application/json',
    ...headers,
  };

  if (token) {
    requestHeaders.Authorization = `Bearer ${token}`;
  }

  let serializedBody;
  if (body !== null && body !== undefined) {
    if (body instanceof FormData) {
      serializedBody = body;
    } else {
      requestHeaders['Content-Type'] = 'application/json';
      serializedBody = JSON.stringify(body);
    }
  }

  const executeFetch = async () => {
    let response;
    try {
      response = await fetch(`${API_BASE_URL}${path}`, {
        method: upperMethod,
        headers: requestHeaders,
        body: serializedBody,
      });
    } catch (networkError) {
      throw new ApiError(
        'Tidak dapat terhubung ke layanan AniCine. Silakan periksa koneksi Anda dan coba lagi.',
        0
      );
    }

    let json = null;
    try {
      json = await response.json();
    } catch (parseError) {
      json = null;
    }

    if (!response.ok) {
      const message = json?.message || 'Terjadi kendala saat memuat data. Silakan coba beberapa saat lagi.';
      const fieldErrors = json?.errors || null;

      if (response.status === 401 && !skipAuthRedirect && typeof unauthorizedHandler === 'function') {
        clearApiCache();
        unauthorizedHandler();
      }

      throw new ApiError(message, response.status, fieldErrors);
    }

    if (isMutation) {
      clearApiCache();
    } else if (canUseCache) {
      writeCacheEntry(cacheKey, json, cacheTtlMs);
    }

    return json;
  };

  if (canUseCache) {
    const promise = executeFetch().finally(() => {
      inflightRequests.delete(cacheKey);
    });
    inflightRequests.set(cacheKey, promise);
    return promise;
  }

  return executeFetch();
}

export const http = {
  get: (path, options = {}) => apiRequest(path, { ...options, method: 'GET' }),
  post: (path, body = null, options = {}) => apiRequest(path, { ...options, method: 'POST', body }),
  postForm: (path, formData, options = {}) => apiRequest(path, { ...options, method: 'POST', body: formData }),
  put: (path, body = null, options = {}) => apiRequest(path, { ...options, method: 'PUT', body }),
  patch: (path, body = null, options = {}) => apiRequest(path, { ...options, method: 'PATCH', body }),
  delete: (path, options = {}) => apiRequest(path, { ...options, method: 'DELETE' }),
};

export { API_BASE_URL, API_ORIGIN, TOKEN_STORAGE_KEY };
