import { defineStore } from 'pinia';
import { ref } from 'vue';

/**
 * Pinia Store Notifikasi Toast global (termasuk notifikasi selamat datang saat login).
 */
export const useToastStore = defineStore('toast', () => {
  const items = ref([]);
  let nextId = 1;

  function show(message, type = 'info', durationMs = 4000, title = '') {
    const id = nextId++;
    items.value.push({ id, title, message, type });

    if (durationMs > 0) {
      setTimeout(() => dismiss(id), durationMs);
    }
  }

  function success(message, title = '') {
    show(message, 'success', 4200, title);
  }

  function welcome(title, message = 'Senang melihat Anda kembali di AniCine.') {
    show(message, 'welcome', 5200, title);
  }

  function error(message, title = '') {
    show(message, 'error', 5500, title);
  }

  function info(message, title = '') {
    show(message, 'info', 4000, title);
  }

  function dismiss(id) {
    items.value = items.value.filter((item) => item.id !== id);
  }

  return { items, show, success, welcome, error, info, dismiss };
});
