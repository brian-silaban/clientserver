<script setup>
import { Users } from 'lucide-vue-next';
import { POSTER_FALLBACK_SVG, onPosterError } from '@/utils/formatters';

defineProps({
  characters: {
    type: Array,
    default: () => [],
  },
});

function formatRole(role) {
  return role === 'MAIN' ? 'Utama' : 'Pendukung';
}
</script>

<template>
  <section class="ticket-card p-5 sm:p-6">
    <div class="mb-4 flex items-center gap-2 border-b border-white/10 pb-3.5">
      <Users class="h-4 w-4 text-crimson" :stroke-width="1.75" />
      <h2 class="font-display text-lg font-bold text-ink-heading">
        Karakter &amp; Pengisi Suara
      </h2>
    </div>

    <div
      v-if="characters.length === 0"
      class="rounded-xl border border-dashed border-white/15 bg-subtle/40 p-8 text-center text-sm text-ink-muted"
    >
      Data karakter dan pengisi suara untuk anime ini belum tersedia.
    </div>

    <!-- Grid 2 Kolom Pasangan Karakter (Kiri) <-> Pengisi Suara / Seiyuu (Kanan) -->
    <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <div
        v-for="item in characters"
        :key="item.character_id"
        class="flex items-center justify-between gap-3 rounded-xl border border-white/10 bg-paper/60 p-2.5 transition-colors hover:border-white/15 hover:bg-white/10"
      >
        <!-- Karakter -->
        <div class="flex min-w-0 items-center gap-2.5">
          <img
            :src="item.character_image_url || POSTER_FALLBACK_SVG"
            :alt="item.character_name"
            loading="lazy"
            class="h-14 w-11 shrink-0 rounded-lg object-cover bg-charcoal"
            @error="onPosterError"
          />
          <div class="min-w-0">
            <p class="truncate text-xs font-bold text-ink-heading" :title="item.character_name">
              {{ item.character_name }}
            </p>
            <span
              class="mt-1 inline-block rounded px-1.5 py-0.5 text-[10px] font-semibold"
              :class="
                item.role === 'MAIN'
                  ? 'bg-crimson-soft text-crimson'
                  : 'bg-subtle text-ink-muted'
              "
            >
              {{ formatRole(item.role) }}
            </span>
          </div>
        </div>

        <!-- Pengisi Suara (Seiyuu) -->
        <div v-if="item.va_name" class="flex min-w-0 items-center gap-2.5 text-right">
          <div class="min-w-0">
            <p class="truncate text-xs font-semibold text-ink-heading" :title="item.va_name">
              {{ item.va_name }}
            </p>
            <p class="mt-0.5 text-[10px] text-ink-muted">
              {{ item.va_language || 'Jepang' }}
            </p>
          </div>
          <img
            :src="item.va_image_url || POSTER_FALLBACK_SVG"
            :alt="item.va_name"
            loading="lazy"
            class="h-14 w-11 shrink-0 rounded-lg object-cover bg-charcoal"
            @error="onPosterError"
          />
        </div>
        <div v-else class="shrink-0 text-right text-[11px] text-ink-muted">
          –
        </div>
      </div>
    </div>
  </section>
</template>
