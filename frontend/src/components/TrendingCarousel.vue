<script setup>
import { ref } from 'vue';
import { RouterLink } from 'vue-router';
import { ChevronLeft, ChevronRight, Star, MessageSquare, Play } from 'lucide-vue-next';
import { POSTER_FALLBACK_SVG, onPosterError } from '@/utils/formatters';

defineProps({
  items: {
    type: Array,
    default: () => [],
  },
  activeType: {
    type: String,
    default: 'all',
  },
  loading: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['change-type']);
const railRef = ref(null);

const filterTabs = [
  { key: 'all', label: 'Semua' },
  { key: 'movie', label: 'Film' },
  { key: 'tv', label: 'Serial TV' },
];

function scrollRail(direction) {
  if (!railRef.value) return;
  const amount = Math.max(320, Math.round(railRef.value.clientWidth * 0.75));
  railRef.value.scrollBy({
    left: direction === 'next' ? amount : -amount,
    behavior: 'smooth',
  });
}

function getTopBadge(item) {
  if (item.type_name === 'Movie') return 'Film';
  if (item.episodes && Number(item.episodes) > 0) return `${item.episodes} Eps`;
  return item.type_name || 'TV';
}
</script>

<template>
  <section class="bg-charcoal py-10 text-stone-100 sm:py-12">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
      <!-- Header Seksi + Pil Filter Segmen (Semua | Film | Serial TV) -->
      <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 class="font-display text-2xl font-bold tracking-tight text-white sm:text-3xl">
            Anime Trending
          </h2>
          <p class="mt-0.5 text-xs text-stone-400">
            Peringkat terpopuler pilihan penonton di katalog AniCine.
          </p>
        </div>

        <div class="inline-flex items-center rounded-full border border-white/10 bg-white/5 p-1 text-xs font-semibold">
          <button
            v-for="tab in filterTabs"
            :key="tab.key"
            type="button"
            class="rounded-full px-4 py-1.5 transition-colors"
            :class="
              activeType === tab.key
                ? 'bg-white/15 text-white shadow-sm'
                : 'text-stone-400 hover:text-stone-100'
            "
            @click="emit('change-type', tab.key)"
          >
            {{ tab.label }}
          </button>
        </div>
      </div>

      <!-- Loading Skeleton -->
      <div v-if="loading" class="flex gap-4 overflow-hidden">
        <div
          v-for="n in 6"
          :key="n"
          class="aspect-[2/3] w-[160px] shrink-0 animate-pulse rounded-xl bg-charcoal-elevated sm:w-[180px]"
        />
      </div>

      <!-- Rail Carousel Horizontal -->
      <div v-else class="group/rail relative">
        <button
          type="button"
          class="absolute -left-3 top-[42%] z-20 hidden h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-white/15 bg-charcoal/90 text-white shadow-xl backdrop-blur-md transition-opacity hover:border-crimson hover:bg-crimson md:inline-flex"
          aria-label="Geser ke kiri"
          @click="scrollRail('prev')"
        >
          <ChevronLeft class="h-5 w-5" :stroke-width="2" />
        </button>

        <div
          ref="railRef"
          class="no-scrollbar flex snap-x snap-mandatory gap-4 overflow-x-auto pb-2"
        >
          <RouterLink
            v-for="item in items"
            :key="item.anime_id"
            :to="`/anime/${item.anime_id}`"
            class="group w-[158px] shrink-0 snap-start focus-visible:outline-none sm:w-[182px]"
          >
            <div class="relative aspect-[2/3] overflow-hidden rounded-xl border border-white/10 bg-charcoal-elevated transition-all duration-300 group-hover:border-crimson/70">
              <img
                :src="item.image_url || POSTER_FALLBACK_SVG"
                :alt="`Poster ${item.title}`"
                loading="lazy"
                class="h-full w-full object-cover transition-transform duration-500 ease-out group-hover:scale-105"
                @error="onPosterError"
              />

              <!-- Scrim Gelap Atas & Bawah -->
              <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/55 via-transparent to-black/90" />

              <!-- Nomor Peringkat Besar Kiri Atas -->
              <span
                class="absolute left-2.5 top-1.5 font-display text-2xl font-bold leading-none text-white drop-shadow-[0_2px_6px_rgba(0,0,0,0.95)] tabular-nums sm:text-3xl"
              >
                {{ item.rank }}
              </span>

              <!-- Pill Tipe / Episode Kanan Atas -->
              <span class="absolute right-2 top-2 rounded-md bg-black/75 px-2 py-0.5 font-mono text-[10px] font-semibold text-stone-100 backdrop-blur-sm">
                {{ getTopBadge(item) }}
              </span>

              <!-- Skor Bintang & Ulasan / Trailer di Bawah Poster -->
              <div class="absolute bottom-2 left-2.5 right-2.5 flex items-center justify-between text-xs tabular-nums">
                <span class="inline-flex items-center gap-1 font-bold text-amber-400">
                  <Star class="h-3.5 w-3.5 fill-amber-400 text-amber-400" :stroke-width="1.75" />
                  {{ item.score ? Number(item.score).toFixed(1) : '–' }}
                </span>

                <span
                  v-if="item.community_review_count > 0"
                  class="inline-flex items-center gap-1 rounded bg-black/65 px-1.5 py-0.5 text-[11px] font-medium text-stone-200"
                >
                  <MessageSquare class="h-3 w-3 text-stone-300" :stroke-width="1.75" />
                  {{ item.community_review_count }}
                </span>
                <span
                  v-else-if="item.trailer_youtube_id"
                  class="inline-flex items-center gap-0.5 rounded bg-black/65 px-1.5 py-0.5 text-[10px] font-medium text-stone-200"
                >
                  <Play class="h-2.5 w-2.5 fill-stone-200" />
                  PV
                </span>
              </div>
            </div>

            <!-- Judul & Tahun di Bawah Kartu -->
            <h3 class="mt-2.5 line-clamp-1 text-sm font-semibold text-stone-100 transition-colors group-hover:text-rose-400">
              {{ item.title }}
              <span v-if="item.premiered_year" class="font-normal text-stone-400 tabular-nums">
                ({{ item.premiered_year }})
              </span>
            </h3>
          </RouterLink>
        </div>

        <button
          type="button"
          class="absolute -right-3 top-[42%] z-20 hidden h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-white/15 bg-charcoal/90 text-white shadow-xl backdrop-blur-md transition-opacity hover:border-crimson hover:bg-crimson md:inline-flex"
          aria-label="Geser ke kanan"
          @click="scrollRail('next')"
        >
          <ChevronRight class="h-5 w-5" :stroke-width="2" />
        </button>
      </div>
    </div>
  </section>
</template>

<style scoped>
.no-scrollbar::-webkit-scrollbar {
  display: none;
}
.no-scrollbar {
  -ms-overflow-style: none;
  scrollbar-width: none;
}
</style>
