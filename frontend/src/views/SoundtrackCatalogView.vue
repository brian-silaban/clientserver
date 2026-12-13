<script setup>
import { ref, reactive, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Music,
  Search,
  RotateCcw,
  Clock,
  ChevronLeft,
  ChevronRight,
  Disc3,
  ExternalLink,
  X,
  Film,
  User,
  Loader2,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import {
  POSTER_FALLBACK_SVG,
  formatDurationMs,
  getSoundtrackUsageBadge,
  onPosterError,
} from '@/utils/formatters';

const items = ref([]);
const pager = ref({ current_page: 1, per_page: 18, total_data: 0, total_pages: 1 });
const loading = ref(true);
const errorMsg = ref('');

// Modal Detail Soundtrack
const selectedTrack = ref(null);
const detailLoading = ref(false);

const filters = reactive({
  q: '',
  usage_type: '',
  page: 1,
});

const usageOptions = [
  { value: '', label: 'Semua Kategori' },
  { value: 'OPENING', label: 'Opening (OP)' },
  { value: 'ENDING', label: 'Ending (ED)' },
  { value: 'THEME_SONG', label: 'Theme Song' },
  { value: 'INSERT_SONG', label: 'Insert Song' },
  { value: 'BGM', label: 'BGM' },
  { value: 'OST_TRACK', label: 'OST Track' },
  { value: 'OST_ALBUM', label: 'Album OST' },
];

async function fetchSoundtracks() {
  loading.value = true;
  errorMsg.value = '';

  const params = new URLSearchParams();
  params.set('page', String(filters.page));
  params.set('limit', '18');
  if (filters.q.trim()) params.set('q', filters.q.trim());
  if (filters.usage_type) params.set('usage_type', filters.usage_type);

  try {
    const res = await http.get(`/soundtracks?${params.toString()}`);
    items.value = res.data || [];
    pager.value = res.pager || {
      current_page: filters.page,
      per_page: 18,
      total_data: items.value.length,
      total_pages: 1,
    };
  } catch (err) {
    errorMsg.value = err.message || 'Gagal memuat daftar soundtrack anime.';
  } finally {
    loading.value = false;
  }
}

function applyFilters() {
  filters.page = 1;
  fetchSoundtracks();
}

function resetFilters() {
  filters.q = '';
  filters.usage_type = '';
  filters.page = 1;
  fetchSoundtracks();
}

function goToPage(nextPage) {
  if (nextPage < 1 || nextPage > pager.value.total_pages) return;
  filters.page = nextPage;
  fetchSoundtracks();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function openTrackModal(track) {
  selectedTrack.value = { ...track, scene_appearances: [] };
  detailLoading.value = true;
  const key = track.slug || String(track.track_id);
  try {
    const res = await http.get(`/soundtracks/${encodeURIComponent(key)}`);
    if (res.data) {
      selectedTrack.value = res.data;
    }
  } catch {
    // Tetap tampilkan metadata dasar bila detail gagal dimuat
  } finally {
    detailLoading.value = false;
  }
}

function closeTrackModal() {
  selectedTrack.value = null;
}

onMounted(() => {
  fetchSoundtracks();
});
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <!-- Header Halaman -->
    <div class="mb-6 flex flex-col gap-3 border-b border-white/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 class="font-display text-3xl font-bold text-ink-heading">
          Soundtrack Anime (OST)
        </h1>
        <p class="mt-1.5 max-w-2xl text-sm text-ink-muted">
          Temukan lagu pembuka (Opening), penutup (Ending), insert song, hingga komposisi BGM khusus anime.
        </p>
      </div>

      <p class="text-sm text-ink-muted tabular-nums">
        Menampilkan <strong class="text-ink-heading">{{ Number(pager.total_data || 0).toLocaleString('id-ID') }}</strong> lagu anime
      </p>
    </div>

    <!-- Bar Pencarian & Filter -->
    <form
      class="mb-8 rounded-2xl border border-white/10 bg-charcoal-elevated p-4 sm:p-5"
      @submit.prevent="applyFilters"
    >
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="relative lg:col-span-6">
          <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted" :stroke-width="1.75" />
          <input
            v-model="filters.q"
            type="text"
            placeholder="Cari judul lagu, anime, atau nama artis (contoh: Guren, LiSA, RADWIMPS)..."
            class="input-field !pl-10"
          />
        </div>

        <div class="lg:col-span-4">
          <select v-model="filters.usage_type" class="input-field" @change="applyFilters">
            <option v-for="opt in usageOptions" :key="opt.value" :value="opt.value">
              {{ opt.label }}
            </option>
          </select>
        </div>

        <div class="flex items-center gap-2 lg:col-span-2">
          <button type="submit" class="btn-primary flex-1 !px-3 text-xs">
            Cari OST
          </button>
          <button
            type="button"
            class="btn-secondary !px-3"
            title="Reset filter"
            @click="resetFilters"
          >
            <RotateCcw class="h-4 w-4" :stroke-width="1.75" />
          </button>
        </div>
      </div>
    </form>

    <!-- Error State -->
    <div v-if="errorMsg" class="rounded-2xl border border-crimson/40 bg-charcoal-elevated p-6 text-center text-sm text-rose-300">
      {{ errorMsg }}
    </div>

    <!-- Loading Skeleton -->
    <div v-else-if="loading" class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
      <div v-for="n in 9" :key="n" class="h-36 animate-pulse rounded-2xl bg-charcoal-elevated" />
    </div>

    <!-- Empty State -->
    <div
      v-else-if="items.length === 0"
      class="rounded-2xl border border-dashed border-white/15 bg-charcoal-elevated p-12 text-center"
    >
      <Disc3 class="mx-auto h-8 w-8 text-ink-muted" :stroke-width="1.5" />
      <p class="mt-2 font-display text-lg font-bold text-ink-heading">Tidak ada soundtrack anime ditemukan</p>
      <p class="mt-1 text-sm text-ink-muted">Coba ubah kata kunci pencarian atau pilih kategori pemakaian lagu lain.</p>
      <button type="button" class="btn-secondary mt-4 text-xs" @click="resetFilters">
        Reset Semua Filter
      </button>
    </div>

    <!-- Grid Katalog Soundtrack Anime -->
    <div v-else>
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
        <article
          v-for="(track, idx) in items"
          :key="track.track_id"
          class="card-lift stagger-card group flex h-full flex-col justify-between rounded-2xl border border-white/10 bg-charcoal-elevated p-4"
          :style="{ '--stagger-i': Math.min(idx, 8) }"
        >
          <div class="flex items-start gap-3.5">
            <!-- Cover Album / Poster -->
            <button
              type="button"
              class="relative h-20 w-20 shrink-0 overflow-hidden rounded-xl border border-white/10 bg-charcoal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson"
              @click="openTrackModal(track)"
            >
              <img
                :src="track.cover_image_url || track.poster_url || POSTER_FALLBACK_SVG"
                :alt="`Sampul ${track.track_title}`"
                loading="lazy"
                decoding="async"
                class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                @error="onPosterError"
              />
            </button>

            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-1.5">
                <span
                  class="rounded border px-1.5 py-0.5 font-mono text-[10px] font-semibold uppercase"
                  :class="getSoundtrackUsageBadge(track.usage_type).className"
                >
                  {{ getSoundtrackUsageBadge(track.usage_type).label }}
                  <template v-if="track.sequence_number">&nbsp;#{{ track.sequence_number }}</template>
                </span>
                <span
                  v-if="track.duration_ms"
                  class="inline-flex items-center gap-1 font-mono text-[10px] text-ink-muted tabular-nums"
                >
                  <Clock class="h-3 w-3" :stroke-width="1.75" />
                  {{ formatDurationMs(track.duration_ms) }}
                </span>
              </div>

              <button
                type="button"
                class="mt-1.5 block text-left font-display text-sm font-bold leading-snug text-ink-heading transition-colors hover:text-crimson"
                @click="openTrackModal(track)"
              >
                <span class="line-clamp-2">{{ track.track_title }}</span>
              </button>

              <p class="mt-1 line-clamp-1 text-xs text-ink-body">
                {{
                  track.artists && track.artists.length > 0
                    ? track.artists.map((a) => a.name).join(', ')
                    : track.artists_credits || 'Artis Anime'
                }}
              </p>

              <p class="mt-0.5 line-clamp-1 text-[11px] text-ink-muted">
                Anime: <span class="font-medium text-stone-300">{{ track.media_title }}</span>
                <span v-if="track.release_year" class="tabular-nums"> ({{ track.release_year }})</span>
              </p>
            </div>
          </div>

          <div class="mt-3.5 flex items-center justify-between gap-2 border-t border-white/10 pt-3 text-xs">
            <RouterLink
              v-if="track.anicine_anime_id"
              :to="`/anime/${track.anicine_anime_id}`"
              class="inline-flex items-center gap-1 font-semibold text-ambercine hover:text-amber-300"
            >
              Lihat Anime
              <ExternalLink class="h-3 w-3" :stroke-width="1.75" />
            </RouterLink>
            <span v-else class="text-[11px] text-ink-muted">
              {{ track.episode_context || 'OST Anime' }}
            </span>

            <button
              type="button"
              class="font-semibold text-rose-400 hover:text-rose-300"
              @click="openTrackModal(track)"
            >
              Detail Lagu &rarr;
            </button>
          </div>
        </article>
      </div>

      <!-- Paginasi -->
      <div
        v-if="pager.total_pages > 1"
        class="mt-8 flex flex-col items-center justify-between gap-3 border-t border-white/10 pt-6 sm:flex-row"
      >
        <p class="text-sm text-ink-muted tabular-nums">
          Halaman <strong class="text-ink-heading">{{ pager.current_page }}</strong> dari
          <strong class="text-ink-heading">{{ pager.total_pages }}</strong>
        </p>
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="btn-secondary"
            :disabled="pager.current_page <= 1"
            @click="goToPage(pager.current_page - 1)"
          >
            <ChevronLeft class="h-4 w-4" :stroke-width="1.75" />
            Sebelumnya
          </button>
          <button
            type="button"
            class="btn-secondary"
            :disabled="pager.current_page >= pager.total_pages"
            @click="goToPage(pager.current_page + 1)"
          >
            Berikutnya
            <ChevronRight class="h-4 w-4" :stroke-width="1.75" />
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Detail Soundtrack Anime -->
    <Transition name="modal-fade">
      <div
        v-if="selectedTrack"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
        @click.self="closeTrackModal"
      >
        <div class="max-h-[88vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-white/15 bg-charcoal-elevated p-5 shadow-2xl sm:p-6">
          <div class="flex items-start justify-between gap-4 border-b border-white/10 pb-4">
            <div class="flex items-start gap-4">
              <img
                :src="selectedTrack.cover_image_url || selectedTrack.poster_url || POSTER_FALLBACK_SVG"
                :alt="selectedTrack.track_title"
                class="h-20 w-20 shrink-0 rounded-xl border border-white/10 object-cover"
                @error="onPosterError"
              />
              <div>
                <span
                  class="inline-block rounded border px-2 py-0.5 font-mono text-[10px] font-semibold uppercase"
                  :class="getSoundtrackUsageBadge(selectedTrack.usage_type).className"
                >
                  {{ getSoundtrackUsageBadge(selectedTrack.usage_type).label }}
                  <template v-if="selectedTrack.sequence_number">&nbsp;#{{ selectedTrack.sequence_number }}</template>
                </span>
                <h2 class="mt-1.5 font-display text-xl font-bold text-ink-heading">
                  {{ selectedTrack.track_title }}
                </h2>
                <p class="mt-0.5 text-xs text-ink-muted">
                  {{ selectedTrack.media_title }}
                  <span v-if="selectedTrack.release_year" class="tabular-nums"> ({{ selectedTrack.release_year }})</span>
                  <span v-if="selectedTrack.duration_ms" class="tabular-nums"> &middot; {{ formatDurationMs(selectedTrack.duration_ms) }}</span>
                </p>
              </div>
            </div>
            <button
              type="button"
              class="rounded-lg p-1.5 text-ink-muted hover:bg-white/10 hover:text-white"
              aria-label="Tutup detail"
              @click="closeTrackModal"
            >
              <X class="h-5 w-5" :stroke-width="1.75" />
            </button>
          </div>

          <div class="mt-4 space-y-4 text-sm">
            <p v-if="selectedTrack.description" class="leading-relaxed text-ink-body">
              {{ selectedTrack.description }}
            </p>

            <dl class="grid grid-cols-1 gap-3 rounded-xl bg-charcoal/60 p-4 text-xs sm:grid-cols-2">
              <div>
                <dt class="font-mono uppercase text-ink-muted">Album</dt>
                <dd class="mt-0.5 font-medium text-ink-heading">{{ selectedTrack.album_name || '-' }}</dd>
              </div>
              <div>
                <dt class="font-mono uppercase text-ink-muted">Konteks Episode</dt>
                <dd class="mt-0.5 font-medium text-ink-heading">{{ selectedTrack.episode_context || selectedTrack.scene_context || '-' }}</dd>
              </div>
            </dl>

            <div v-if="detailLoading" class="flex items-center gap-2 text-xs text-ink-muted">
              <Loader2 class="h-4 w-4 animate-spin" />
              Memuat profil artis &amp; kemunculan adegan...
            </div>

            <template v-else>
              <div v-if="selectedTrack.artists && selectedTrack.artists.length > 0" class="space-y-2">
                <h3 class="inline-flex items-center gap-1.5 font-mono text-xs font-semibold uppercase text-ink-muted">
                  <User class="h-3.5 w-3.5 text-ambercine" :stroke-width="1.75" />
                  Artis &amp; Komposer
                </h3>
                <div class="space-y-2">
                  <div
                    v-for="(artist, idx) in selectedTrack.artists"
                    :key="artist.artist_id || idx"
                    class="flex items-start gap-3 rounded-xl border border-white/10 bg-charcoal/50 p-3 text-xs"
                  >
                    <img
                      v-if="artist.photo_url"
                      :src="artist.photo_url"
                      :alt="artist.name"
                      loading="lazy"
                      decoding="async"
                      class="h-10 w-10 shrink-0 rounded-full object-cover"
                      @error="(e) => (e.target.style.display = 'none')"
                    />
                    <div class="min-w-0">
                      <p class="font-bold text-ink-heading">
                        {{ artist.name }}
                        <span class="ml-1 font-mono text-[10px] font-normal text-ink-muted">({{ artist.role }})</span>
                      </p>
                      <p v-if="artist.short_description" class="mt-1 line-clamp-3 leading-relaxed text-ink-muted">
                        {{ artist.short_description }}
                      </p>
                    </div>
                  </div>
                </div>
              </div>

              <div v-if="selectedTrack.scene_appearances && selectedTrack.scene_appearances.length > 0" class="space-y-2">
                <h3 class="inline-flex items-center gap-1.5 font-mono text-xs font-semibold uppercase text-ink-muted">
                  <Film class="h-3.5 w-3.5 text-crimson" :stroke-width="1.75" />
                  Kemunculan Adegan
                </h3>
                <ul class="space-y-1.5 text-xs text-ink-body">
                  <li
                    v-for="(scene, idx) in selectedTrack.scene_appearances"
                    :key="scene.appearance_id || idx"
                    class="rounded-xl bg-charcoal/50 px-3.5 py-2.5"
                  >
                    <strong v-if="scene.episode_number" class="text-ink-heading">Episode {{ scene.episode_number }}: </strong>
                    {{ scene.scene_description }}
                  </li>
                </ul>
              </div>
            </template>

            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-4">
              <RouterLink
                v-if="selectedTrack.anicine_anime_id"
                :to="`/anime/${selectedTrack.anicine_anime_id}`"
                class="btn-primary text-xs"
                @click="closeTrackModal"
              >
                <Music class="h-3.5 w-3.5" :stroke-width="1.75" />
                Buka Halaman Anime di AniCine
              </RouterLink>
              <button type="button" class="btn-secondary text-xs" @click="closeTrackModal">
                Tutup
              </button>
            </div>
          </div>
        </div>
      </div>
    </Transition>
  </div>
</template>
