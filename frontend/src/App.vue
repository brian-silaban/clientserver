<script setup>
import { RouterView } from 'vue-router';
import { CheckCircle2, AlertCircle, Info, Sparkles, X } from 'lucide-vue-next';
import { useToastStore } from '@/stores/toast';
import ConfirmDialog from '@/components/ConfirmDialog.vue';

const toast = useToastStore();
</script>

<template>
  <RouterView />
  <ConfirmDialog />

  <!-- Wadah Notifikasi Toast Global -->
  <div
    aria-live="polite"
    class="pointer-events-none fixed right-4 top-20 z-50 flex w-full max-w-sm flex-col gap-2.5 pl-4 sm:pl-0"
  >
    <TransitionGroup name="toast-slide">
      <div
        v-for="item in toast.items"
        :key="item.id"
        class="pointer-events-auto flex items-start gap-3 rounded-xl border px-4 py-3.5 text-sm shadow-2xl shadow-black/50"
        :class="{
          'border-crimson/50 bg-charcoal-elevated text-ink-heading': item.type === 'welcome',
          'border-emerald-500/35 bg-charcoal-elevated text-ink-heading': item.type === 'success',
          'border-crimson/40 bg-charcoal-elevated text-ink-heading': item.type === 'error',
          'border-white/15 bg-charcoal-elevated text-ink-heading': item.type === 'info',
        }"
      >
        <Sparkles
          v-if="item.type === 'welcome'"
          class="mt-0.5 h-4 w-4 shrink-0 text-ambercine"
          :stroke-width="1.85"
        />
        <CheckCircle2
          v-else-if="item.type === 'success'"
          class="mt-0.5 h-4 w-4 shrink-0 text-emeraldok"
          :stroke-width="1.75"
        />
        <AlertCircle
          v-else-if="item.type === 'error'"
          class="mt-0.5 h-4 w-4 shrink-0 text-crimson"
          :stroke-width="1.75"
        />
        <Info v-else class="mt-0.5 h-4 w-4 shrink-0 text-ambercine" :stroke-width="1.75" />

        <div class="min-w-0 flex-1">
          <p v-if="item.title" class="font-display text-sm font-bold leading-snug text-white">
            {{ item.title }}
          </p>
          <p
            class="leading-snug"
            :class="item.title ? 'mt-0.5 text-xs text-ink-muted' : 'text-ink-heading'"
          >
            {{ item.message }}
          </p>
        </div>

        <button
          type="button"
          class="rounded p-0.5 text-ink-muted hover:bg-subtle hover:text-ink-heading"
          aria-label="Tutup notifikasi"
          @click="toast.dismiss(item.id)"
        >
          <X class="h-4 w-4" :stroke-width="1.75" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.toast-slide-enter-active {
  transition: opacity 220ms ease-out, transform 220ms cubic-bezier(0.22, 1, 0.36, 1);
}
.toast-slide-leave-active {
  transition: opacity 160ms ease-in, transform 160ms ease-in;
}
.toast-slide-enter-from {
  opacity: 0;
  transform: translateX(18px);
}
.toast-slide-leave-to {
  opacity: 0;
  transform: translateX(18px);
}
</style>
