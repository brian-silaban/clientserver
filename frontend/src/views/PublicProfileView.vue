<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import {
  MapPin,
  Calendar,
  Flag,
  Star,
  ThumbsUp,
  MessageSquare,
  Edit3,
  AlertTriangle,
  Eye,
  X,
  ArrowLeft,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import {
  RANK_TIERS,
  PROFILE_REPORT_REASONS,
  getRankMeta,
  formatDateId,
  formatDateTimeId,
  onPosterError,
  POSTER_FALLBACK_SVG,
} from '@/utils/formatters';
import UserAvatar from '@/components/UserAvatar.vue';
import RankBadge from '@/components/RankBadge.vue';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const toast = useToastStore();

const loading = ref(true);
const notFoundMessage = ref('');
const profile = ref(null);
const stats = ref({ total_reviews: 0, avg_rating_given: null, helpful_received: 0 });
const reviews = ref([]);
const revealedSpoilers = reactive({});

const reportModal = reactive({
  open: false,
  reason: 'INAPPROPRIATE_AVATAR',
  detail: '',
  submitting: false,
});

const isOwnProfile = computed(() => {
  return (
    auth.isAuthenticated &&
    profile.value &&
    Number(auth.user?.user_id) === Number(profile.value.user_id)
  );
});

const rankInfo = computed(() => profile.value?.rank_info || null);
const rankMeta = computed(() =>
  getRankMeta(profile.value?.level || 1, profile.value?.rank_key || '')
);
const nextTier = computed(() => {
  if (!rankInfo.value || rankInfo.value.is_max_rank) return null;
  return RANK_TIERS.find((t) => t.level === rankInfo.value.level + 1) || null;
});

async function loadPublicProfile() {
  loading.value = true;
  notFoundMessage.value = '';
  try {
    const username = encodeURIComponent(String(route.params.username || ''));
    const res = await http.get(`/users/${username}`);
    profile.value = res.data?.profile || null;
    stats.value = res.data?.stats || stats.value;
    reviews.value = res.data?.reviews || [];
    if (profile.value?.username) {
      document.title = `${profile.value.username} | Profil AniCine`;
    }
  } catch (err) {
    profile.value = null;
    notFoundMessage.value = err.message || 'Profil pengguna tidak ditemukan.';
  } finally {
    loading.value = false;
  }
}

function openReportModal() {
  if (!auth.isAuthenticated) {
    toast.info('Masuk ke akun terlebih dahulu untuk melaporkan profil.');
    router.push({ name: 'login', query: { redirect: route.fullPath } });
    return;
  }
  reportModal.reason = 'INAPPROPRIATE_AVATAR';
  reportModal.detail = '';
  reportModal.open = true;
}

async function submitProfileReport() {
  if (!profile.value) return;
  reportModal.submitting = true;
  try {
    await http.post(`/users/${encodeURIComponent(profile.value.username)}/report`, {
      reason: reportModal.reason,
      detail: reportModal.detail.trim(),
    });
    toast.success('Laporan profil telah diterima dan akan ditinjau oleh admin.');
    reportModal.open = false;
  } catch (err) {
    toast.error(err.message || 'Gagal mengirim laporan profil.');
  } finally {
    reportModal.submitting = false;
  }
}

watch(
  () => route.params.username,
  () => {
    loadPublicProfile();
  }
);

onMounted(loadPublicProfile);
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
    <div v-if="loading" class="space-y-5">
      <div class="h-52 animate-pulse rounded-2xl bg-charcoal-elevated" />
      <div class="h-64 animate-pulse rounded-2xl bg-charcoal-elevated" />
    </div>

    <div
      v-else-if="notFoundMessage || !profile"
      class="ticket-card p-10 text-center"
    >
      <h1 class="font-display text-2xl font-bold text-ink-heading">Profil Tidak Ditemukan</h1>
      <p class="mt-2 text-sm text-ink-muted">{{ notFoundMessage }}</p>
      <RouterLink to="/anime" class="btn-secondary mt-5 inline-flex">
        <ArrowLeft class="h-4 w-4" :stroke-width="1.75" />
        Kembali ke Daftar Anime
      </RouterLink>
    </div>

    <div v-else class="space-y-6">
      <!-- Kartu Profil Publik -->
      <section
        v-reveal
        class="ticket-card p-5 sm:p-7"
        :class="{ 'sovereign-profile-card': Number(profile.level) === 10 }"
      >
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
          <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
            <UserAvatar
              :username="profile.username"
              :avatar-url="profile.avatar_url || ''"
              :level="profile.level"
              :rank-key="profile.rank_key"
              :is-admin="Boolean(profile.is_admin)"
              size="xl"
            />
            <div>
              <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-display text-2xl font-bold text-ink-heading sm:text-3xl">
                  {{ profile.username }}
                </h1>
                <RankBadge
                  :level="profile.level"
                  :rank-key="profile.rank_key"
                  :rank-title="profile.rank_title"
                  :is-admin="Boolean(profile.is_admin)"
                  size="md"
                />
              </div>

              <p
                v-if="profile.bio"
                class="mt-2 max-w-xl whitespace-pre-line text-sm leading-relaxed text-ink-body"
              >
                {{ profile.bio }}
              </p>
              <p v-else class="mt-2 text-xs italic text-ink-muted">
                Pengguna ini belum menuliskan bio singkat.
              </p>

              <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-muted">
                <span v-if="profile.location" class="inline-flex items-center gap-1">
                  <MapPin class="h-3.5 w-3.5 text-crimson" :stroke-width="1.75" />
                  {{ profile.location }}
                </span>
                <span v-if="profile.join_date" class="inline-flex items-center gap-1">
                  <Calendar class="h-3.5 w-3.5 text-ambercine" :stroke-width="1.75" />
                  Bergabung {{ formatDateId(profile.join_date) }}
                </span>
              </div>
            </div>
          </div>

          <div class="flex shrink-0 items-center gap-2">
            <RouterLink v-if="isOwnProfile" to="/profil" class="btn-primary !py-2 text-xs">
              <Edit3 class="h-3.5 w-3.5" :stroke-width="1.75" />
              Edit Profil Saya
            </RouterLink>
            <button
              v-else
              type="button"
              class="btn-secondary !py-2 text-xs text-rose-300 hover:bg-crimson-soft/40"
              @click="openReportModal"
            >
              <Flag class="h-3.5 w-3.5" :stroke-width="1.75" />
              Laporkan Profil
            </button>
          </div>
        </div>

        <!-- Progres Level & Statistik -->
        <div class="mt-6 rounded-xl border border-white/10 bg-charcoal/70 p-4 sm:p-5">
          <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
              <p class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Level &amp; Kontribusi</p>
              <p v-if="Number(profile.level) === 10" class="mt-1 font-display text-lg font-bold">
                <span class="sovereign-text">Lv. 10 Eternal Sovereign</span>
                <span class="font-sans text-xs font-medium text-amber-200/85">
                  · Gelar Eksklusif Pendiri AniCine
                </span>
              </p>
              <p v-else class="mt-1 font-display text-lg font-bold text-ink-heading tabular-nums">
                {{ profile.xp }} XP
                <span v-if="rankInfo && !rankInfo.is_max_rank" class="font-sans text-xs font-normal text-ink-muted">
                  / {{ rankInfo.next_level_xp }} XP menuju
                  <strong class="text-ink-heading">Lv. {{ nextTier?.level }} {{ nextTier?.title }}</strong>
                </span>
                <span v-else class="font-sans text-xs font-normal text-amber-300">
                  · {{ profile.is_admin ? 'Administrator AniCine' : 'Gelar Tertinggi Supreme Being' }}
                </span>
              </p>
            </div>
            <span class="font-mono text-xs font-bold text-ink-heading tabular-nums">
              {{ rankInfo?.progress_percent ?? 100 }}%
            </span>
          </div>

          <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-white/10">
            <div
              class="h-full rounded-full transition-all duration-700 ease-out"
              :class="rankMeta.barClass"
              :style="{ width: `${rankInfo?.progress_percent ?? 100}%` }"
            />
          </div>

          <div class="mt-4 grid grid-cols-3 gap-3 border-t border-white/10 pt-4 text-center sm:text-left">
            <div class="rounded-lg bg-white/[0.03] px-3 py-2">
              <p class="text-[11px] text-ink-muted">Ulasan Publik</p>
              <p class="mt-0.5 font-mono text-lg font-bold text-ink-heading tabular-nums">
                {{ stats.total_reviews }}
              </p>
            </div>
            <div class="rounded-lg bg-white/[0.03] px-3 py-2">
              <p class="text-[11px] text-ink-muted">Rata-Rata Skor</p>
              <p class="mt-0.5 font-mono text-lg font-bold text-ambercine tabular-nums">
                {{ stats.avg_rating_given !== null ? Number(stats.avg_rating_given).toFixed(1) : '–' }}
              </p>
            </div>
            <div class="rounded-lg bg-white/[0.03] px-3 py-2">
              <p class="text-[11px] text-ink-muted">Tanda Bermanfaat</p>
              <p class="mt-0.5 font-mono text-lg font-bold text-emeraldok tabular-nums">
                {{ stats.helpful_received }}
              </p>
            </div>
          </div>
        </div>
      </section>

      <!-- Daftar Ulasan Pengguna -->
      <section v-reveal="80" class="ticket-card p-5 sm:p-6">
        <div class="flex items-center gap-2 border-b border-white/10 pb-4">
          <MessageSquare class="h-4 w-4 text-crimson" :stroke-width="1.75" />
          <h2 class="font-display text-lg font-bold text-ink-heading">
            Ulasan oleh {{ profile.username }}
          </h2>
        </div>

        <div
          v-if="reviews.length === 0"
          class="mt-4 rounded-xl border border-dashed border-white/15 bg-subtle/40 p-8 text-center text-sm text-ink-muted"
        >
          Pengguna ini belum mempublikasikan ulasan anime.
        </div>

        <div v-else class="mt-4 divide-y divide-white/10">
          <article
            v-for="rev in reviews"
            :key="rev.review_id"
            class="flex flex-col gap-3.5 py-4 first:pt-2 last:pb-0 sm:flex-row"
          >
            <RouterLink :to="`/anime/${rev.anime_id}`" class="shrink-0">
              <img
                :src="rev.anime_image_url || POSTER_FALLBACK_SVG"
                :alt="rev.anime_title"
                class="h-24 w-16 rounded-lg object-cover ring-1 ring-white/10 transition-transform hover:scale-105"
                @error="onPosterError"
              />
            </RouterLink>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <RouterLink
                  :to="`/anime/${rev.anime_id}`"
                  class="font-display text-base font-bold text-ink-heading hover:text-crimson"
                >
                  {{ rev.anime_title }}
                </RouterLink>
                <div class="flex items-center gap-2 text-xs tabular-nums">
                  <span class="inline-flex items-center gap-1 rounded-md bg-ambercine-soft px-2 py-0.5 font-mono font-bold text-ambercine">
                    <Star class="h-3 w-3 fill-ambercine" />
                    {{ rev.rating }}/10
                  </span>
                  <span v-if="rev.helpful_count > 0" class="inline-flex items-center gap-1 text-ink-muted">
                    <ThumbsUp class="h-3 w-3 text-emeraldok" />
                    {{ rev.helpful_count }}
                  </span>
                </div>
              </div>

              <h3 class="mt-1 text-sm font-semibold text-stone-200">{{ rev.title }}</h3>

              <div
                v-if="rev.is_spoiler && !revealedSpoilers[rev.review_id]"
                class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-dashed border-amber-500/35 bg-ambercine-soft/30 px-3 py-2 text-xs"
              >
                <span class="inline-flex items-center gap-1.5 text-amber-200">
                  <AlertTriangle class="h-3.5 w-3.5" />
                  Ulasan mengandung spoiler cerita.
                </span>
                <button
                  type="button"
                  class="btn-secondary !px-2.5 !py-1 text-[11px]"
                  @click="revealedSpoilers[rev.review_id] = true"
                >
                  <Eye class="h-3 w-3" />
                  Tampilkan
                </button>
              </div>
              <p v-else class="mt-1 whitespace-pre-line text-xs leading-relaxed text-ink-body">
                {{ rev.body }}
              </p>

              <p class="mt-1.5 text-[11px] text-ink-muted tabular-nums">
                {{ formatDateTimeId(rev.updated_at || rev.created_at) }}
              </p>
            </div>
          </article>
        </div>
      </section>
    </div>

    <!-- Modal Laporkan Profil -->
    <Teleport to="body">
      <Transition name="modal-fade">
        <div
          v-if="reportModal.open"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
          @click.self="reportModal.open = false"
        >
          <div class="w-full max-w-md rounded-2xl border border-white/15 bg-charcoal-elevated p-5 shadow-2xl">
            <div class="flex items-start justify-between gap-3">
              <div>
                <h3 class="font-display text-lg font-bold text-ink-heading">Laporkan Profil Pengguna</h3>
                <p class="mt-0.5 text-xs text-ink-muted">
                  Akun yang dilaporkan: <strong class="text-ink-heading">{{ profile?.username }}</strong>
                </p>
              </div>
              <button
                type="button"
                class="rounded-lg p-1 text-ink-muted hover:bg-white/10 hover:text-white"
                @click="reportModal.open = false"
              >
                <X class="h-4 w-4" />
              </button>
            </div>

            <form class="mt-4 space-y-4" @submit.prevent="submitProfileReport">
              <div>
                <label class="mb-1.5 block text-xs font-semibold text-ink-muted">Alasan Pelaporan *</label>
                <div class="space-y-2">
                  <label
                    v-for="opt in PROFILE_REPORT_REASONS"
                    :key="opt.value"
                    class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2.5 text-xs transition-colors"
                    :class="
                      reportModal.reason === opt.value
                        ? 'border-crimson bg-crimson-soft/50 text-ink-heading'
                        : 'border-white/10 bg-subtle/50 text-ink-body hover:border-white/25'
                    "
                  >
                    <input
                      v-model="reportModal.reason"
                      type="radio"
                      :value="opt.value"
                      class="text-crimson focus:ring-crimson"
                    />
                    <span class="font-medium">{{ opt.label }}</span>
                  </label>
                </div>
              </div>

              <div>
                <div class="mb-1 flex items-center justify-between text-xs">
                  <label class="font-semibold text-ink-muted">Detail Tambahan (Opsional)</label>
                  <span class="font-mono text-[11px] text-ink-muted tabular-nums">
                    {{ reportModal.detail.length }}/300
                  </span>
                </div>
                <textarea
                  v-model="reportModal.detail"
                  rows="3"
                  maxlength="300"
                  placeholder="Jelaskan secara singkat bagian profil yang melanggar aturan komunitas..."
                  class="input-field text-xs"
                />
              </div>

              <div class="flex items-center justify-end gap-2 pt-1">
                <button
                  type="button"
                  class="btn-secondary !py-2 text-xs"
                  @click="reportModal.open = false"
                >
                  Batal
                </button>
                <button type="submit" v-tester-lock class="btn-primary !py-2 text-xs" :disabled="reportModal.submitting">
                  <Flag class="h-3.5 w-3.5" :stroke-width="1.75" />
                  {{ reportModal.submitting ? 'Mengirim...' : 'Kirim Laporan' }}
                </button>
              </div>
            </form>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>
