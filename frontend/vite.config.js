import { defineConfig, loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath, URL } from 'node:url';

/**
 * Menyusun HTTP Security Headers untuk server Vite (development & production preview).
 * Kebijakan CSP disesuaikan agar tetap mengizinkan API AniCine, Google Fonts,
 * poster HTTPS/blob/data-URI, serta embed trailer resmi YouTube tanpa celah script inline.
 *
 * @param {string} apiOrigin Origin backend REST API (contoh: https://api-anicine.vulnera.web.id)
 * @param {{ isDev: boolean }} options Penanda mode development (mengizinkan WebSocket HMR)
 * @returns {Record<string, string>} Daftar header keamanan HTTP
 */
function buildSecurityHeaders(apiOrigin, { isDev = false } = {}) {
  const connectSources = ["'self'", apiOrigin, 'https://cloudflareinsights.com'];
  const imgSources = ["'self'", 'data:', 'blob:', 'https:'];

  if (apiOrigin.startsWith('http://')) {
    imgSources.push(apiOrigin);
  }

  if (isDev) {
    connectSources.push('ws:', 'wss:', 'http://localhost:8083', 'http://127.0.0.1:8083');
    imgSources.push('http://localhost:8083', 'http://127.0.0.1:8083');
  }

  const uniqueConnect = [...new Set(connectSources)].join(' ');
  const uniqueImg = [...new Set(imgSources)].join(' ');

  const contentSecurityPolicy = [
    "default-src 'self'",
    "script-src 'self' https://static.cloudflareinsights.com",
    "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
    "font-src 'self' https://fonts.gstatic.com data:",
    `img-src ${uniqueImg}`,
    "media-src 'self' https: blob:",
    `connect-src ${uniqueConnect}`,
    "frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com",
    "object-src 'none'",
    "base-uri 'self'",
    "form-action 'self'",
    "frame-ancestors 'self'",
  ].join('; ');

  return {
    'Strict-Transport-Security': 'max-age=31536000; includeSubDomains',
    'Content-Security-Policy': contentSecurityPolicy,
    'X-Frame-Options': 'SAMEORIGIN',
    'X-Content-Type-Options': 'nosniff',
    'Referrer-Policy': 'strict-origin-when-cross-origin',
    'Permissions-Policy': 'camera=(), geolocation=(), magnetometer=(), microphone=(), payment=(), usb=()',
  };
}

/**
 * Konfigurasi Vite untuk AniCine v2.1 Frontend SPA (Port 8084 — Lokal & VM Azure).
 */
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '');
  const rawApiBaseUrl = env.VITE_API_BASE_URL || 'http://localhost:8083/api/v1';

  let apiOrigin = 'http://localhost:8083';
  try {
    apiOrigin = new URL(rawApiBaseUrl).origin;
  } catch {
    apiOrigin = 'http://localhost:8083';
  }

  return {
    plugins: [vue()],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
      },
    },
    build: {
      target: 'es2020',
      cssCodeSplit: true,
      rollupOptions: {
        output: {
          manualChunks: {
            'vue-vendor': ['vue', 'vue-router', 'pinia'],
            icons: ['lucide-vue-next'],
          },
        },
      },
    },
    server: {
      host: '0.0.0.0',
      port: 8084,
      strictPort: true,
      allowedHosts: ['anicine.vulnera.web.id', '.vulnera.web.id'],
      headers: buildSecurityHeaders(apiOrigin, { isDev: true }),
    },
    preview: {
      host: '0.0.0.0',
      port: 8084,
      strictPort: true,
      allowedHosts: ['anicine.vulnera.web.id', '.vulnera.web.id'],
      headers: buildSecurityHeaders(apiOrigin, { isDev: false }),
    },
  };
});
