import { ref } from 'vue';
import { defineStore } from 'pinia';

/**
 * Store global dialog konfirmasi bergaya AniCine
 * Menggantikan `window.confirm()` bawaan browser agar tampilan selaras dengan tema web.
 */
export const useConfirmStore = defineStore('confirm', () => {
  const isOpen = ref(false);
  const title = ref('Konfirmasi Tindakan');
  const message = ref('');
  const confirmText = ref('Ya, Lanjutkan');
  const cancelText = ref('Batal');
  const variant = ref('danger'); // 'danger' | 'warning' | 'info'

  let pendingResolver = null;

  /**
   * Membuka dialog konfirmasi dan mengembalikan Promise<boolean>.
   *
   * @param {string | { title?: string, message: string, confirmText?: string, cancelText?: string, variant?: 'danger'|'warning'|'info' }} options
   * @returns {Promise<boolean>}
   */
  function ask(options) {
    // Jika masih ada dialog sebelumnya yang menggantung, batalkan dengan aman
    if (pendingResolver) {
      pendingResolver(false);
      pendingResolver = null;
    }

    if (typeof options === 'string') {
      title.value = 'Konfirmasi Tindakan';
      message.value = options;
      confirmText.value = 'Ya, Lanjutkan';
      cancelText.value = 'Batal';
      variant.value = 'danger';
    } else {
      title.value = options?.title || 'Konfirmasi Tindakan';
      message.value = options?.message || '';
      confirmText.value = options?.confirmText || 'Ya, Lanjutkan';
      cancelText.value = options?.cancelText || 'Batal';
      variant.value = options?.variant || 'danger';
    }

    isOpen.value = true;

    return new Promise((resolve) => {
      pendingResolver = resolve;
    });
  }

  function confirm() {
    isOpen.value = false;
    if (pendingResolver) {
      const resolve = pendingResolver;
      pendingResolver = null;
      resolve(true);
    }
  }

  function cancel() {
    isOpen.value = false;
    if (pendingResolver) {
      const resolve = pendingResolver;
      pendingResolver = null;
      resolve(false);
    }
  }

  return {
    isOpen,
    title,
    message,
    confirmText,
    cancelText,
    variant,
    ask,
    confirm,
    cancel,
  };
});
