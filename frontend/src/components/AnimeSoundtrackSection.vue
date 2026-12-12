<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Music,
  Disc3,
  Clock,
  ChevronDown,
  ChevronUp,
  Volume2,
  Sparkles,
  User,
  Film,
  Loader2,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import {
  POSTER_FALLBACK_SVG,
  formatDurationMs,
  getSoundtrackUsageBadge,
  onPosterError,
} from '@/utils/formatters';

const props = defineProps({
  animeId: {
    type: [Number, String],
    required: true,
  },
});

const emit = defineEmits(['loaded']);

const auth = useAuthStore();
const toast = useToastStore();

const loading = ref(true);
const errorMsg = ref('');
const soundtrackData = ref(null);
const activeFilter = ref('ALL');

// State detail tambahan (kemunculan adegan & profil artis) yang dimuat lazy saat kartu dibuka
const expandedTrackId = ref(null);
const detailCache = ref({});
const detailLoadingId = ref(null);

// State pemutar audio preview terproteksi (hanya bila server backend memiliki kredensial partner)
const playingTrackId = ref(null);
const audioLoadingId = ref(null);
const audioUrlByTrack = ref({});

const tracks = computed(() => soundtrackData.value?.soundtracks || []);

const usageCounts = computed(() => {
  const counts = { ALL: tracks.value.length, OPENING: 0, ENDING: 0, INSERT: 0, BGM: 0 };
  for (const t of tracks.value) {
    if (t.usage_type === 'OPENING') counts.OPENING += 1;
    else if (t.usage_type === 'ENDING') counts.ENDING += 1;
    else if (t.usage_type === 'INSERT_SONG' || t.usage_type === 'THEME_SONG') counts.INSERT += 1;
    else counts.BGM += 1;
  }
  return counts;
});

const filteredTracks = computed(() => {
  if (activeFilter.value === 'ALL') return tracks.value;
  if (activeFilter.value === 'OPENING') return tracks.value.filter((t) => t.usage_type === 'OPENING');
  if (activeFilter.value === 'ENDING') return tracks.value.filter((t) => t.usage_type === 'ENDING');
  if (activeFilter.value === 'INSERT') {
    return tracks.value.filter((t) => t.usage_type === 'INSERT_SONG' || t.usage_type === 'THEME_SONG');
  }
  return tracks.value.filter(
    (t) => !['OPENING', 'ENDING', 'INSERT_SONG', 'THEME_SONG'].includes(t.usage_type)
  );
});

async function loadSoundtracks() {
  if (!props.animeId) return;
  loading.value = true;
  errorMsg.value = '';
  activeFilter.value = 'ALL';
  expandedTrackId.value = null;

  try {
    const res = await http.get(`/anime/${props.animeId}/soundtracks`);
    soundtrackData.value = res.data || { total: 0, soundtracks: [] };
    emit('loaded', Number(soundtrackData.value?.total || 0));
  } catch (err) {
    errorMsg.value = err.message || 'Gagal memuat daftar soundtrack anime.';
    emit('loaded', 0);
  } finally {
    loading.value = false;
  }
}

async function toggleTrackDetail(track) {
  if (expandedTrackId.value === track.track_id) {
    expandedTrackId.value = null;
    return;
  }

  expandedTrackId.value = track.track_id;
  if (detailCache.value[track.track_id]) return;

  const key = track.slug || String(track.track_id);
  detailLoadingId.value = track.track_id;
  try {
    const res = await http.get(`/soundtracks/${encodeURIComponent(key)}`);
    if (res.data) {
      detailCache.value = { ...detailCache.value, [track.track_id]: res.data };
    }
  } catch {
    // Tetap tampilkan metadata dasar yang sudah ada
  } finally {
    detailLoadingId.value = null;
  }
}

