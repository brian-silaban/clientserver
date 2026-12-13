<script setup>
import { ref, reactive, onMounted, onBeforeUnmount, watch, nextTick } from 'vue';
import { useRoute, RouterLink } from 'vue-router';
import {
  ArrowLeft,
  Star,
  Film,
  Bookmark,
  Trash2,
  LogIn,
  Calendar,
  Clock,
  Tv,
  MessageSquare,
  Users,
  FileText,
  Music,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import ShowtimeTicketGroup from '@/components/ShowtimeTicketGroup.vue';
import LegalWatchPanel from '@/components/LegalWatchPanel.vue';
import AnimeReviewSection from '@/components/AnimeReviewSection.vue';
import AnimeTrailerPlayer from '@/components/AnimeTrailerPlayer.vue';
import AnimeCharactersGrid from '@/components/AnimeCharactersGrid.vue';
import AnimeRecommendationsStrip from '@/components/AnimeRecommendationsStrip.vue';
import AnimeSoundtrackSection from '@/components/AnimeSoundtrackSection.vue';
import { POSTER_FALLBACK_SVG, getScreeningBadge, onPosterError } from '@/utils/formatters';

const route = useRoute();
const auth = useAuthStore();
const toast = useToastStore();

const anime = ref(null);
const loading = ref(true);
const errorMsg = ref('');
const activeTab = ref('overview');
const soundtrackCount = ref(null);
const visitedTabs = reactive({
  soundtrack: false,
  reviews: false,
});
const recsSentinelRef = ref(null);
const recsReady = ref(false);
let recsObserver = null;

function setupRecsLazyObserver() {
  recsObserver?.disconnect();
  recsReady.value = false;

  if (typeof IntersectionObserver === 'undefined') {
    recsReady.value = true;
    return;
  }

  nextTick(() => {
    const el = recsSentinelRef.value;
    if (!el) {
      recsReady.value = true;
      return;
    }
    recsObserver = new IntersectionObserver(
      (entries) => {
        if (entries.some((e) => e.isIntersecting)) {
          recsReady.value = true;
          recsObserver?.disconnect();
        }
      },
      { rootMargin: '220px 0px' }
    );
    recsObserver.observe(el);
  });
}

watch(activeTab, (tab) => {
  if (tab === 'soundtrack') visitedTabs.soundtrack = true;
  if (tab === 'reviews') visitedTabs.reviews = true;
});

// State Watchlist Pribadi
const inWatchlist = ref(false);
const savingWatchlist = ref(false);
const watchlistForm = reactive({
  status_id: 6,
  watched_episodes: 0,
  score: 0,
});

const statusOptions = [
  { id: 1, label: 'Watching' },
  { id: 2, label: 'Completed' },
  { id: 3, label: 'On Hold' },
  { id: 4, label: 'Dropped' },
  { id: 6, label: 'Plan to Watch' },
];

async function loadDetail() {
  loading.value = true;
  errorMsg.value = '';
  activeTab.value = 'overview';
  soundtrackCount.value = null;
  visitedTabs.soundtrack = false;
  visitedTabs.reviews = false;
  try {
    const res = await http.get(`/anime/${route.params.id}`);
    anime.value = res.data;
    setupRecsLazyObserver();

    if (auth.isAuthenticated) {
      await loadWatchlistEntry(Number(route.params.id));
    }
  } catch (err) {
    errorMsg.value = err.message || 'Gagal memuat detail anime.';
  } finally {
    loading.value = false;
  }
}

async function loadWatchlistEntry(animeId) {
  try {
    const res = await http.get('/watchlist');
    const found = (res.data?.items || []).find((i) => Number(i.anime_id) === animeId);
    if (found) {
      inWatchlist.value = true;
      watchlistForm.status_id = Number(found.status_id);
      watchlistForm.watched_episodes = Number(found.watched_episodes);
      watchlistForm.score = Number(found.score);
    } else {
      inWatchlist.value = false;
      watchlistForm.status_id = 6;
      watchlistForm.watched_episodes = 0;
      watchlistForm.score = 0;
    }
  } catch {
    // Abaikan jika gagal memuat watchlist
  }
}

async function saveWatchlist() {
  savingWatchlist.value = true;
  try {
    const res = await http.put(`/watchlist/${anime.value.anime_id}`, {
      status_id: Number(watchlistForm.status_id),
      watched_episodes: Number(watchlistForm.watched_episodes),
      score: Number(watchlistForm.score),
    });
    inWatchlist.value = true;
    watchlistForm.watched_episodes = Number(res.data?.watched_episodes ?? watchlistForm.watched_episodes);
    toast.success('Daftar tontonan berhasil disimpan.');
    auth.refreshProfile();
  } catch (err) {
    const detail = err.errors ? Object.values(err.errors).join(' ') : err.message;
    toast.error(detail || 'Gagal menyimpan watchlist.');
  } finally {
    savingWatchlist.value = false;
  }
}

async function removeWatchlist() {
  savingWatchlist.value = true;
  try {
    await http.delete(`/watchlist/${anime.value.anime_id}`);
    inWatchlist.value = false;
    watchlistForm.status_id = 6;
    watchlistForm.watched_episodes = 0;
    watchlistForm.score = 0;
    toast.info('Anime dihapus dari daftar tontonan Anda.');
    auth.refreshProfile();
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus dari watchlist.');
  } finally {
    savingWatchlist.value = false;
  }
}

function handleSummaryUpdated(payload) {
  if (!anime.value) return;
  anime.value.community_score = payload.community_score;
  anime.value.community_review_count = payload.community_review_count;
}

function handleWatchlistScoreSynced(newRating) {
  if (inWatchlist.value) {
    watchlistForm.score = Number(newRating);
  }
}

watch(() => route.params.id, loadDetail);
onMounted(loadDetail);
onBeforeUnmount(() => {
  recsObserver?.disconnect();
});
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6">
      <RouterLink
        to="/anime"
        class="inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-crimson"
      >
        <ArrowLeft class="h-4 w-4" :stroke-width="1.75" />
        Kembali ke Daftar Anime
      </RouterLink>
    </div>

    <div v-if="loading" class="grid gap-8 lg:grid-cols-12">
      <div class="h-96 animate-pulse rounded-2xl bg-charcoal-elevated lg:col-span-7" />
      <div class="h-96 animate-pulse rounded-2xl bg-charcoal-elevated lg:col-span-5" />
    </div>

    <div v-else-if="errorMsg" class="rounded-2xl border border-crimson/40 bg-charcoal-elevated p-8 text-center text-sm text-crimson">
      {{ errorMsg }}
    </div>

    <template v-else-if="anime">
      <!-- Layout 2 Kolom Editorial Asimetris -->
      <div class="grid gap-8 lg:grid-cols-12">
        <!-- Kolom Kiri: Header Metadata + Tab Konten (Ringkasan & Trailer | Karakter & VA | Ulasan) -->
        <div v-reveal class="space-y-6 lg:col-span-7">
          <div class="ticket-card p-5 sm:p-6">
            <div class="flex flex-col gap-6 sm:flex-row">
              <img
                :src="anime.image_url || POSTER_FALLBACK_SVG"
                :alt="`Poster ${anime.title}`"
                class="aspect-[2/3] w-44 shrink-0 self-center rounded-xl object-cover shadow-md sm:self-start"
                @error="onPosterError"
              />

              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    v-if="anime.is_theatrical"
                    class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-semibold"
                    :class="getScreeningBadge(anime.screening_status).className"
                  >
                    <Film class="h-3.5 w-3.5" :stroke-width="1.75" />
                    {{ getScreeningBadge(anime.screening_status).label }} di Medan
                  </span>
                  <span
                    v-else-if="anime.status === 'Not yet aired'"
                    class="inline-flex items-center gap-1 rounded-md bg-ambercine px-2.5 py-1 text-xs font-semibold text-white"
                  >
                    Akan Datang
                  </span>
                  <span class="rounded-md bg-subtle px-2.5 py-1 text-xs font-semibold text-ink-body">
                    {{ anime.type_name || 'Anime' }}
                  </span>
                  <span v-if="anime.rating_code" class="rounded-md border border-white/10 px-2 py-1 font-mono text-xs text-ink-muted">
                    {{ anime.rating_code }}
                  </span>
                </div>

                <h1 class="mt-3 font-display text-2xl font-bold leading-tight text-ink-heading sm:text-3xl">
                  {{ anime.title }}
                </h1>
                <p class="mt-1 text-sm text-ink-muted">
                  {{ [anime.title_english, anime.title_japanese].filter(Boolean).join(' · ') || 'Judul Orisinal' }}
                </p>

                <!-- Metrik Utama -->
                <div class="mt-4 flex flex-wrap gap-2.5 text-xs tabular-nums">
                  <span class="inline-flex items-center gap-1 rounded-lg bg-ambercine-soft px-2.5 py-1.5 font-bold text-ambercine">
                    <Star class="h-3.5 w-3.5 fill-ambercine" :stroke-width="1.75" />
                    Skor {{ anime.score || '-' }}
                  </span>
                  <span class="inline-flex items-center gap-1 rounded-lg bg-crimson-soft px-2.5 py-1.5 font-bold text-crimson">
                    <MessageSquare class="h-3.5 w-3.5" :stroke-width="1.75" />
                    Komunitas
                    {{ anime.community_score !== null ? Number(anime.community_score).toFixed(2) : '–' }}
                    ({{ anime.community_review_count || 0 }})
                  </span>
                  <span class="inline-flex items-center gap-1 rounded-lg bg-subtle px-2.5 py-1.5 font-medium text-ink-heading">
                    <Tv class="h-3.5 w-3.5 text-ink-muted" :stroke-width="1.75" />
                    {{ anime.episodes || 0 }} Episode
                  </span>
                  <span v-if="anime.duration_min" class="inline-flex items-center gap-1 rounded-lg bg-subtle px-2.5 py-1.5 font-medium text-ink-heading">
                    <Clock class="h-3.5 w-3.5 text-ink-muted" :stroke-width="1.75" />
                    {{ anime.duration_min }} menit
                  </span>
                  <span v-if="anime.premiered_year" class="inline-flex items-center gap-1 rounded-lg bg-subtle px-2.5 py-1.5 font-medium text-ink-heading">
                    <Calendar class="h-3.5 w-3.5 text-ink-muted" :stroke-width="1.75" />
                    {{ [anime.premiered_season, anime.premiered_year].filter(Boolean).join(' ') }}
                  </span>
                </div>

                <!-- Genre & Studio -->
                <dl class="mt-5 grid grid-cols-1 gap-3 border-t border-white/10 pt-4 text-sm sm:grid-cols-2">
                  <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Genre</dt>
                    <dd class="mt-0.5 text-ink-heading">{{ anime.genres || '-' }}</dd>
                  </div>
                  <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Studio Produksi</dt>
                    <dd class="mt-0.5 text-ink-heading">{{ anime.studios || '-' }}</dd>
                  </div>
                </dl>
              </div>
            </div>
          </div>

          <!-- Navigasi Tab Konten Detail (Ringkasan & Trailer | Karakter & Pengisi Suara | Ulasan) -->
          <div class="flex flex-wrap gap-1.5 rounded-2xl border border-white/10 bg-charcoal-elevated p-1.5 text-xs font-semibold">
            <button
              type="button"
              class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-3.5 py-2.5 transition-colors"
              :class="
                activeTab === 'overview'
                  ? 'bg-crimson text-white shadow-sm'
                  : 'text-ink-muted hover:bg-subtle hover:text-ink-heading'
              "
              @click="activeTab = 'overview'"
            >
              <FileText class="h-3.5 w-3.5" :stroke-width="1.75" />
              Sinopsis &amp; Trailer
            </button>
            <button
              type="button"
              class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-3.5 py-2.5 transition-colors"
              :class="
                activeTab === 'characters'
                  ? 'bg-crimson text-white shadow-sm'
                  : 'text-ink-muted hover:bg-subtle hover:text-ink-heading'
              "
              @click="activeTab = 'characters'"
            >
              <Users class="h-3.5 w-3.5" :stroke-width="1.75" />
              Karakter ({{ (anime.characters || []).length }})
            </button>
            <button
              type="button"
              class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-3.5 py-2.5 transition-colors"
              :class="
                activeTab === 'soundtrack'
                  ? 'bg-crimson text-white shadow-sm'
                  : 'text-ink-muted hover:bg-subtle hover:text-ink-heading'
              "
              @click="activeTab = 'soundtrack'"
            >
              <Music class="h-3.5 w-3.5" :stroke-width="1.75" />
              OST<template v-if="soundtrackCount !== null">&nbsp;({{ soundtrackCount }})</template>
            </button>
            <button
              type="button"
              class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-3.5 py-2.5 transition-colors"
              :class="
                activeTab === 'reviews'
                  ? 'bg-crimson text-white shadow-sm'
                  : 'text-ink-muted hover:bg-subtle hover:text-ink-heading'
              "
              @click="activeTab = 'reviews'"
            >
              <MessageSquare class="h-3.5 w-3.5" :stroke-width="1.75" />
              Ulasan ({{ anime.community_review_count || 0 }})
            </button>
          </div>

          <!-- Tab 1: Sinopsis Bahasa Indonesia, Trailer Resmi, & Watchlist -->
          <div v-if="activeTab === 'overview'" class="tab-panel-in space-y-6">
            <section class="ticket-card p-5 sm:p-6">
              <h2 class="font-display text-lg font-bold text-ink-heading">Sinopsis Cerita</h2>
              <p class="mt-2.5 whitespace-pre-line text-sm leading-relaxed text-ink-body">
                {{ anime.synopsis || anime.background || 'Sinopsis lengkap untuk judul anime ini belum tersedia.' }}
              </p>

              <div v-if="anime.synopsis && anime.background" class="mt-5 border-t border-white/10 pt-4">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Catatan Tambahan</h3>
                <p class="mt-1.5 text-xs leading-relaxed text-ink-muted">
                  {{ anime.background }}
                </p>
              </div>
            </section>

            <!-- Pemutar Trailer Resmi YouTube -->
            <div v-reveal>
              <AnimeTrailerPlayer
                :anime-title="anime.title"
                :youtube-id="anime.trailer_youtube_id"
              />
            </div>

            <!-- Panel Interaksi Watchlist (Wajib Login) -->
            <div v-reveal="60" class="ticket-card p-5 sm:p-6">
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                  <Bookmark class="h-4 w-4 text-crimson" :stroke-width="1.75" />
                  <h2 class="font-display text-lg font-bold text-ink-heading">Daftar Tontonan Pribadi</h2>
                </div>
                <span v-if="inWatchlist" class="rounded-md bg-emeraldok-soft px-2.5 py-1 text-xs font-semibold text-emeraldok">
                  Tersimpan di Daftar Anda
                </span>
              </div>

              <div v-if="!auth.isAuthenticated" class="mt-4 flex flex-col items-start justify-between gap-3 rounded-xl bg-subtle/70 p-4 sm:flex-row sm:items-center">
                <p class="text-sm text-ink-body">
                  Masuk atau daftar akun terlebih dahulu untuk mencatat progres episode dan skor pribadi anime ini.
                </p>
                <RouterLink
                  :to="{ name: 'login', query: { redirect: route.fullPath } }"
                  class="btn-primary shrink-0"
                >
                  <LogIn class="h-4 w-4" :stroke-width="1.75" />
                  Masuk Akun
                </RouterLink>
              </div>

              <form v-else class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-12" @submit.prevent="saveWatchlist">
                <div class="sm:col-span-5">
                  <label class="mb-1 block text-xs font-semibold text-ink-muted">Status Tontonan</label>
                  <select v-model.number="watchlistForm.status_id" class="input-field">
                    <option v-for="opt in statusOptions" :key="opt.id" :value="opt.id">
                      {{ opt.label }}
                    </option>
                  </select>
                </div>

                <div class="sm:col-span-3">
                  <label class="mb-1 block text-xs font-semibold text-ink-muted">
                    Episode (maks {{ anime.episodes || '∞' }})
                  </label>
                  <input
                    v-model.number="watchlistForm.watched_episodes"
                    type="number"
                    min="0"
                    :max="anime.episodes > 0 ? anime.episodes : undefined"
                    class="input-field tabular-nums"
                  />
                </div>

                <div class="sm:col-span-4">
                  <label class="mb-1 block text-xs font-semibold text-ink-muted">Skor Pribadi (0–10)</label>
                  <input
                    v-model.number="watchlistForm.score"
                    type="number"
                    min="0"
                    max="10"
                    class="input-field tabular-nums"
                  />
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-1 sm:col-span-12">
                  <button type="submit" v-tester-lock class="btn-primary" :disabled="savingWatchlist">
                    <Bookmark class="h-4 w-4" :stroke-width="1.75" />
                    {{ inWatchlist ? 'Perbarui Watchlist' : 'Simpan ke Watchlist' }}
                  </button>
                  <button
                    v-if="inWatchlist"
                    type="button"
                    v-tester-lock
                    class="btn-secondary text-crimson hover:bg-crimson-soft/40"
                    :disabled="savingWatchlist"
                    @click="removeWatchlist"
                  >
                    <Trash2 class="h-4 w-4" :stroke-width="1.75" />
                    Hapus
                  </button>
                </div>
              </form>
            </div>
          </div>

          <!-- Tab 2: Karakter & Pengisi Suara -->
          <div v-if="activeTab === 'characters'" class="tab-panel-in">
            <AnimeCharactersGrid :characters="anime.characters || []" />
          </div>

          <!-- Tab 3: Soundtrack Anime (Lazy Load saat tab dibuka pertama kali) -->
          <div
            v-if="visitedTabs.soundtrack"
            v-show="activeTab === 'soundtrack'"
            :class="{ 'tab-panel-in': activeTab === 'soundtrack' }"
          >
            <AnimeSoundtrackSection
              :anime-id="anime.anime_id"
              @loaded="soundtrackCount = $event"
            />
          </div>

          <!-- Tab 4: Rating & Ulasan Komunitas (Lazy Load saat tab dibuka pertama kali) -->
          <div
            v-if="visitedTabs.reviews"
            v-show="activeTab === 'reviews'"
            :class="{ 'tab-panel-in': activeTab === 'reviews' }"
          >
            <AnimeReviewSection
              :anime-id="anime.anime_id"
              @summary-updated="handleSummaryUpdated"
              @watchlist-score-synced="handleWatchlistScoreSynced"
            />
          </div>
        </div>

        <!-- Kolom Kanan: Panduan "Tonton di Mana?" (Streaming Legal + Bioskop Medan) -->
        <div class="space-y-6 lg:col-span-5">
          <div>
            <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
              Panduan Menonton
            </p>
            <h2 class="mt-0.5 font-display text-xl font-bold text-ink-heading">
              Tonton di Mana?
            </h2>
          </div>

          <!-- 1. Tautan Streaming Legal Resmi -->
          <LegalWatchPanel
            :anime-title="anime.title"
            :streaming-links="anime.streaming_links || []"
            :fallback-searches="anime.fallback_watch_searches || []"
            :airing-status="anime.status || ''"
            :screening-status="anime.screening_status || null"
          />

          <!-- 2. Jadwal Tayang Bioskop Medan -->
          <div v-reveal class="space-y-3">
            <div class="flex items-center justify-between">
              <h3 class="font-display text-lg font-bold text-ink-heading">
                Jadwal Bioskop Medan
              </h3>
              <span
                v-if="anime.is_theatrical"
                class="rounded-md bg-emeraldok-soft px-2.5 py-1 text-xs font-semibold text-emeraldok"
              >
                Aktif di Medan
              </span>
            </div>

            <div
              v-if="!anime.is_theatrical"
              class="rounded-2xl border border-dashed border-white/15 bg-charcoal-elevated p-5 text-sm text-ink-body"
            >
              <p class="font-display text-base font-bold text-ink-heading">Tidak Sedang Tayang di Bioskop</p>
              <p class="mt-1.5 text-xs leading-relaxed text-ink-muted">
                <strong>{{ anime.title }}</strong> saat ini tidak terjadwal di bioskop Medan. Gunakan tautan platform tonton legal di atas atau lihat daftar film anime yang sedang tayang di layar lebar Medan.
              </p>
              <RouterLink to="/bioskop" class="btn-secondary mt-3.5 text-xs">
                <Film class="h-4 w-4" :stroke-width="1.75" />
                Lihat Anime di Bioskop Medan
              </RouterLink>
            </div>

            <div v-else class="space-y-3">
              <p v-if="anime.release_note" class="rounded-xl border border-amber-500/30 bg-ambercine-soft/60 px-4 py-3 text-xs font-medium text-amber-200">
                {{ anime.release_note }}
              </p>
              <ShowtimeTicketGroup
                :showtimes="anime.cinema_showtimes || []"
                :screening-status="anime.screening_status"
              />
            </div>
          </div>

          <!-- 3. Rekomendasi Anime Serupa (Lazy Render saat mendekati viewport + Scroll Reveal) -->
          <div ref="recsSentinelRef" v-reveal="80">
            <AnimeRecommendationsStrip
              v-if="recsReady"
              :recommendations="anime.recommendations || []"
              variant="sidebar"
            />
            <div v-else class="h-48 animate-pulse rounded-2xl bg-charcoal-elevated" />
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
