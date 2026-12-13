<script setup>
import { ref, computed, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Film,
  Star,
  Clock,
  MapPin,
  Search,
  Building2,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import ShowtimeTicketGroup from '@/components/ShowtimeTicketGroup.vue';
import {
  POSTER_FALLBACK_SVG,
  formatRupiah,
  getScreeningBadge,
  onPosterError,
} from '@/utils/formatters';

const movies = ref([]);
const studios = ref([]);
const statusFilter = ref('ALL');
const venueQuery = ref('');
const loading = ref(true);
const errorMsg = ref('');

const filteredMovies = computed(() => {
  const q = venueQuery.value.trim().toLowerCase();

  return movies.value
    .filter((item) => statusFilter.value === 'ALL' || item.screening_status === statusFilter.value)
    .map((item) => {
      if (!q) return item;
      const matchedShowtimes = (item.cinema_showtimes || []).filter(
        (st) =>
          String(st.cinema_name || '').toLowerCase().includes(q) ||
          String(st.kecamatan || '').toLowerCase().includes(q)
      );
      const titleMatch = String(item.title || '').toLowerCase().includes(q);
      if (titleMatch) return item;
      if (matchedShowtimes.length > 0) {
        return { ...item, cinema_showtimes: matchedShowtimes };
      }
      return null;
    })
    .filter(Boolean);
});

const groupedMedanCinemas = computed(() => {
  const map = new Map();
  for (const st of studios.value) {
    const key = st.cinema_name || 'Bioskop Medan';
    if (!map.has(key)) {
      map.set(key, {
        cinemaName: key,
        kecamatan: st.kecamatan || 'Medan',
        address: st.address || 'Kota Medan, Sumatera Utara',
        studios: [],
      });
    }
    map.get(key).studios.push(st);
  }
  return Array.from(map.values());
});

async function loadTheatrical() {
  loading.value = true;
  errorMsg.value = '';
  try {
    const [theatricalRes, studiosRes] = await Promise.all([
      http.get('/anime/theatrical'),
      http.get('/cinema/studios').catch(() => ({ data: [] })),
    ]);
    movies.value = theatricalRes.data || [];
    studios.value = studiosRes.data || [];
  } catch (err) {
    errorMsg.value = err.message || 'Gagal memuat jadwal anime bioskop Medan.';
  } finally {
    loading.value = false;
  }
}

onMounted(loadTheatrical);
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <!-- Header Halaman -->
    <div class="mb-8 flex flex-col gap-4 border-b border-white/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
          Khusus Film Anime · Kota Medan
        </p>
        <h1 class="mt-1.5 font-display text-3xl font-bold text-ink-heading">
          Sedang &amp; Akan Tayang di Bioskop
        </h1>
        <p class="mt-1.5 text-sm text-ink-muted">
          Panduan lengkap film anime di Kota Medan beserta lokasi bioskop, studio, dan jam tayang.
        </p>
      </div>

      <!-- Filter Pencarian Lokasi & Tab Status Tayang -->
      <div class="flex flex-col gap-2.5 sm:items-end">
        <div class="relative w-full sm:w-64">
          <Search class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ink-muted" :stroke-width="1.75" />
          <input
            v-model="venueQuery"
            type="text"
            placeholder="Filter bioskop, kecamatan, judul..."
            class="input-field !py-1.5 !pl-8 text-xs"
          />
        </div>
        <div class="inline-flex rounded-xl border border-white/10 bg-charcoal-elevated p-1 text-xs font-semibold">
          <button
            type="button"
            class="rounded-lg px-3.5 py-2 transition-colors"
            :class="statusFilter === 'ALL' ? 'bg-white/15 text-white' : 'text-ink-muted hover:text-ink-heading'"
            @click="statusFilter = 'ALL'"
          >
            Semua ({{ movies.length }})
          </button>
          <button
            type="button"
            class="rounded-lg px-3.5 py-2 transition-colors"
            :class="statusFilter === 'NOW_SHOWING' ? 'bg-crimson text-white' : 'text-ink-muted hover:text-ink-heading'"
            @click="statusFilter = 'NOW_SHOWING'"
          >
            Sedang Tayang
          </button>
          <button
            type="button"
            class="rounded-lg px-3.5 py-2 transition-colors"
            :class="statusFilter === 'UPCOMING' ? 'bg-ambercine text-white' : 'text-ink-muted hover:text-ink-heading'"
            @click="statusFilter = 'UPCOMING'"
          >
            Akan Tayang
          </button>
        </div>
      </div>
    </div>

    <div v-if="errorMsg" class="rounded-2xl border border-crimson/40 bg-charcoal-elevated p-6 text-center text-sm text-crimson">
      {{ errorMsg }}
    </div>

    <div v-else-if="loading" class="space-y-6">
      <div v-for="n in 3" :key="n" class="h-64 animate-pulse rounded-2xl bg-charcoal-elevated" />
    </div>

    <div v-else class="space-y-12">
      <!-- Seksi 1: Anime Terjadwal di Bioskop Medan -->
      <div v-if="filteredMovies.length === 0" class="rounded-2xl border border-dashed border-white/15 bg-charcoal-elevated p-10 text-center text-sm text-ink-muted">
        Belum ada film anime pada kategori penayangan ini.
      </div>

      <div v-else class="space-y-6">
        <section
          v-for="(movie, idx) in filteredMovies"
          :key="movie.anime_id"
          v-reveal="Math.min(idx, 4) * 55"
          class="snow-cap-card grid gap-6 rounded-2xl border border-white/10 bg-charcoal-elevated p-5 transition-[border-color,transform] duration-200 hover:border-white/20 sm:p-6 lg:grid-cols-12"
        >
          <!-- Info Film Anime -->
          <div class="flex flex-col gap-5 sm:flex-row lg:col-span-5">
            <RouterLink :to="`/anime/${movie.anime_id}`" class="group shrink-0 self-center overflow-hidden rounded-xl sm:self-start">
              <img
                :src="movie.image_url || POSTER_FALLBACK_SVG"
                :alt="`Poster ${movie.title}`"
                loading="lazy"
                decoding="async"
                class="aspect-[2/3] w-36 rounded-xl object-cover shadow-sm transition-transform duration-300 ease-out group-hover:scale-105"
                @error="onPosterError"
              />
            </RouterLink>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="inline-flex items-center gap-1 rounded-md px-2.5 py-0.5 text-xs font-semibold"
                  :class="getScreeningBadge(movie.screening_status).className"
                >
                  <Film class="h-3 w-3" :stroke-width="2" />
                  {{ getScreeningBadge(movie.screening_status).label }}
                </span>
                <span class="rounded border border-white/10 px-2 py-0.5 font-mono text-[11px] text-ink-muted">
                  {{ movie.rating_code || 'PG-13' }}
                </span>
              </div>

              <RouterLink :to="`/anime/${movie.anime_id}`">
                <h2 class="mt-2 font-display text-2xl font-bold text-ink-heading transition-colors hover:text-crimson">
                  {{ movie.title }}
                </h2>
              </RouterLink>
              <p class="mt-0.5 text-xs text-ink-muted">
                {{ movie.title_japanese || movie.title_english }}
              </p>

              <div class="mt-3 flex flex-wrap items-center gap-3 text-xs tabular-nums">
                <span class="inline-flex items-center gap-1 font-bold text-ambercine">
                  <Star class="h-3.5 w-3.5 fill-ambercine" :stroke-width="1.75" />
                  {{ movie.score || '-' }}
                </span>
                <span class="inline-flex items-center gap-1 text-ink-muted">
                  <Clock class="h-3.5 w-3.5" :stroke-width="1.75" />
                  {{ movie.duration_min || '-' }} menit
                </span>
                <span class="inline-flex items-center gap-1 text-ink-muted">
                  <MapPin class="h-3.5 w-3.5" :stroke-width="1.75" />
                  {{ (movie.cinema_showtimes || []).length }} Jadwal
                </span>
              </div>

              <p class="mt-3 text-xs leading-relaxed text-ink-body">
                {{ movie.release_note || movie.genres }}
              </p>
            </div>
          </div>

          <!-- Panel Jadwal Bioskop Medan -->
          <div class="lg:col-span-7">
            <ShowtimeTicketGroup
              :showtimes="movie.cinema_showtimes || []"
              :screening-status="movie.screening_status"
            />
          </div>
        </section>
      </div>

      <!-- Seksi 2: Lokasi & Studio Bioskop Kota Medan -->
      <section v-if="groupedMedanCinemas.length > 0" v-reveal class="border-t border-white/10 pt-10">
        <div class="mb-5">
          <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
            Lokasi Bioskop · Kota Medan
          </p>
          <h2 class="mt-1 font-display text-2xl font-bold text-ink-heading">
            Jaringan Bioskop &amp; Studio di Kota Medan
          </h2>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
          <article
            v-for="(venue, vIdx) in groupedMedanCinemas"
            :key="venue.cinemaName"
            v-reveal="(vIdx % 3) * 50"
            class="card-lift snow-cap-card rounded-2xl border border-white/10 bg-charcoal-elevated p-5"
          >
            <div class="flex items-start justify-between gap-2">
              <div class="flex items-center gap-2">
                <Building2 class="h-4 w-4 shrink-0 text-crimson" :stroke-width="1.75" />
                <h3 class="font-display text-base font-bold text-ink-heading">{{ venue.cinemaName }}</h3>
              </div>
              <span class="shrink-0 rounded-md border border-white/10 bg-charcoal px-2 py-0.5 text-[10px] font-semibold text-ink-muted">
                {{ venue.kecamatan }}
              </span>
            </div>

            <p class="mt-1.5 flex items-start gap-1.5 text-xs text-ink-muted">
              <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-crimson" :stroke-width="1.75" />
              <span>{{ venue.address }}</span>
            </p>

            <ul class="mt-4 divide-y divide-white/10 border-t border-dashed border-white/10 pt-2 text-xs tabular-nums">
              <li
                v-for="st in venue.studios"
                :key="st.studio_id"
                class="flex items-center justify-between gap-2 py-2"
              >
                <div>
                  <p class="font-semibold text-ink-heading">{{ st.studio_name }}</p>
                  <p class="text-[11px] text-ink-muted">{{ st.studio_type }} &middot; {{ st.capacity }} kursi</p>
                </div>
                <span class="font-mono font-semibold text-ambercine">
                  {{ formatRupiah(st.base_price) }}
                </span>
              </li>
            </ul>
          </article>
        </div>
      </section>
    </div>
  </div>
</template>
