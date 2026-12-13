<script setup>
import { ref, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Film,
  Star,
  Clock,
  ArrowRight,
  MapPin,
  Calendar,
  Sparkles,
  Play,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import HeroSearch from '@/components/HeroSearch.vue';
import TrendingCarousel from '@/components/TrendingCarousel.vue';
import {
  POSTER_FALLBACK_SVG,
  formatRupiah,
  formatTimeWib,
  formatDateId,
  getScreeningBadge,
  onPosterError,
} from '@/utils/formatters';

const nowShowingList = ref([]);
const trendingList = ref([]);
const trendingType = ref('all');
const trendingLoading = ref(true);
const upcomingList = ref([]);
const genreList = ref([]);
const loading = ref(true);

async function loadHomeData() {
  loading.value = true;
  trendingLoading.value = true;
  try {
    const [theatricalRes, trendingRes, upcomingRes, metaRes] = await Promise.all([
      http.get('/anime/theatrical?status=NOW_SHOWING'),
      http.get('/anime/trending?type=all&limit=10'),
      http.get('/anime/upcoming?limit=10'),
      http.get('/anime/meta'),
    ]);

    nowShowingList.value = theatricalRes.data || [];
    trendingList.value = trendingRes.data || [];
    upcomingList.value = upcomingRes.data || [];
    genreList.value = metaRes.data?.genres || [];
  } catch (err) {
    console.error('Gagal memuat beranda:', err);
  } finally {
    loading.value = false;
    trendingLoading.value = false;
  }
}

async function handleTrendingTypeChange(nextType) {
  if (trendingType.value === nextType) return;
  trendingType.value = nextType;
  trendingLoading.value = true;
  try {
    const res = await http.get(`/anime/trending?type=${nextType}&limit=10`);
    trendingList.value = res.data || [];
  } catch (err) {
    console.error('Gagal memuat anime trending:', err);
  } finally {
    trendingLoading.value = false;
  }
}

function formatReleaseMeta(item) {
  if (item.premiered_season && item.premiered_year) {
    return `${item.premiered_season} ${item.premiered_year}`;
  }
  if (item.aired_from) {
    return formatDateId(item.aired_from);
  }
  if (item.premiered_year) {
    return String(item.premiered_year);
  }
  return 'Segera Diumumkan';
}

onMounted(loadHomeData);
</script>

<template>
  <div>
    <!-- Seksi 1: Hero Pencarian Minimalis Terpusat -->
    <HeroSearch
      :genres="genreList"
      :now-showing-count="nowShowingList.length"
    />

    <!-- Seksi 2: Strip Sedang Tayang di Bioskop Medan -->
    <section class="border-b border-white/10 bg-charcoal text-stone-100">
      <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8 lg:py-12">
        <div v-reveal>
          <div class="mb-5 flex items-center justify-between gap-4">
            <div>
              <h2 class="font-display text-2xl font-bold text-white">
                Sedang Tayang di Bioskop Medan
              </h2>
              <p class="mt-0.5 text-xs text-stone-400">
                Film anime yang saat ini sedang diputar di bioskop Kota Medan beserta lokasi dan jam tayangnya.
              </p>
            </div>
            <RouterLink
              to="/bioskop"
              class="inline-flex items-center gap-1 text-xs font-semibold text-amber-400 hover:text-amber-300"
            >
              Semua Jadwal
              <ArrowRight class="h-3.5 w-3.5" :stroke-width="1.75" />
            </RouterLink>
          </div>

          <div v-if="loading" class="grid grid-cols-2 gap-3.5 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
            <div v-for="n in 6" :key="n" class="h-72 animate-pulse rounded-xl bg-charcoal-elevated" />
          </div>

          <div v-else class="grid grid-cols-2 gap-3.5 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
            <article
              v-for="(item, idx) in nowShowingList"
              :key="item.anime_id"
              class="card-lift snow-cap-poster stagger-card group flex h-full flex-col justify-between overflow-hidden rounded-xl border border-white/10 bg-charcoal-elevated"
              :style="{ '--stagger-i': Math.min(idx, 6) }"
            >
              <RouterLink :to="`/anime/${item.anime_id}`" class="relative block aspect-[2/3] overflow-hidden bg-black">
                <img
                  :src="item.image_url || POSTER_FALLBACK_SVG"
                  :alt="`Poster ${item.title}`"
                  loading="lazy"
                  decoding="async"
                  class="h-full w-full object-cover transition-transform duration-300 ease-out group-hover:scale-105"
                  @error="onPosterError"
                />
                <div class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/30 to-transparent" />

                <div class="absolute left-2 right-2 top-2 flex items-center justify-between gap-1">
                  <span
                    class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[10px] font-semibold"
                    :class="getScreeningBadge(item.screening_status).className"
                  >
                    <Film class="h-2.5 w-2.5" :stroke-width="2" />
                    {{ getScreeningBadge(item.screening_status).label }}
                  </span>
                  <span class="rounded bg-black/70 px-1.5 py-0.5 font-mono text-[10px] text-stone-200">
                    {{ item.rating_code || 'PG-13' }}
                  </span>
                </div>

                <div class="absolute bottom-2 left-2 right-2">
                  <span class="inline-flex items-center gap-1 rounded bg-black/70 px-1.5 py-0.5 text-[11px] font-semibold text-amber-400 tabular-nums">
                    <Star class="h-3 w-3 fill-amber-400 text-amber-400" :stroke-width="1.75" />
                    {{ item.score || '-' }}
                  </span>
                  <h3 class="mt-1 line-clamp-2 font-display text-sm font-bold leading-snug text-white">
                    {{ item.title }}
                  </h3>
                  <p class="mt-0.5 line-clamp-1 text-[10px] text-stone-300">
                    {{ item.studios || item.genres }}
                  </p>
                </div>
              </RouterLink>

              <!-- Info Lokasi & Jam Tayang Pertama -->
              <div class="flex flex-col gap-2 p-2.5 text-[11px]">
                <div
                  v-if="item.cinema_showtimes && item.cinema_showtimes.length > 0"
                  class="space-y-1 text-stone-300 tabular-nums"
                >
                  <p class="flex items-center gap-1 truncate text-[11px] text-stone-300">
                    <MapPin class="h-3 w-3 shrink-0 text-crimson" :stroke-width="1.75" />
                    <span class="truncate">{{ item.cinema_showtimes[0].cinema_name }}</span>
                  </p>
                  <div class="flex items-center justify-between gap-1">
                    <span class="inline-flex items-center gap-1 truncate">
                      <Clock class="h-3 w-3 shrink-0 text-amber-400" :stroke-width="1.75" />
                      {{ formatTimeWib(item.cinema_showtimes[0].start_time) }}
                    </span>
                    <span class="shrink-0 font-mono font-semibold text-white">
                      {{ formatRupiah(item.cinema_showtimes[0].ticket_price) }}
                    </span>
                  </div>
                </div>
                <div v-else class="text-stone-400">
                  {{ item.duration_min || '-' }} menit · Medan
                </div>

                <RouterLink
                  :to="`/anime/${item.anime_id}`"
                  class="btn-ghost-dark w-full !py-1.5 text-[11px]"
                >
                  Detail &amp; Jadwal
                </RouterLink>
              </div>
            </article>
          </div>
        </div>
      </div>
    </section>

    <!-- Seksi 2: Anime Trending (Carousel Horizontal + Filter Pil Semua | Film | Serial TV) -->
    <div v-reveal>
      <TrendingCarousel
        :items="trendingList"
        :active-type="trendingType"
        :loading="trendingLoading"
        @change-type="handleTrendingTypeChange"
      />
    </div>

    <!-- Seksi 3: Anime yang Akan Datang (Musim Baru & Film Mendatang) -->
    <section v-reveal class="border-t border-white/10 bg-charcoal">
      <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
      <div class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <p class="inline-flex items-center gap-1.5 font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
            <Sparkles class="h-3.5 w-3.5" :stroke-width="2" />
            Segera Hadir
          </p>
          <h2 class="mt-1 font-display text-2xl font-bold text-ink-heading sm:text-3xl">
            Anime yang Akan Datang
          </h2>
          <p class="mt-1 text-sm text-ink-muted">
            Daftar musim terbaru, sekuel yang dinantikan, serta film anime yang segera tayang.
          </p>
        </div>
        <RouterLink to="/anime" class="btn-secondary self-start sm:self-auto">
          Lihat Semua Anime
          <ArrowRight class="h-4 w-4" :stroke-width="1.75" />
        </RouterLink>
      </div>

      <div v-if="loading" class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-5">
        <div v-for="n in 10" :key="n" class="h-80 animate-pulse rounded-2xl bg-charcoal-elevated" />
      </div>

      <div
        v-else-if="upcomingList.length === 0"
        class="rounded-2xl border border-dashed border-white/15 bg-charcoal-elevated p-10 text-center text-sm text-ink-muted"
      >
        Belum ada jadwal rilis anime mendatang yang terdaftar saat ini.
      </div>

      <div v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-5">
        <RouterLink
          v-for="(item, uIdx) in upcomingList"
          :key="item.anime_id"
          v-reveal="(uIdx % 5) * 45"
          :to="`/anime/${item.anime_id}`"
          class="card-lift snow-cap-poster group flex h-full flex-col justify-between overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated hover:!border-ambercine/60"
        >
          <div>
            <div class="relative aspect-[2/3] overflow-hidden bg-charcoal">
              <img
                :src="item.image_url || POSTER_FALLBACK_SVG"
                :alt="`Poster ${item.title}`"
                loading="lazy"
                decoding="async"
                class="h-full w-full object-cover transition-transform duration-300 ease-out group-hover:scale-105"
                @error="onPosterError"
              />
              <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent" />

              <span
                class="absolute left-2.5 top-2.5 inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-semibold shadow-sm"
                :class="
                  item.is_theatrical
                    ? 'bg-crimson text-white'
                    : 'bg-ambercine text-white'
                "
              >
                {{ item.upcoming_label }}
              </span>

              <span
                v-if="item.trailer_youtube_id"
                class="absolute right-2.5 top-2.5 inline-flex items-center gap-1 rounded-md bg-black/80 px-2 py-0.5 text-[10px] font-semibold text-white"
              >
                <Play class="h-2.5 w-2.5 fill-white" />
                Trailer
              </span>

              <div class="absolute bottom-2.5 left-2.5 right-2.5 flex items-center justify-between text-[11px] text-stone-100 tabular-nums">
                <span class="inline-flex items-center gap-1 rounded bg-black/70 px-2 py-0.5 font-medium">
                  <Calendar class="h-3 w-3 text-amber-400" :stroke-width="1.75" />
                  {{ formatReleaseMeta(item) }}
                </span>
                <span class="rounded bg-black/70 px-1.5 py-0.5 font-mono text-[10px]">
                  {{ item.type_name || 'TV' }}
                </span>
              </div>
            </div>

            <div class="p-3.5">
              <h3 class="line-clamp-2 font-display text-sm font-bold leading-snug text-ink-heading transition-colors group-hover:text-crimson">
                {{ item.title }}
              </h3>
              <p class="mt-1 line-clamp-1 text-xs text-ink-muted">
                {{ item.studios || item.genres || 'Rilis Mendatang' }}
              </p>
            </div>
          </div>

          <div class="flex items-center justify-between border-t border-white/10 px-3.5 py-2.5 text-[11px] text-ink-muted">
            <span class="font-medium text-ambercine">Segera Hadir</span>
            <span class="font-semibold text-ink-heading group-hover:text-crimson">Detail &rarr;</span>
          </div>
        </RouterLink>
      </div>
      </div>
    </section>
  </div>
</template>
