<script setup>
import { watch, onMounted, onBeforeUnmount, nextTick, ref } from 'vue';
import { Trash2, AlertTriangle, Info, X } from 'lucide-vue-next';
import { useConfirmStore } from '@/stores/confirm';

const confirmStore = useConfirmStore();
const confirmButtonRef = ref(null);

function handleKeydown(event) {
  if (!confirmStore.isOpen) return;
  if (event.key === 'Escape') {
    event.preventDefault();
    confirmStore.cancel();
  }
}

watch(
  () => confirmStore.isOpen,
  async (open) => {
    if (open) {
      await nextTick();
      confirmButtonRef.value?.focus();
    }
  }
);

onMounted(() => {
  document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <Teleport to="body">
    <Transition name="modal-fade">
      <div
        v-if="confirmStore.isOpen"
        class="fixed inset-0 z-[60] flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
        role="alertdialog"
        aria-modal="true"
        :aria-label="confirmStore.title"
        @click.self="confirmStore.cancel()"
      >
        <div
          class="w-full max-w-md overflow-hidden rounded-2xl border border-white/15 bg-charcoal-elevated shadow-[0_24px_60px_rgba(0,0,0,0.75)]"
        >
          <div class="p-6">
            <div class="flex items-start gap-4">
              <!-- Ikon Status Konfirmasi -->
              <div
                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border"
                :class="{
                  'border-crimson/30 bg-crimson/15 text-rose-400': confirmStore.variant === 'danger',
                  'border-ambercine/30 bg-ambercine/15 text-amber-400': confirmStore.variant === 'warning',
                  'border-white/15 bg-white/5 text-stone-200': confirmStore.variant === 'info',
                }"
              >
                <Trash2
                  v-if="confirmStore.variant === 'danger'"
                  class="h-5 w-5"
                  :stroke-width="1.75"
                />
                <AlertTriangle
                  v-else-if="confirmStore.variant === 'warning'"
                  class="h-5 w-5"
                  :stroke-width="1.75"
                />
                <Info v-else class="h-5 w-5" :stroke-width="1.75" />
              </div>

              <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-2">
                  <h3 class="font-display text-lg font-bold leading-snug text-white">
                    {{ confirmStore.title }}
                  </h3>
                  <button
                    type="button"
                    class="-mr-1 -mt-1 rounded-lg p-1 text-stone-400 transition-colors hover:bg-white/10 hover:text-white"
                    aria-label="Tutup dialog"
                    @click="confirmStore.cancel()"
                  >
                    <X class="h-4 w-4" :stroke-width="1.75" />
                  </button>
                </div>

                <p class="mt-2 text-sm leading-relaxed text-stone-300">
                  {{ confirmStore.message }}
                </p>
              </div>
            </div>
          </div>

          <!-- Baris Aksi Bawah -->
          <div class="flex items-center justify-end gap-2.5 border-t border-white/10 bg-charcoal/70 px-6 py-3.5">
            <button
              type="button"
              class="btn-secondary !py-2 text-xs sm:text-sm"
              @click="confirmStore.cancel()"
            >
              {{ confirmStore.cancelText }}
            </button>
            <button
              ref="confirmButtonRef"
              type="button"
              class="!py-2 text-xs sm:text-sm"
              :class="
                confirmStore.variant === 'warning'
                  ? 'inline-flex items-center justify-center gap-2 rounded-lg bg-ambercine px-4 font-semibold text-charcoal transition-colors hover:bg-amber-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ambercine focus-visible:ring-offset-2 focus-visible:ring-offset-charcoal'
                  : 'btn-primary'
              "
              @click="confirmStore.confirm()"
            >
              {{ confirmStore.confirmText }}
            </button>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
