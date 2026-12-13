<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  Search,
  RotateCcw,
  ChevronLeft,
  ChevronRight,
  X,
  ArrowUpDown,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import AnimeCard from '@/components/AnimeCard.vue';

const route = useRoute();
const router = useRouter();

const ALPHABET = ['#', ...'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('')];
const PER_PAGE = 20;

const items = ref([]);
const pager = ref({ current_page: 1, per_page: PER_PAGE, total_data: 0, total_pages: 1 });
const meta = ref({ media_types: [], genres: [] });
const loading = ref(true);
const errorMsg = ref('');

const filters = reactive({
  q: String(route.query.q || ''),
  letter: String(route.query.letter || '').toUpperCase(),
  type_id: String(route.query.type_id || ''),
  genre_id: String(route.query.genre_id || ''),
  year: String(route.query.year || ''),
  sort: String(route.query.sort || 'score'),
  page: Math.max(1, Number(route.query.page || 1)),
});

const hasActiveFilters = computed(() =>
  Boolean(
    filters.q.trim() ||
      filters.letter ||
      filters.type_id ||
      filters.genre_id ||
      filters.year.trim() ||
      filters.sort !== 'score'
  )
);

const activeFilterChips = computed(() => {
  const chips = [];
  if (filters.letter) {
    chips.push({
      key: 'letter',
      label: filters.letter === '#' ? 'Abjad: Angka & Simbol' : `Abjad: ${filters.letter}`,
    });
  }
  if (filters.q.trim()) {
    chips.push({ key: 'q', label: `Cari: "${filters.q.trim()}"` });
  }
  if (filters.type_id) {
    const found = meta.value.media_types.find((t) => String(t.type_id) === String(filters.type_id));
    chips.push({ key: 'type_id', label: `Tipe: ${found?.type_name || filters.type_id}` });
  }
  if (filters.genre_id) {
    const found = meta.value.genres.find((g) => String(g.genre_id) === String(filters.genre_id));
    chips.push({ key: 'genre_id', label: `Genre: ${found?.genre_name || filters.genre_id}` });
  }
  if (filters.year.trim()) {
    chips.push({ key: 'year', label: `Tahun: ${filters.year.trim()}` });
  }
  return chips;
});

/** Daftar nomor halaman ringkas untuk paginasi bernomor */
const visiblePages = computed(() => {
  const total = pager.value.total_pages || 1;
  const current = pager.value.current_page || 1;
  if (total <= 7) {
    return Array.from({ length: total }, (_, i) => i + 1);
  }

  const pages = [1];
  const start = Math.max(2, current - 1);
  const end = Math.min(total - 1, current + 1);

  if (start > 2) pages.push('ellipsis-start');
  for (let p = start; p <= end; p += 1) {
    pages.push(p);
  }
  if (end < total - 1) pages.push('ellipsis-end');
  pages.push(total);

  return pages;
});

async function loadMeta() {
  try {
    const res = await http.get('/anime/meta');
    meta.value = res.data || { media_types: [], genres: [] };
  } catch {
    // Dropdown opsional tetap aman bila gagal
  }
}

async function fetchCatalog() {
  loading.value = true;
  errorMsg.value = '';

  const params = new URLSearchParams();
  params.set('page', String(filters.page));
  params.set('per_page', String(PER_PAGE));
  params.set('sort', filters.sort);

  if (filters.q.trim()) params.set('q', filters.q.trim());
  if (filters.letter) params.set('letter', filters.letter);
  if (filters.type_id) params.set('type_id', filters.type_id);
  if (filters.genre_id) params.set('genre_id', filters.genre_id);
  if (filters.year.trim()) params.set('year', filters.year.trim());

  try {
    const res = await http.get(`/anime?${params.toString()}`);
    items.value = res.data || [];
    pager.value = res.pager || {
      current_page: 1,
      per_page: PER_PAGE,
      total_data: items.value.length,
      total_pages: 1,
    };
  } catch (err) {
    errorMsg.value = err.message || 'Gagal memuat daftar anime.';
  } finally {
    loading.value = false;
  }
}

function syncUrlAndFetch(resetPage = true) {
  if (resetPage) filters.page = 1;

  const query = {};
  if (filters.q.trim()) query.q = filters.q.trim();
  if (filters.letter) query.letter = filters.letter;
  if (filters.type_id) query.type_id = filters.type_id;
  if (filters.genre_id) query.genre_id = filters.genre_id;
  if (filters.year.trim()) query.year = filters.year.trim();
  if (filters.sort !== 'score') query.sort = filters.sort;
  if (filters.page > 1) query.page = String(filters.page);

  router.replace({ query });
  fetchCatalog();
}

function selectLetter(char) {
  filters.letter = filters.letter === char ? '' : char;
  if (filters.letter && filters.sort === 'score') {
    filters.sort = 'title';
  }
  syncUrlAndFetch(true);
}

function clearSingleFilter(key) {
  if (key === 'letter') filters.letter = '';
  else if (key === 'q') filters.q = '';
  else if (key === 'type_id') filters.type_id = '';
  else if (key === 'genre_id') filters.genre_id = '';
  else if (key === 'year') filters.year = '';
  syncUrlAndFetch(true);
}

function resetFilters() {
  filters.q = '';
  filters.letter = '';
  filters.type_id = '';
  filters.genre_id = '';
  filters.year = '';
  filters.sort = 'score';
  syncUrlAndFetch(true);
}

function handleYearInput(event) {
  filters.year = String(event.target.value || '').replace(/\D/g, '').slice(0, 4);
}

function goToPage(newPage) {
  if (newPage < 1 || newPage > pager.value.total_pages || newPage === pager.value.current_page) {
    return;
  }
  filters.page = newPage;
  syncUrlAndFetch(false);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

watch(
  () => [route.query.q, route.query.letter, route.query.type_id, route.query.genre_id],
  ([nextQ, nextLetter, nextType, nextGenre]) => {
    const qVal = String(nextQ || '');
    const lVal = String(nextLetter || '').toUpperCase();
    const tVal = String(nextType || '');
    const gVal = String(nextGenre || '');

    if (
      qVal !== filters.q ||
      lVal !== filters.letter ||
      tVal !== filters.type_id ||
      gVal !== filters.genre_id
    ) {
      filters.q = qVal;
      filters.letter = lVal;
      filters.type_id = tVal;
      filters.genre_id = gVal;
      filters.page = 1;
      fetchCatalog();
    }
  }
);

onMounted(() => {
  loadMeta();
  fetchCatalog();
});
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <!-- Header Editorial Minimalis -->
    <div class="flex flex-col gap-3 border-b border-white/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 class="font-display text-3xl font-bold tracking-tight text-ink-heading sm:text-4xl">
          Daftar Anime
        </h1>
        <p class="mt-1 text-sm text-ink-muted">
          <template v-if="filters.letter === '#'">
            Judul yang diawali angka atau simbol
          </template>
          <template v-else-if="filters.letter">
            Judul berawalan huruf <strong class="text-ink-heading">{{ filters.letter }}</strong>
          </template>
          <template v-else>
            Cari berdasarkan judul, abjad A–Z, genre, tipe, atau tahun rilis.
          </template>
        </p>
      </div>
    </div>

    <!-- Bilah Pencarian & Filter Ringkas -->
    <form class="mt-6 space-y-4" @submit.prevent="syncUrlAndFetch(true)">
      <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-12">
        <!-- Input Pencarian -->
        <div class="relative lg:col-span-4">
          <Search
            class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted"
            :stroke-width="1.75"
          />
          <input
            v-model="filters.q"
            type="text"
            placeholder="Cari judul Jepang, Inggris, atau Romaji..."
            class="input-field !bg-charcoal-elevated !pl-10 !pr-9"
          />
          <button
            v-if="filters.q"
            type="button"
            class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded p-1 text-ink-muted hover:text-white"
            aria-label="Hapus kata kunci"
            @click="clearSingleFilter('q')"
          >
            <X class="h-3.5 w-3.5" :stroke-width="2" />
          </button>
        </div>

        <!-- Tipe Media -->
        <div class="lg:col-span-2">
          <select v-model="filters.type_id" class="input-field !bg-charcoal-elevated" @change="syncUrlAndFetch(true)">
            <option value="">Semua Tipe</option>
            <option v-for="t in meta.media_types" :key="t.type_id" :value="String(t.type_id)">
              {{ t.type_name }}
            </option>
          </select>
        </div>

        <!-- Genre -->
        <div class="lg:col-span-2">
          <select v-model="filters.genre_id" class="input-field !bg-charcoal-elevated" @change="syncUrlAndFetch(true)">
            <option value="">Semua Genre</option>
            <option v-for="g in meta.genres" :key="g.genre_id" :value="String(g.genre_id)">
              {{ g.genre_name }}
            </option>
          </select>
        </div>

        <!-- Tahun (tanpa spinner angka bawaan browser) -->
        <div class="lg:col-span-1">
          <input
            :value="filters.year"
            type="text"
            inputmode="numeric"
            maxlength="4"
            placeholder="Tahun"
            class="input-field !bg-charcoal-elevated tabular-nums"
            @input="handleYearInput"
          />
        </div>

        <!-- Pengurutan -->
        <div class="relative lg:col-span-2">
          <ArrowUpDown
            class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ink-muted"
            :stroke-width="1.75"
          />
          <select
            v-model="filters.sort"
            class="input-field !bg-charcoal-elevated !pl-9"
            @change="syncUrlAndFetch(true)"
          >
            <option value="score">Skor Tertinggi</option>
            <option value="popularity">Terpopuler</option>
            <option value="newest">Terbaru</option>
            <option value="title">Abjad (A–Z)</option>
          </select>
        </div>

        <!-- Tombol Cari -->
        <div class="lg:col-span-1">
          <button type="submit" class="btn-primary w-full !px-3">
            Cari
          </button>
        </div>
      </div>

      <!-- Indeks Abjad A–Z -->
      <div class="border-y border-white/10 py-2.5">
        <div class="no-scrollbar flex items-center gap-1 overflow-x-auto" role="navigation" aria-label="Filter berdasarkan abjad">
          <button
            type="button"
            class="shrink-0 rounded-md px-2.5 py-1.5 text-xs font-semibold transition-colors"
            :class="
              filters.letter === ''
                ? 'bg-crimson text-white'
                : 'text-ink-muted hover:bg-white/10 hover:text-white'
            "
            @click="filters.letter !== '' && clearSingleFilter('letter')"
          >
            Semua
          </button>

          <span class="mx-1 h-4 w-px shrink-0 bg-white/10" aria-hidden="true" />

          <button
            v-for="char in ALPHABET"
            :key="char"
            type="button"
            class="h-7 min-w-[28px] shrink-0 rounded-md px-1.5 font-mono text-xs font-semibold transition-colors tabular-nums"
            :class="
              filters.letter === char
                ? 'bg-crimson text-white'
                : 'text-ink-muted hover:bg-white/10 hover:text-white'
            "
            @click="selectLetter(char)"
          >
            {{ char }}
          </button>
        </div>
      </div>

      <!-- Chip Filter Aktif -->
      <div v-if="hasActiveFilters" class="flex flex-wrap items-center gap-2 text-xs">
        <span
          v-for="chip in activeFilterChips"
          :key="chip.key"
          class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-charcoal-elevated px-3 py-1 text-ink-body"
        >
          {{ chip.label }}
          <button
            type="button"
            class="rounded-full text-ink-muted hover:text-white"
            :aria-label="`Hapus ${chip.label}`"
            @click="clearSingleFilter(chip.key)"
          >
            <X class="h-3 w-3" :stroke-width="2" />
          </button>
        </span>

        <button
          type="button"
          class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 font-medium text-rose-400 transition-colors hover:bg-crimson/15 hover:text-rose-300"
          @click="resetFilters"
        >
          <RotateCcw class="h-3 w-3" :stroke-width="2" />
          Reset semua
        </button>
      </div>
    </form>

    <!-- Error State -->
    <div v-if="errorMsg" class="mt-6 rounded-2xl border border-crimson/40 bg-crimson-soft/40 p-6 text-center text-sm text-rose-200">
      {{ errorMsg }}
    </div>

    <!-- Loading Skeleton -->
    <div v-else-if="loading" class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
      <div v-for="n in PER_PAGE" :key="n" class="h-80 animate-pulse rounded-2xl bg-charcoal-elevated" />
    </div>

    <!-- Empty State -->
    <div
      v-else-if="items.length === 0"
      class="mt-6 rounded-2xl border border-dashed border-white/15 bg-charcoal-elevated p-12 text-center"
    >
      <p class="font-display text-lg font-bold text-ink-heading">Tidak ada anime yang cocok</p>
      <p class="mt-1 text-sm text-ink-muted">Coba pilih huruf abjad lain, ubah kata kunci, atau reset filter.</p>
      <button type="button" class="btn-secondary mt-4 text-xs" @click="resetFilters">
        <RotateCcw class="h-3.5 w-3.5" :stroke-width="1.75" />
        Reset Semua Filter
      </button>
    </div>

    <!-- Grid Poster Katalog -->
    <div v-else class="mt-6">
      <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
        <div
          v-for="(anime, idx) in items"
          :key="anime.anime_id"
          class="stagger-card h-full"
          :style="{ '--stagger-i': Math.min(idx, 9) }"
        >
          <AnimeCard :anime="anime" />
        </div>
      </div>

      <!-- Paginasi Bernomor -->
      <div
        v-if="pager.total_pages > 1"
        class="mt-10 flex flex-col items-center justify-between gap-4 border-t border-white/10 pt-6 sm:flex-row"
      >
        <p class="text-xs text-ink-muted tabular-nums">
          Halaman <strong class="text-ink-heading">{{ pager.current_page }}</strong> dari
          <strong class="text-ink-heading">{{ pager.total_pages.toLocaleString('id-ID') }}</strong>
        </p>

        <div class="flex flex-wrap items-center justify-center gap-1.5 tabular-nums">
          <button
            type="button"
            class="btn-secondary !px-3 !py-1.5 text-xs"
            :disabled="pager.current_page <= 1"
            @click="goToPage(pager.current_page - 1)"
          >
            <ChevronLeft class="h-4 w-4" :stroke-width="1.75" />
            Sebelumnya
          </button>

          <template v-for="pageItem in visiblePages" :key="String(pageItem)">
            <span
              v-if="typeof pageItem === 'string'"
              class="px-1.5 text-xs text-ink-muted"
            >
              &hellip;
            </span>
            <button
              v-else
              type="button"
              class="h-8 min-w-[32px] rounded-lg px-2 text-xs font-semibold transition-colors"
              :class="
                pageItem === pager.current_page
                  ? 'bg-crimson text-white'
                  : 'border border-white/10 bg-charcoal-elevated text-ink-body hover:border-white/25 hover:text-white'
              "
              @click="goToPage(pageItem)"
            >
              {{ pageItem }}
            </button>
          </template>

          <button
            type="button"
            class="btn-secondary !px-3 !py-1.5 text-xs"
            :disabled="pager.current_page >= pager.total_pages"
            @click="goToPage(pager.current_page + 1)"
          >
            Berikutnya
            <ChevronRight class="h-4 w-4" :stroke-width="1.75" />
          </button>
        </div>
      </div>
    </div>
  </div>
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