async function requestAudioPreview(track) {
  if (!auth.isAuthenticated) {
    toast.info('Silakan masuk akun terlebih dahulu untuk memutar pratinjau audio soundtrack.');
    return;
  }

  if (audioUrlByTrack.value[track.track_id]) {
    playingTrackId.value = playingTrackId.value === track.track_id ? null : track.track_id;
    return;
  }

  const key = track.slug || String(track.track_id);
  audioLoadingId.value = track.track_id;
  try {
    const res = await http.get(`/soundtracks/${encodeURIComponent(key)}/audio`, {
      cacheTtlMs: 0,
    });
    const audioUrl = res.data?.audio_url;
    if (audioUrl) {
      audioUrlByTrack.value = { ...audioUrlByTrack.value, [track.track_id]: audioUrl };
      playingTrackId.value = track.track_id;
    } else {
      toast.info('Audio preview belum tersedia untuk lagu ini.');
    }
  } catch (err) {
    toast.info(err.message || 'Pratinjau audio saat ini belum tersedia untuk lagu ini.');
  } finally {
    audioLoadingId.value = null;
  }
}

watch(() => props.animeId, loadSoundtracks);
onMounted(loadSoundtracks);
</script>

<template>
  <section class="ticket-card p-5 sm:p-6">
    <!-- Header Seksi Soundtrack -->
    <div class="flex flex-col gap-3 border-b border-white/10 pb-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p class="inline-flex items-center gap-1.5 font-mono text-[11px] font-semibold uppercase tracking-wider text-crimson">
          <Music class="h-3.5 w-3.5" :stroke-width="2" />
          Arsip Nada Anime
        </p>
        <h2 class="mt-1 font-display text-lg font-bold text-ink-heading">
          Soundtrack &amp; Lagu Tema (OST)
        </h2>
        <p class="mt-0.5 text-xs text-ink-muted">
          Daftar lagu pembuka, penutup, insert song, hingga BGM resmi khusus judul anime ini.
        </p>
      </div>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading" class="mt-4 space-y-3">
      <div v-for="n in 4" :key="n" class="h-20 animate-pulse rounded-xl bg-charcoal" />
    </div>

    <!-- Error State -->
    <div
      v-else-if="errorMsg"
      class="mt-4 rounded-xl border border-crimson/40 bg-crimson-soft/30 p-5 text-center text-xs text-rose-200"
    >
      {{ errorMsg }}
    </div>

    <!-- Empty State -->
    <div
      v-else-if="tracks.length === 0"
      class="mt-4 rounded-xl border border-dashed border-white/15 bg-charcoal/50 p-8 text-center"
    >
      <Disc3 class="mx-auto h-7 w-7 text-ink-muted" :stroke-width="1.5" />
      <p class="mt-2 font-display text-base font-bold text-ink-heading">
        Belum Ada Data Soundtrack Terdaftar
      </p>
      <p class="mx-auto mt-1 max-w-md text-xs leading-relaxed text-ink-muted">
        Judul anime ini belum memiliki daftar lagu yang tersedia. Anda tetap dapat melihat ribuan OST anime lainnya di halaman Soundtrack.
      </p>
      <RouterLink to="/soundtrack" class="btn-secondary mt-4 text-xs">
        <Music class="h-3.5 w-3.5" :stroke-width="1.75" />
        Lihat Soundtrack Anime Lainnya
      </RouterLink>
    </div>

    <!-- Konten Daftar Soundtrack -->
    <div v-else class="mt-4 space-y-4">
      <!-- Bar Filter Kategori Pemakaian Lagu -->
      <div class="flex flex-wrap items-center gap-1.5 text-xs font-semibold tabular-nums">
        <button
          type="button"
          class="rounded-lg px-3 py-1.5 transition-colors"
          :class="activeFilter === 'ALL' ? 'bg-crimson text-white' : 'bg-subtle text-ink-muted hover:text-ink-heading'"
          @click="activeFilter = 'ALL'"
        >
          Semua ({{ usageCounts.ALL }})
        </button>
        <button
          v-if="usageCounts.OPENING > 0"
          type="button"
          class="rounded-lg px-3 py-1.5 transition-colors"
          :class="activeFilter === 'OPENING' ? 'bg-crimson text-white' : 'bg-subtle text-ink-muted hover:text-ink-heading'"
          @click="activeFilter = 'OPENING'"
        >
          Opening ({{ usageCounts.OPENING }})
        </button>
        <button
          v-if="usageCounts.ENDING > 0"
          type="button"
          class="rounded-lg px-3 py-1.5 transition-colors"
          :class="activeFilter === 'ENDING' ? 'bg-crimson text-white' : 'bg-subtle text-ink-muted hover:text-ink-heading'"
          @click="activeFilter = 'ENDING'"
        >
          Ending ({{ usageCounts.ENDING }})
        </button>
        <button
          v-if="usageCounts.INSERT > 0"
          type="button"
          class="rounded-lg px-3 py-1.5 transition-colors"
          :class="activeFilter === 'INSERT' ? 'bg-crimson text-white' : 'bg-subtle text-ink-muted hover:text-ink-heading'"
          @click="activeFilter = 'INSERT'"
        >
          Theme &amp; Insert ({{ usageCounts.INSERT }})
        </button>
        <button
          v-if="usageCounts.BGM > 0"
          type="button"
          class="rounded-lg px-3 py-1.5 transition-colors"
          :class="activeFilter === 'BGM' ? 'bg-crimson text-white' : 'bg-subtle text-ink-muted hover:text-ink-heading'"
          @click="activeFilter = 'BGM'"
        >
          BGM &amp; OST ({{ usageCounts.BGM }})
        </button>
      </div>

      <!-- Daftar Track (Editorial Divide-Y Tanpa Nested Card Berat) -->
      <div class="divide-y divide-white/10 rounded-xl border border-white/10 bg-charcoal/50">
        <article
          v-for="track in filteredTracks"
          :key="track.track_id"
          class="p-3.5 transition-colors hover:bg-white/[0.02] sm:p-4"
        >
          <div class="flex items-start gap-3.5">
            <!-- Cover Album / Artwork -->
            <div class="relative h-14 w-14 shrink-0 overflow-hidden rounded-lg border border-white/10 bg-charcoal">
              <img
                :src="track.cover_image_url || POSTER_FALLBACK_SVG"
                :alt="`Sampul ${track.track_title}`"
                loading="lazy"
                decoding="async"
                class="h-full w-full object-cover"
                @error="onPosterError"
              />
            </div>

            <!-- Metadata Utama Lagu -->
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-1.5">
                <span
                  class="inline-flex items-center rounded border px-1.5 py-0.5 font-mono text-[10px] font-semibold uppercase"
                  :class="getSoundtrackUsageBadge(track.usage_type).className"
                >
                  {{ getSoundtrackUsageBadge(track.usage_type).label }}
                  <template v-if="track.sequence_number">&nbsp;#{{ track.sequence_number }}</template>
                </span>
                <span
                  v-if="track.episode_context"
                  class="rounded bg-subtle px-2 py-0.5 text-[10px] font-medium text-ink-muted"
                >
                  {{ track.episode_context }}
                </span>
                <span
                  v-if="track.duration_ms"
                  class="inline-flex items-center gap-1 font-mono text-[11px] text-ink-muted tabular-nums"
                >
                  <Clock class="h-3 w-3" :stroke-width="1.75" />
                  {{ formatDurationMs(track.duration_ms) }}
                </span>
              </div>

              <h3 class="mt-1 text-sm font-bold leading-snug text-ink-heading">
                {{ track.track_title }}
              </h3>

              <p class="mt-0.5 text-xs text-ink-body">
                <template v-if="track.artists && track.artists.length > 0">
                  {{ track.artists.map((a) => a.name).filter(Boolean).join(', ') }}
                </template>
                <template v-else-if="track.artists_credits">
                  {{ track.artists_credits }}
                </template>
                <template v-else>
                  Artis / Komposer Resmi
                </template>
                <span v-if="track.album_name" class="text-ink-muted"> &middot; {{ track.album_name }}</span>
              </p>

              <!-- Aksi Ringkas -->
              <div class="mt-2.5 flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg border border-white/10 bg-subtle/70 px-2.5 py-1 text-[11px] font-medium text-ink-body transition-colors hover:border-white/25 hover:text-white"
                  @click="toggleTrackDetail(track)"
                >
                  <ChevronUp v-if="expandedTrackId === track.track_id" class="h-3.5 w-3.5" :stroke-width="1.75" />
                  <ChevronDown v-else class="h-3.5 w-3.5" :stroke-width="1.75" />
                  {{ expandedTrackId === track.track_id ? 'Tutup Detail' : 'Info & Adegan' }}
                </button>

                <button
                  v-if="track.has_full_audio && soundtrackData?.audio_proxy_configured"
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg border border-crimson/40 bg-crimson/15 px-2.5 py-1 text-[11px] font-semibold text-rose-200 transition-colors hover:bg-crimson hover:text-white"
                  :disabled="audioLoadingId === track.track_id"
                  @click="requestAudioPreview(track)"
                >
                  <Loader2 v-if="audioLoadingId === track.track_id" class="h-3 w-3 animate-spin" />
                  <Volume2 v-else class="h-3 w-3" :stroke-width="1.75" />
                  {{ playingTrackId === track.track_id ? 'Sembunyikan Audio' : 'Putar Pratinjau' }}
                </button>
              </div>

              <!-- Pemutar Audio Inline (Jika tersedia) -->
              <div v-if="playingTrackId === track.track_id && audioUrlByTrack[track.track_id]" class="mt-3">
                <audio
                  :src="audioUrlByTrack[track.track_id]"
                  controls
                  preload="none"
                  class="h-9 w-full max-w-md"
                />
              </div>

              <!-- Panel Detail Ekspansi (Deskripsi, Artis & Kemunculan Adegan) -->
              <div
                v-if="expandedTrackId === track.track_id"
                class="mt-3 space-y-3 border-t border-dashed border-white/10 pt-3 text-xs"
              >
                <p v-if="track.description" class="leading-relaxed text-ink-body">
                  {{ track.description }}
                </p>

                <div v-if="detailLoadingId === track.track_id" class="flex items-center gap-2 text-ink-muted">
                  <Loader2 class="h-3.5 w-3.5 animate-spin" />
                  Memuat detail kemunculan adegan...
                </div>

                <template v-else>
                  <!-- Daftar Artis / Komposer -->
                  <div v-if="(detailCache[track.track_id]?.artists || track.artists || []).length > 0" class="space-y-2">
                    <p class="inline-flex items-center gap-1 font-mono text-[10px] font-semibold uppercase tracking-wider text-ink-muted">
                      <User class="h-3 w-3 text-ambercine" :stroke-width="1.75" />
                      Kredit Artis &amp; Komposer
                    </p>
                    <div class="flex flex-wrap gap-2">
                      <div
                        v-for="(artist, idx) in (detailCache[track.track_id]?.artists || track.artists)"
                        :key="artist.artist_id || idx"
                        class="flex items-center gap-2 rounded-lg border border-white/10 bg-charcoal-elevated px-2.5 py-1.5"
                      >
                        <img
                          v-if="artist.photo_url"
                          :src="artist.photo_url"
                          :alt="artist.name"
                          loading="lazy"
                          decoding="async"
                          class="h-6 w-6 rounded-full object-cover"
                          @error="(e) => (e.target.style.display = 'none')"
                        />
                        <div class="min-w-0">
                          <p class="font-semibold text-ink-heading">{{ artist.name }}</p>
                          <p class="font-mono text-[10px] text-ink-muted">{{ artist.role }}</p>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Kemunculan Adegan -->
                  <div
                    v-if="(detailCache[track.track_id]?.scene_appearances || []).length > 0"
                    class="space-y-1.5"
                  >
                    <p class="inline-flex items-center gap-1 font-mono text-[10px] font-semibold uppercase tracking-wider text-ink-muted">
                      <Film class="h-3 w-3 text-crimson" :stroke-width="1.75" />
                      Kemunculan di Episode / Adegan
                    </p>
                    <ul class="space-y-1 text-ink-body">
                      <li
                        v-for="(scene, idx) in detailCache[track.track_id].scene_appearances"
                        :key="scene.appearance_id || idx"
                        class="flex items-start gap-2 rounded-lg bg-charcoal-elevated px-3 py-2"
                      >
                        <Sparkles class="mt-0.5 h-3 w-3 shrink-0 text-ambercine" :stroke-width="1.75" />
                        <span>
                          <strong v-if="scene.episode_number" class="text-ink-heading">Ep. {{ scene.episode_number }}: </strong>
                          {{ scene.scene_description }}
                        </span>
                      </li>
                    </ul>
                  </div>
                  <p v-else-if="track.scene_context" class="text-ink-muted">
                    Konteks penayangan: {{ track.scene_context }}
                  </p>
                </template>
              </div>
            </div>
          </div>
        </article>
      </div>
    </div>
  </section>
</template>
