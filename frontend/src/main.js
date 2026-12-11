import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import { setUnauthorizedHandler } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import './assets/main.css';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
app.use(router);

/**
 * Direktif global `v-reveal` untuk animasi kemunculan blok halaman saat masuk viewport.
 * Ringan (tanpa library tambahan) dan otomatis mematuhi `prefers-reduced-motion`.
 */
app.directive('reveal', {
  mounted(el, binding) {
    el.classList.add('reveal-item');
    const delay = typeof binding.value === 'number' ? binding.value : 0;
    if (delay > 0) {
      el.style.transitionDelay = `${delay}ms`;
    }

    const prefersReduced =
      typeof window !== 'undefined' &&
      window.matchMedia &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (prefersReduced || typeof IntersectionObserver === 'undefined') {
      el.classList.add('reveal-visible');
      return;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            el.classList.add('reveal-visible');
            observer.unobserve(el);
          }
        });
      },
      { threshold: 0.05, rootMargin: '0px 0px -20px 0px' }
    );

    el._revealObserver = observer;
    observer.observe(el);
  },
  beforeUnmount(el) {
    el._revealObserver?.disconnect();
  },
});

// Sinkronisasi sesi bila token JWT kedaluwarsa (401 dari server)
const auth = useAuthStore(pinia);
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
