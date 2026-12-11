<script setup>
import { ref, computed } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { Search, Film, Compass, ArrowRight } from 'lucide-vue-next';

const props = defineProps({
  /** Daftar genre dari /api/v1/anime/meta untuk chip filter cepat */
  genres: {
    type: Array,
    default: () => [],
  },
  /** Jumlah film anime yang sedang tayang di bioskop Medan */
  nowShowingCount: {
    type: Number,
    default: 0,
  },
});

const router = useRouter();
const searchQuery = ref('');

/** Prioritas genre populer agar chip yang tampil paling relevan bagi pengunjung */
const PREFERRED_GENRES = [
  'Action',
  'Adventure',
  'Fantasy',
  'Drama',
  'Romance',
  'Sci-Fi',
  'Comedy',
  'Slice of Life',
];

const quickGenres = computed(() => {
  if (!Array.isArray(props.genres) || props.genres.length === 0) {
    return [];
  }

  const prioritized = [];
  for (const name of PREFERRED_GENRES) {
    const match = props.genres.find(
      (item) => String(item.genre_name || '').toLowerCase() === name.toLowerCase()
    );
    if (match) {
      prioritized.push(match);
    }
    if (prioritized.length >= 6) break;
  }

  if (prioritized.length >= 6) {
    return prioritized;
  }

  const pickedIds = new Set(prioritized.map((item) => item.genre_id));
  for (const item of props.genres) {
    if (!pickedIds.has(item.genre_id)) {
      prioritized.push(item);
      pickedIds.add(item.genre_id);
    }
    if (prioritized.length >= 6) break;
  }

  return prioritized;
});

function submitQuickSearch() {
  const q = searchQuery.value.trim();
  router.push({ name: 'anime-catalog', query: q ? { q } : {} });
}

function goToGenre(genreId) {
  router.push({ name: 'anime-catalog', query: { genre_id: String(genreId) } });
}
</script>

<template>
  <section class="relative overflow-hidden border-b border-white/10 bg-charcoal text-stone-100">
    <!-- Latar Ilustrasi Anime Sinematik (Jalanan Bioskop Jepang Senja-Malam) -->
    <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
      <img
        src="/images/hero-anime-bg.jpg"
        alt=""
        class="h-full w-full scale-[1.02] object-cover object-center opacity-50"
      />
      <!-- Scrim Radial & Vertikal Halus agar Teks Putih Tetap Sangat Tajam -->
      <div
        class="absolute inset-0 bg-[radial-gradient(ellipse_72%_62%_at_50%_45%,rgba(18,19,22,0.78)_0%,rgba(18,19,22,0.38)_100%)]"
      />
      <div
        class="absolute inset-0 bg-gradient-to-b from-charcoal/80 via-charcoal/15 to-charcoal"
      />
    </div>

    <div class="relative mx-auto max-w-4xl px-4 py-14 text-center sm:px-6 sm:py-20 lg:px-8 lg:py-24">
      <!-- Eyebrow Tipografi Editorial -->
      <p class="font-mono text-[11px] font-medium uppercase tracking-[0.22em] text-stone-300/90 drop-shadow-sm">
        Arsip Anime &middot; Ulasan Komunitas &middot; Bioskop Medan
      </p>

      <!-- Judul Utama Ringkas & Terpusat -->
      <h1 class="mx-auto mt-4 max-w-3xl font-display text-3xl font-bold tracking-tight text-white drop-shadow-[0_2px_16px_rgba(0,0,0,0.65)] sm:text-5xl lg:text-[3.25rem] lg:leading-[1.12]">
        Temukan Anime Favorit &amp; Jadwal Layar Lebar Medan
      </h1>

      <!-- Subjudul 1-2 Baris Bersih -->
      <p class="mx-auto mt-4 max-w-xl text-sm leading-relaxed text-stone-200/90 drop-shadow-sm sm:text-base">
        Jelajahi katalog anime dengan sinopsis Bahasa Indonesia, trailer resmi, tautan tonton legal, hingga jadwal bioskop Kota Medan.
      </p>

      <!-- Bilah Pencarian Utama Besar di Tengah -->
      <form
        class="mx-auto mt-8 max-w-2xl"
        @submit.prevent="submitQuickSearch"
      >
        <div
          class="group relative flex items-center rounded-full border border-white/20 bg-charcoal/85 shadow-[0_16px_44px_rgba(0,0,0,0.6)] backdrop-blur-md transition-all focus-within:border-crimson/80 focus-within:ring-2 focus-within:ring-crimson/30"
        >
          <Search
            class="pointer-events-none absolute left-4 h-5 w-5 text-stone-300 transition-colors group-focus-within:text-white sm:left-5"
            :stroke-width="1.75"
          />
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Cari judul anime (contoh: Frieren, Kimi no Na wa, Attack on Titan)..."
            class="w-full bg-transparent py-3.5 pl-12 pr-24 text-sm text-white placeholder:text-stone-400 focus:outline-none sm:py-4 sm:pl-14 sm:pr-28 sm:text-[15px]"
          />
          <button
            type="submit"
            class="btn-primary absolute right-1.5 !rounded-full !px-5 !py-2 text-xs sm:right-2 sm:!px-6 sm:!py-2.5 sm:text-sm"
          >
            Cari
          </button>
        </div>
      </form>

      <!-- Chip Filter Genre Cepat -->
      <div
        v-if="quickGenres.length > 0"
        class="mt-5 flex flex-wrap items-center justify-center gap-2"
      >
        <span class="mr-1 text-xs text-stone-300/80">Populer:</span>
        <button
          v-for="genre in quickGenres"
          :key="genre.genre_id"
          type="button"
          class="rounded-full border border-white/15 bg-charcoal/70 px-3.5 py-1.5 text-xs font-medium text-stone-200 backdrop-blur-sm transition-colors hover:border-white/35 hover:bg-charcoal/90 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson"
          @click="goToGenre(genre.genre_id)"
        >
          {{ genre.genre_name }}
        </button>
      </div>

      <!-- Tautan Pintas Minimalis -->
      <div class="mt-7 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs font-medium text-stone-200">
        <RouterLink
          to="/bioskop"
          class="group inline-flex items-center gap-1.5 transition-colors hover:text-white"
        >
          <Film class="h-3.5 w-3.5 text-crimson" :stroke-width="1.75" />
          <span>Jadwal Bioskop Medan</span>
          <span
            v-if="nowShowingCount > 0"
            class="rounded-full bg-crimson/25 px-2 py-0.5 font-mono text-[10px] font-semibold text-rose-200 backdrop-blur-sm tabular-nums"
          >
            {{ nowShowingCount }} tayang
          </span>
          <ArrowRight class="h-3 w-3 opacity-70 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100" :stroke-width="2" />
        </RouterLink>

        <span class="hidden h-3 w-px bg-white/20 sm:inline-block" aria-hidden="true" />

        <RouterLink
          to="/anime"
          class="group inline-flex items-center gap-1.5 transition-colors hover:text-white"
        >
          <Compass class="h-3.5 w-3.5 text-amber-400" :stroke-width="1.75" />
          <span>Jelajahi Semua Katalog</span>
          <ArrowRight class="h-3 w-3 opacity-70 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100" :stroke-width="2" />
        </RouterLink>
      </div>
    </div>
  </section>
</template>
