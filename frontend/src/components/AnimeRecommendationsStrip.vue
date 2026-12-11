<script setup>
import { RouterLink } from 'vue-router';
import { Sparkles, Star } from 'lucide-vue-next';
import { POSTER_FALLBACK_SVG, onPosterError } from '@/utils/formatters';

defineProps({
  recommendations: {
    type: Array,
    default: () => [],
  },
  variant: {
    type: String,
    default: 'full', // 'full' | 'sidebar'
  },
});
</script>

<template>
  <section
    v-if="recommendations.length > 0"
    v-reveal
    :class="
      variant === 'sidebar'
        ? 'space-y-4 border-t border-white/10 pt-6'
        : 'mt-12 border-t border-white/10 pt-10'
    "
  >
    <div :class="variant === 'sidebar' ? 'space-y-0.5' : 'mb-6 flex flex-wrap items-end justify-between gap-2'">
      <div>
        <p class="inline-flex items-center gap-1.5 font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
          <Sparkles class="h-3.5 w-3.5" :stroke-width="2" />
          Pilihan Serupa
        </p>
        <h2
          class="mt-1 font-display font-bold text-ink-heading"
          :class="variant === 'sidebar' ? 'text-lg' : 'text-2xl'"
        >
          Rekomendasi Anime untuk Anda
        </h2>
        <p class="mt-0.5 text-xs text-ink-muted">
          Dipilih otomatis dari katalog AniCine berdasarkan kesamaan genre dan studio produksi.
        </p>
      </div>
    </div>

    <div
      class="grid"
      :class="
        variant === 'sidebar'
          ? 'grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-2'
          : 'grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6'
      "
    >
      <RouterLink
        v-for="rec in recommendations"
        :key="rec.anime_id"
        :to="`/anime/${rec.anime_id}`"
        class="group flex h-full flex-col justify-between overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated transition-all duration-200 hover:-translate-y-0.5 hover:border-crimson/50 hover:shadow-md"
      >
        <div>
          <div class="relative aspect-[2/3] overflow-hidden bg-charcoal">
            <img
              :src="rec.image_url || POSTER_FALLBACK_SVG"
              :alt="`Poster ${rec.title}`"
              loading="lazy"
              class="h-full w-full object-cover transition-transform duration-500 ease-out group-hover:scale-105"
              @error="onPosterError"
            />
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent" />

            <div class="absolute bottom-2 left-2.5 right-2.5 flex items-center justify-between text-xs tabular-nums">
              <span class="inline-flex items-center gap-1 rounded bg-black/70 px-1.5 py-0.5 font-bold text-amber-400">
                <Star class="h-3 w-3 fill-amber-400 text-amber-400" :stroke-width="1.75" />
                {{ rec.score ? Number(rec.score).toFixed(2) : '–' }}
              </span>
              <span class="rounded bg-black/70 px-1.5 py-0.5 font-mono text-[10px] text-stone-200">
                {{ rec.type_name || 'Anime' }}
              </span>
            </div>
          </div>

          <div class="p-3">
            <h3 class="line-clamp-2 font-display text-sm font-bold leading-snug text-ink-heading transition-colors group-hover:text-crimson">
              {{ rec.title }}
            </h3>
            <p class="mt-1 text-[11px] text-ink-muted tabular-nums">
              {{ rec.premiered_year || '-' }}
              <span v-if="rec.episodes > 0">· {{ rec.episodes }} eps</span>
            </p>
          </div>
        </div>
      </RouterLink>
    </div>
  </section>
</template>
