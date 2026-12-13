import { createApp, watchEffect } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import { setUnauthorizedHandler } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import './assets/main.css';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
app.use(router);

/**
 * Satu shared IntersectionObserver global untuk direktif `v-reveal`.
 * Jauh lebih ringan daripada membuat observer baru per elemen dan otomatis
 * berhenti memantau (`unobserve`) segera setelah elemen muncul.
 */
let sharedRevealObserver = null;

function getSharedRevealObserver() {
  if (sharedRevealObserver || typeof IntersectionObserver === 'undefined') {
    return sharedRevealObserver;
  }

  sharedRevealObserver = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting) {
          entry.target.classList.add('reveal-visible');
          sharedRevealObserver.unobserve(entry.target);
        }
      }
    },
    { threshold: 0.04, rootMargin: '0px 0px -36px 0px' }
  );

  return sharedRevealObserver;
}

/**
 * Direktif global `v-reveal` untuk animasi kemunculan konten saat di-scroll ke viewport.
 * Murni GPU (`opacity` + `transform`), tanpa library tambahan, dan mematuhi `prefers-reduced-motion`.
 */
app.directive('reveal', {
  mounted(el, binding) {
    el.classList.add('reveal-item');
    const delay = typeof binding.value === 'number' ? Math.min(320, Math.max(0, binding.value)) : 0;
    if (delay > 0) {
      el.style.transitionDelay = `${delay}ms`;
    }

    const prefersReduced =
      typeof window !== 'undefined' &&
      window.matchMedia &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const observer = getSharedRevealObserver();
    if (prefersReduced || !observer) {
      el.classList.add('reveal-visible');
      return;
    }

    observer.observe(el);
  },
  beforeUnmount(el) {
    sharedRevealObserver?.unobserve(el);
  },
});

// Sinkronisasi sesi bila token JWT kedaluwarsa (401 dari server)
const auth = useAuthStore(pinia);
const toast = useToastStore(pinia);

let lastTesterToastAt = 0;

/**
 * Direktif global `v-tester-lock` untuk menonaktifkan aksi tulis bagi akun Admin Tester (read-only).
 * Saat di-hover menampilkan tooltip singkat "Anda hanya tester", dan saat diklik menampilkan notifikasi.
 */
app.directive('tester-lock', {
  mounted(el, binding) {
    const tipText = typeof binding.value === 'string' && binding.value.trim()
      ? binding.value.trim()
      : 'Anda hanya tester';

    const onBlockedAction = (event) => {
      if (!auth.isTester) return;
      event.preventDefault();
      event.stopImmediatePropagation();

      const now = Date.now();
      if (now - lastTesterToastAt > 1200) {
        lastTesterToastAt = now;
        toast.info('Anda hanya tester — fitur tambah, ubah, dan hapus dinonaktifkan.');
      }
    };

    const stopWatch = watchEffect(() => {
      if (auth.isTester) {
        el.classList.add('tester-locked');
        el.setAttribute('data-tester-tip', tipText);
        el.setAttribute('title', `${tipText} (hanya baca)`);
        el.setAttribute('aria-disabled', 'true');
      } else {
        el.classList.remove('tester-locked');
        el.removeAttribute('data-tester-tip');
        if (el.getAttribute('title') === `${tipText} (hanya baca)`) {
          el.removeAttribute('title');
        }
        el.removeAttribute('aria-disabled');
      }
    });

    el.addEventListener('click', onBlockedAction, true);
    el._testerCleanup = () => {
      stopWatch();
      el.removeEventListener('click', onBlockedAction, true);
    };
  },
  beforeUnmount(el) {
    el._testerCleanup?.();
  },
});
setUnauthorizedHandler(() => {
  auth.logout();
  if (router.currentRoute.value.meta?.requiresAuth) {
    router.push({ name: 'login', query: { redirect: router.currentRoute.value.fullPath } });
  }
});

// Segarkan profil pengguna (avatar, XP, gelar) di latar belakang bila sesi masih aktif
if (auth.isAuthenticated) {
  auth.refreshProfile();
}

app.mount('#app');
