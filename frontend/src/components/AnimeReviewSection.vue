<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import {
  MessageSquare,
  MessageCircle,
  Star,
  AlertTriangle,
  Eye,
  Edit3,
  Trash2,
  LogIn,
  ChevronLeft,
  ChevronRight,
  Send,
  ThumbsUp,
  Flag,
  X,
  Sparkles,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import { formatDateTimeId, REVIEW_REPORT_REASONS } from '@/utils/formatters';
import UserAvatar from '@/components/UserAvatar.vue';
import RankBadge from '@/components/RankBadge.vue';

const props = defineProps({
  animeId: {
    type: Number,
    required: true,
  },
});

const emit = defineEmits(['summary-updated', 'watchlist-score-synced']);

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const toast = useToastStore();
const confirmDialog = useConfirmStore();

const loading = ref(true);
const submitting = ref(false);
const deleting = ref(false);
const sortBy = ref('newest');
const page = ref(1);

const summary = ref({
  community_score: null,
  community_review_count: 0,
  distribution: {},
});
const myReview = ref(null);
const reviews = ref([]);
const pager = ref({ current_page: 1, total_pages: 1, total_data: 0 });
const revealedSpoilers = reactive({});

// State interaksi Bermanfaat & Balasan komentar
const helpfulBusy = reactive({});
const openReplies = reactive({});
const replyDrafts = reactive({});
const replySubmitting = reactive({});

// State modal Laporkan Ulasan
const reportModal = reactive({
  open: false,
  review: null,
  reason: 'SPOILER_NO_TAG',
  detail: '',
  submitting: false,
});

const editing = ref(false);
const form = reactive({
  rating: 9,
  title: '',
  body: '',
  is_spoiler: false,
});
const formErrors = ref({});

const maxDistCount = computed(() => {
  const counts = Object.values(summary.value.distribution || {});
  return Math.max(1, ...counts.map((v) => Number(v || 0)));
});

const scoreScale = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

function populateFormFromMyReview() {
  if (!myReview.value) {
    form.rating = 9;
    form.title = '';
    form.body = '';
    form.is_spoiler = false;
    return;
  }
  form.rating = Number(myReview.value.rating);
  form.title = myReview.value.title;
  form.body = myReview.value.body;
  form.is_spoiler = Boolean(myReview.value.is_spoiler);
}

async function loadReviews() {
  loading.value = true;
  try {
    const params = new URLSearchParams({
      page: String(page.value),
      per_page: '8',
      sort: sortBy.value,
    });
    const res = await http.get(`/anime/${props.animeId}/reviews?${params.toString()}`);
    summary.value = res.data?.summary || summary.value;
    myReview.value = res.data?.my_review || null;
    reviews.value = res.data?.reviews || [];
    pager.value = res.pager || { current_page: 1, total_pages: 1, total_data: 0 };

    if (!editing.value) {
      populateFormFromMyReview();
    }
  } catch (err) {
    toast.error(err.message || 'Gagal memuat ulasan komunitas.');
  } finally {
    loading.value = false;
  }
}

function startEditMyReview() {
  populateFormFromMyReview();
  formErrors.value = {};
  editing.value = true;
}

function cancelEdit() {
  formErrors.value = {};
  editing.value = false;
  populateFormFromMyReview();
}

async function submitReview() {
  submitting.value = true;
  formErrors.value = {};

  try {
    let res;
    if (myReview.value) {
      res = await http.put(`/reviews/${myReview.value.review_id}`, {
        rating: Number(form.rating),
        title: form.title,
        body: form.body,
        is_spoiler: Boolean(form.is_spoiler),
        version: myReview.value.version,
      });
      toast.success('Ulasan dan rating Anda berhasil diperbarui.');
    } else {
      res = await http.post(`/anime/${props.animeId}/reviews`, {
        rating: Number(form.rating),
        title: form.title,
        body: form.body,
        is_spoiler: Boolean(form.is_spoiler),
      });
      const xpHint = form.body.trim().length >= 80 ? ' (+15 XP ditambahkan!)' : '';
      toast.success(`Ulasan dan rating Anda berhasil dipublikasikan.${xpHint}`);
    }

    editing.value = false;
    emit('summary-updated', {
      community_score: res.data?.community_score ?? null,
      community_review_count: res.data?.community_review_count ?? 0,
    });
    emit('watchlist-score-synced', Number(form.rating));
    page.value = 1;
    await loadReviews();
    auth.refreshProfile();
  } catch (err) {
    if (err.errors) {
      formErrors.value = err.errors;
    }
    toast.error(err.message || 'Gagal menyimpan ulasan.');
  } finally {
    submitting.value = false;
  }
}

async function deleteMyReview(targetReview) {
  const target = targetReview || myReview.value;
  if (!target) return;

  const confirmed = await confirmDialog.ask({
    title: 'Hapus Ulasan?',
    message: 'Ulasan ini akan dihapus secara permanen beserta seluruh balasannya.',
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) return;

  deleting.value = true;
  try {
    const res = await http.delete(`/reviews/${target.review_id}`);
    toast.info('Ulasan berhasil dihapus.');
    editing.value = false;
    emit('summary-updated', {
      community_score: res.data?.community_score ?? null,
      community_review_count: res.data?.community_review_count ?? 0,
    });
    await loadReviews();
    auth.refreshProfile();
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus ulasan.');
  } finally {
    deleting.value = false;
  }
}

function isOwnReview(item) {
  return auth.isAuthenticated && Number(item.user_id) === Number(auth.user?.user_id);
}

async function toggleHelpful(item) {
  if (!auth.isAuthenticated) {
    toast.info('Masuk ke akun terlebih dahulu untuk menandai ulasan bermanfaat.');
    router.push({ name: 'login', query: { redirect: route.fullPath } });
    return;
  }
  if (isOwnReview(item)) return;

  helpfulBusy[item.review_id] = true;
  try {
    const res = await http.post(`/reviews/${item.review_id}/helpful`);
    item.is_helpful_by_me = Boolean(res.data?.is_helpful_by_me);
    item.helpful_count = Number(res.data?.helpful_count ?? item.helpful_count ?? 0);
  } catch (err) {
    toast.error(err.message || 'Gagal memperbarui tanda bermanfaat.');
  } finally {
    helpfulBusy[item.review_id] = false;
  }
}

function toggleRepliesPanel(reviewId) {
  openReplies[reviewId] = !openReplies[reviewId];
}

async function submitReply(item) {
  if (!auth.isAuthenticated) {
    router.push({ name: 'login', query: { redirect: route.fullPath } });
    return;
  }

  const text = String(replyDrafts[item.review_id] || '').trim();
  if (text.length < 2) {
    toast.error('Balasan minimal 2 karakter.');
    return;
  }

  replySubmitting[item.review_id] = true;
  try {
    const res = await http.post(`/reviews/${item.review_id}/replies`, { body: text });
    if (!Array.isArray(item.replies)) {
      item.replies = [];
    }
    item.replies.push(res.data);
    replyDrafts[item.review_id] = '';
    openReplies[item.review_id] = true;
    toast.success('Balasan berhasil dikirim.');
  } catch (err) {
    toast.error(err.message || 'Gagal mengirim balasan.');
  } finally {
    replySubmitting[item.review_id] = false;
  }
}

async function removeReply(item, reply) {
  const confirmed = await confirmDialog.ask({
    title: 'Hapus Balasan?',
    message: 'Balasan komentar ini akan dihapus secara permanen.',
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) return;
  try {
    await http.delete(`/replies/${reply.reply_id}`);
    item.replies = (item.replies || []).filter((r) => r.reply_id !== reply.reply_id);
    toast.info('Balasan dihapus.');
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus balasan.');
  }
}

function openReportModal(item) {
  if (!auth.isAuthenticated) {
    toast.info('Masuk ke akun terlebih dahulu untuk melaporkan ulasan.');
    router.push({ name: 'login', query: { redirect: route.fullPath } });
    return;
  }
  reportModal.review = item;
  reportModal.reason = 'SPOILER_NO_TAG';
  reportModal.detail = '';
  reportModal.open = true;
}

function closeReportModal() {
  reportModal.open = false;
  reportModal.review = null;
}

async function submitReport() {
  if (!reportModal.review) return;
  reportModal.submitting = true;
  try {
    await http.post(`/reviews/${reportModal.review.review_id}/report`, {
      reason: reportModal.reason,
      detail: reportModal.detail.trim(),
    });
    toast.success('Laporan ulasan telah dikirim dan akan ditinjau oleh admin.');
    closeReportModal();
  } catch (err) {
    toast.error(err.message || 'Gagal mengirim laporan ulasan.');
  } finally {
    reportModal.submitting = false;
  }
}

watch(
  () => props.animeId,
  () => {
    page.value = 1;
    editing.value = false;
    loadReviews();
  }
);

onMounted(loadReviews);
</script>

<template>
  <section class="ticket-card p-5 sm:p-6">
    <!-- Header & Ringkasan Rating Komunitas -->
    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-white/10 pb-5">
      <div>
        <div class="flex items-center gap-2">
          <MessageSquare class="h-4 w-4 text-crimson" :stroke-width="1.75" />
          <h2 class="font-display text-xl font-bold text-ink-heading">Rating &amp; Ulasan Komunitas</h2>
        </div>
        <p class="mt-1 text-xs text-ink-muted">
          Penilaian langsung dari member AniCine (skala 1–10, tersinkronisasi dengan Watchlist &amp; progres gelar).
        </p>
      </div>

      <div class="flex items-center gap-3 rounded-xl border border-white/10 bg-subtle/50 px-4 py-2.5 tabular-nums">
        <div class="flex items-center gap-1.5">
          <Star class="h-5 w-5 fill-ambercine text-ambercine" :stroke-width="1.75" />
          <span class="font-display text-2xl font-bold text-ink-heading">
            {{ summary.community_score !== null ? Number(summary.community_score).toFixed(2) : '–' }}
          </span>
          <span class="text-xs text-ink-muted">/ 10</span>
        </div>
        <div class="border-l border-white/10 pl-3 text-xs text-ink-muted">
          <strong class="block font-semibold text-ink-heading">{{ summary.community_review_count }}</strong>
          Ulasan
        </div>
      </div>
    </div>

    <!-- Distribusi Skor Komunitas (Gaya Histogram Editorial Ramping) -->
    <div
      v-if="summary.community_review_count > 0"
      class="mt-5 border-b border-white/10 pb-5"
    >
      <div class="mb-3 flex items-center justify-between text-[11px]">
        <span class="font-mono font-semibold uppercase tracking-wider text-ink-muted">
          Distribusi Skor
        </span>
        <span class="text-ink-muted tabular-nums">
          Total {{ summary.community_review_count }} penilaian
        </span>
      </div>

      <div class="grid grid-cols-10 items-end gap-1.5 sm:gap-2.5">
        <div
          v-for="scoreVal in [10, 9, 8, 7, 6, 5, 4, 3, 2, 1]"
          :key="scoreVal"
          class="group flex flex-col items-center tabular-nums"
          :title="`Skor ${scoreVal}/10: ${summary.distribution?.[String(scoreVal)] || 0} ulasan (${Math.round(((summary.distribution?.[String(scoreVal)] || 0) / Math.max(1, summary.community_review_count)) * 100)}%)`"
        >
          <!-- Angka jumlah ulasan di atas batang (jelas bila > 0, redup saat 0) -->
          <span
            class="mb-1.5 font-mono text-[10px] transition-colors"
            :class="
              (summary.distribution?.[String(scoreVal)] || 0) > 0
                ? 'font-semibold text-amber-300'
                : 'text-stone-600 group-hover:text-stone-400'
            "
          >
            {{ summary.distribution?.[String(scoreVal)] || 0 }}
          </span>

          <!-- Batang vertikal ramping di atas garis dasar -->
          <div class="flex h-16 w-full items-end justify-center border-b border-white/10 pb-1">
            <div
              class="w-2.5 rounded-t-full transition-[height,opacity] duration-500 sm:w-3.5"
              :class="
                (summary.distribution?.[String(scoreVal)] || 0) > 0
                  ? 'bg-gradient-to-t from-crimson to-ambercine opacity-95 group-hover:opacity-100'
                  : 'bg-white/10'
              "
              :style="{
                height:
                  (summary.distribution?.[String(scoreVal)] || 0) > 0
                    ? `${Math.max(18, Math.round(((summary.distribution?.[String(scoreVal)] || 0) / maxDistCount) * 100))}%`
                    : '3px',
              }"
            />
          </div>

          <!-- Label nilai 10..1 -->
          <span
            class="mt-1.5 font-mono text-[11px] transition-colors"
            :class="
              (summary.distribution?.[String(scoreVal)] || 0) > 0
                ? 'font-bold text-ink-heading'
                : 'text-ink-muted group-hover:text-ink-body'
            "
          >
            {{ scoreVal }}
          </span>
        </div>
      </div>
    </div>

    <!-- Panel Tulis / Edit Ulasan -->
    <div class="mt-5 rounded-xl border border-white/10 bg-paper/60 p-4">
      <!-- Guest -->
      <div
        v-if="!auth.isAuthenticated"
        class="flex flex-col items-start justify-between gap-3 sm:flex-row sm:items-center"
      >
        <p class="text-sm text-ink-body">
          Ingin membagikan pendapat, memberi rating, dan meraih XP gelar? Masuk ke akun Anda terlebih dahulu.
        </p>
        <RouterLink
          :to="{ name: 'login', query: { redirect: route.fullPath } }"
          class="btn-primary shrink-0"
        >
          <LogIn class="h-4 w-4" :stroke-width="1.75" />
          Masuk untuk Mengulas
        </RouterLink>
      </div>

      <!-- Member sudah punya ulasan & tidak sedang mode edit -->
      <div v-else-if="myReview && !editing" class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-md bg-emeraldok-soft px-2.5 py-0.5 text-xs font-semibold text-emeraldok">
              Ulasan Anda
            </span>
            <span
              v-if="myReview.is_hidden"
              class="rounded-md bg-crimson-soft px-2 py-0.5 text-xs font-semibold text-crimson"
            >
              Disembunyikan oleh Admin
            </span>
            <span class="inline-flex items-center gap-1 font-mono text-xs font-bold text-ambercine tabular-nums">
              <Star class="h-3.5 w-3.5 fill-ambercine" :stroke-width="1.75" />
              {{ myReview.rating }}/10
            </span>
            <span
              v-if="myReview.helpful_count > 0"
              class="inline-flex items-center gap-1 text-xs text-ink-muted tabular-nums"
            >
              <ThumbsUp class="h-3 w-3 text-emeraldok" :stroke-width="1.75" />
              {{ myReview.helpful_count }} bermanfaat
            </span>
          </div>
          <div class="flex items-center gap-2">
            <button type="button" class="btn-secondary !px-3 !py-1.5 text-xs" @click="startEditMyReview">
              <Edit3 class="h-3.5 w-3.5" :stroke-width="1.75" />
              Ubah Ulasan
            </button>
            <button
              type="button"
              v-tester-lock
              class="btn-secondary !px-3 !py-1.5 text-xs text-crimson hover:bg-crimson-soft/40"
              :disabled="deleting"
              @click="deleteMyReview(myReview)"
            >
              <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" />
              Hapus
            </button>
          </div>
        </div>
        <h3 class="font-display text-base font-bold text-ink-heading">{{ myReview.title }}</h3>
        <p class="whitespace-pre-line text-sm leading-relaxed text-ink-body">{{ myReview.body }}</p>
      </div>

      <!-- Form Tulis Baru atau Edit Ulasan -->
      <form v-else class="space-y-4" @submit.prevent="submitReview">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h3 class="font-display text-base font-bold text-ink-heading">
            {{ myReview ? 'Perbarui Ulasan Anda' : 'Tulis Rating & Ulasan' }}
          </h3>
          <span class="inline-flex items-center gap-1 rounded-full bg-ambercine-soft px-2.5 py-0.5 text-[11px] font-medium text-ambercine">
            <Sparkles class="h-3 w-3" :stroke-width="1.75" />
            Ulasan ≥ 80 karakter mendapat +15 XP
          </span>
        </div>

        <!-- Pemilih Rating Interaktif 1-10 -->
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-ink-muted">
            Rating Anda (1–10) · Terpilih: <strong class="text-crimson tabular-nums">{{ form.rating }}/10</strong>
          </label>
          <div class="grid grid-cols-5 gap-1.5 sm:grid-cols-10">
            <button
              v-for="val in scoreScale"
              :key="val"
              type="button"
              class="rounded-lg border py-2 font-mono text-xs font-bold transition-colors tabular-nums"
              :class="
                form.rating === val
                  ? 'border-crimson bg-crimson text-white shadow-sm'
                  : 'border-white/10 bg-charcoal-elevated text-ink-heading hover:border-crimson/60 hover:bg-crimson-soft/30'
              "
              @click="form.rating = val"
            >
              {{ val }}
            </button>
          </div>
          <p v-if="formErrors.rating" class="mt-1 text-xs text-crimson">{{ formErrors.rating }}</p>
        </div>

        <div>
          <label class="mb-1 block text-xs font-semibold text-ink-muted">Judul Ringkas Ulasan *</label>
          <input
            v-model="form.title"
            type="text"
            required
            maxlength="120"
            placeholder="Contoh: Animasi memukau dengan pengembangan karakter yang kuat"
            class="input-field"
          />
          <p v-if="formErrors.title" class="mt-1 text-xs text-crimson">{{ formErrors.title }}</p>
        </div>

        <div>
          <div class="mb-1 flex items-center justify-between text-xs">
            <label class="font-semibold text-ink-muted">Isi Ulasan *</label>
            <span
              class="font-mono text-[11px] tabular-nums"
              :class="form.body.trim().length >= 80 ? 'text-emeraldok' : 'text-ink-muted'"
            >
              {{ form.body.length }}/2000
              <template v-if="form.body.trim().length >= 80"> · Layak +15 XP</template>
            </span>
          </div>
          <textarea
            v-model="form.body"
            rows="4"
            required
            maxlength="2000"
            placeholder="Ceritakan kesan Anda mengenai cerita, animasi, musik, atau karakter (minimal 10 karakter; 80+ karakter meraih +15 XP)..."
            class="input-field"
          />
          <p v-if="formErrors.body" class="mt-1 text-xs text-crimson">{{ formErrors.body }}</p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
          <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-ink-body">
            <input
              v-model="form.is_spoiler"
              type="checkbox"
              class="rounded border-white/15 text-crimson focus:ring-crimson"
            />
            <AlertTriangle class="h-3.5 w-3.5 text-ambercine" :stroke-width="1.75" />
            Tandai ulasan ini mengandung spoiler cerita
          </label>

          <div class="flex items-center gap-2">
            <button
              v-if="myReview"
              type="button"
              class="btn-secondary !py-2 text-xs"
              :disabled="submitting"
              @click="cancelEdit"
            >
              Batal
            </button>
            <button type="submit" v-tester-lock class="btn-primary !py-2 text-xs" :disabled="submitting">
              <Send class="h-3.5 w-3.5" :stroke-width="1.75" />
              {{ submitting ? 'Menyimpan...' : myReview ? 'Simpan Perubahan' : 'Kirim Ulasan' }}
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- Filter Urutan & Daftar Ulasan Komunitas -->
    <div class="mt-6 flex items-center justify-between gap-3">
      <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted tabular-nums">
        {{ pager.total_data }} Ulasan Ditampilkan
      </p>
      <select
        v-model="sortBy"
        class="input-field !w-48 !py-1.5 text-xs"
        @change="page = 1; loadReviews()"
      >
        <option value="newest">Ulasan Terbaru</option>
        <option value="helpful">Paling Bermanfaat</option>
        <option value="highest">Rating Tertinggi</option>
        <option value="lowest">Rating Terendah</option>
      </select>
    </div>

    <div v-if="loading" class="mt-4 space-y-3">
      <div v-for="n in 3" :key="n" class="h-28 animate-pulse rounded-xl bg-charcoal-elevated" />
    </div>

    <div
      v-else-if="reviews.length === 0"
      class="mt-4 rounded-xl border border-dashed border-white/15 bg-subtle/40 p-8 text-center text-sm text-ink-muted"
    >
      Belum ada ulasan komunitas untuk anime ini. Jadilah yang pertama membagikan rating dan ulasan!
    </div>

    <div v-else class="mt-4 divide-y divide-white/10">
      <article
        v-for="item in reviews"
        :key="item.review_id"
        class="py-5 first:pt-2 last:pb-0"
      >
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div class="flex items-center gap-3">
            <RouterLink
              :to="{ name: 'public-profile', params: { username: item.username } }"
              class="shrink-0 transition-transform hover:scale-105"
            >
              <UserAvatar
                :username="item.username"
                :avatar-url="item.author_avatar_url || ''"
                :level="item.author_level || 1"
                :rank-key="item.author_rank_key || ''"
                :is-admin="Boolean(item.author_is_admin)"
                size="sm"
              />
            </RouterLink>
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <RouterLink
                  :to="{ name: 'public-profile', params: { username: item.username } }"
                  class="text-sm font-bold text-ink-heading transition-colors hover:text-crimson"
                >
                  {{ item.username }}
                </RouterLink>
                <RankBadge
                  :level="item.author_level || 1"
                  :rank-key="item.author_rank_key || ''"
                  :rank-title="item.author_rank_title || ''"
                  :is-admin="Boolean(item.author_is_admin)"
                  size="xs"
                />
                <span class="inline-flex items-center gap-1 rounded-md bg-ambercine-soft px-2 py-0.5 font-mono text-xs font-bold text-ambercine tabular-nums">
                  <Star class="h-3 w-3 fill-ambercine" :stroke-width="1.75" />
                  {{ item.rating }}/10
                </span>
                <span
                  v-if="item.is_spoiler"
                  class="inline-flex items-center gap-1 rounded-md bg-crimson-soft px-2 py-0.5 text-[11px] font-semibold text-crimson"
                >
                  <AlertTriangle class="h-3 w-3" :stroke-width="2" />
                  Spoiler
                </span>
              </div>
              <p class="mt-0.5 text-[11px] text-ink-muted tabular-nums">
                {{ formatDateTimeId(item.updated_at || item.created_at) }}
              </p>
            </div>
          </div>

          <button
            v-if="auth.isAdmin && (!myReview || item.review_id !== myReview.review_id)"
            type="button"
            class="btn-secondary !px-2.5 !py-1 text-[11px] text-crimson hover:bg-crimson-soft/40"
            @click="deleteMyReview(item)"
          >
            <Trash2 class="h-3 w-3" :stroke-width="1.75" />
            Hapus
          </button>
        </div>

        <h4 class="mt-3 font-display text-base font-bold text-ink-heading">{{ item.title }}</h4>

        <div
          v-if="item.is_spoiler && !revealedSpoilers[item.review_id]"
          class="mt-2 rounded-xl border border-dashed border-amber-500/35 bg-ambercine-soft/40 p-3.5"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs font-medium text-amber-200">
              Ulasan ini ditandai mengandung spoiler alur cerita.
            </p>
            <button
              type="button"
              class="btn-secondary !px-3 !py-1 text-xs"
              @click="revealedSpoilers[item.review_id] = true"
            >
              <Eye class="h-3.5 w-3.5" :stroke-width="1.75" />
              Tampilkan Spoiler
            </button>
          </div>
        </div>
        <p v-else class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-ink-body">
          {{ item.body }}
        </p>

        <!-- Baris Aksi Interaktif: Bermanfaat, Balasan, Laporkan -->
        <div class="mt-3.5 flex flex-wrap items-center gap-2">
          <button
            type="button"
            v-tester-lock
            class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition-colors tabular-nums"
            :class="
              item.is_helpful_by_me
                ? 'border-emerald-500/50 bg-emeraldok-soft text-emeraldok'
                : 'border-white/10 bg-subtle/50 text-ink-muted hover:border-white/25 hover:text-ink-heading'
            "
            :disabled="isOwnReview(item) || helpfulBusy[item.review_id]"
            :title="isOwnReview(item) ? 'Tidak dapat menandai ulasan sendiri' : 'Tandai ulasan bermanfaat'"
            @click="toggleHelpful(item)"
          >
            <ThumbsUp class="h-3.5 w-3.5" :stroke-width="1.75" />
            <span>Bermanfaat</span>
            <span v-if="item.helpful_count > 0" class="font-mono font-bold">({{ item.helpful_count }})</span>
          </button>

          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-subtle/50 px-2.5 py-1.5 text-xs font-medium text-ink-muted transition-colors hover:border-white/25 hover:text-ink-heading tabular-nums"
            @click="toggleRepliesPanel(item.review_id)"
          >
            <MessageCircle class="h-3.5 w-3.5" :stroke-width="1.75" />
            <span>Balasan</span>
            <span v-if="(item.replies || []).length > 0" class="font-mono font-bold">
              ({{ item.replies.length }})
            </span>
          </button>

          <button
            v-if="!isOwnReview(item)"
            type="button"
            class="ml-auto inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-xs font-medium text-ink-muted transition-colors hover:bg-crimson-soft/40 hover:text-crimson"
            @click="openReportModal(item)"
          >
            <Flag class="h-3.5 w-3.5" :stroke-width="1.75" />
            Laporkan
          </button>
        </div>

        <!-- Panel Balasan Komentar 1 Tingkat -->
        <div
          v-if="openReplies[item.review_id]"
          class="mt-3.5 space-y-3 rounded-xl border border-white/10 bg-paper/70 p-3.5 sm:ml-6"
        >
          <div v-if="(item.replies || []).length === 0" class="text-xs text-ink-muted">
            Belum ada balasan. Mulai diskusi singkat untuk ulasan ini.
          </div>

          <div
            v-for="rep in item.replies || []"
            :key="rep.reply_id"
            class="flex items-start gap-2.5 border-b border-white/5 pb-3 last:border-b-0 last:pb-0"
          >
            <RouterLink
              :to="{ name: 'public-profile', params: { username: rep.username } }"
              class="mt-0.5 shrink-0"
            >
              <UserAvatar
                :username="rep.username"
                :avatar-url="rep.avatar_url || ''"
                :level="rep.level || 1"
                :rank-key="rep.rank_key || ''"
                :is-admin="Boolean(rep.is_admin)"
                size="xs"
              />
            </RouterLink>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center justify-between gap-1.5">
                <div class="flex flex-wrap items-center gap-1.5">
                  <RouterLink
                    :to="{ name: 'public-profile', params: { username: rep.username } }"
                    class="text-xs font-bold text-ink-heading hover:text-crimson"
                  >
                    {{ rep.username }}
                  </RouterLink>
                  <RankBadge
                    :level="rep.level || 1"
                    :rank-key="rep.rank_key || ''"
                    :rank-title="rep.rank_title || ''"
                    :is-admin="Boolean(rep.is_admin)"
                    size="xs"
                  />
                  <span class="text-[10px] text-ink-muted tabular-nums">
                    {{ formatDateTimeId(rep.created_at) }}
                  </span>
                </div>
                <button
                  v-if="auth.isAuthenticated && (Number(rep.user_id) === Number(auth.user?.user_id) || auth.isAdmin)"
                  type="button"
                  v-tester-lock
                  class="rounded p-1 text-ink-muted transition-colors hover:bg-crimson-soft/40 hover:text-crimson"
                  title="Hapus balasan"
                  @click="removeReply(item, rep)"
                >
                  <Trash2 class="h-3 w-3" :stroke-width="1.75" />
                </button>
              </div>
              <p class="mt-1 whitespace-pre-line text-xs leading-relaxed text-ink-body">{{ rep.body }}</p>
            </div>
          </div>

          <!-- Form Kirim Balasan -->
          <form
            v-if="auth.isAuthenticated"
            class="flex flex-col gap-2 pt-1 sm:flex-row sm:items-end"
            @submit.prevent="submitReply(item)"
          >
            <div class="flex-1">
              <input
                v-model="replyDrafts[item.review_id]"
                type="text"
                maxlength="500"
                placeholder="Tulis balasan sopan untuk ulasan ini (maks. 500 karakter)..."
                class="input-field !py-2 text-xs"
              />
            </div>
            <button
              type="submit"
              v-tester-lock
              class="btn-primary shrink-0 !px-3.5 !py-2 text-xs"
              :disabled="replySubmitting[item.review_id] || !String(replyDrafts[item.review_id] || '').trim()"
            >
              <Send class="h-3.5 w-3.5" :stroke-width="1.75" />
              {{ replySubmitting[item.review_id] ? 'Mengirim...' : 'Balas' }}
            </button>
          </form>
          <p v-else class="text-xs text-ink-muted">
            <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }" class="font-semibold text-crimson hover:underline">
              Masuk ke akun
            </RouterLink>
            untuk ikut membalas ulasan ini.
          </p>
        </div>
      </article>
    </div>

    <!-- Paginasi Ulasan -->
    <div
      v-if="pager.total_pages > 1"
      class="mt-5 flex items-center justify-between border-t border-white/10 pt-4 text-xs text-ink-muted tabular-nums"
    >
      <span>Halaman {{ pager.current_page }} dari {{ pager.total_pages }}</span>
      <div class="flex gap-2">
        <button
          type="button"
          class="btn-secondary !px-3 !py-1.5"
          :disabled="page <= 1"
          @click="page--; loadReviews()"
        >
          <ChevronLeft class="h-3.5 w-3.5" />
        </button>
        <button
          type="button"
          class="btn-secondary !px-3 !py-1.5"
          :disabled="page >= pager.total_pages"
          @click="page++; loadReviews()"
        >
          <ChevronRight class="h-3.5 w-3.5" />
        </button>
      </div>
    </div>

    <!-- Modal Laporkan Ulasan -->
    <Teleport to="body">
      <Transition name="modal-fade">
        <div
          v-if="reportModal.open"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
          @click.self="closeReportModal"
        >
          <div class="w-full max-w-md rounded-2xl border border-white/15 bg-charcoal-elevated p-5 shadow-2xl">
            <div class="flex items-start justify-between gap-3">
              <div>
                <h3 class="font-display text-lg font-bold text-ink-heading">Laporkan Ulasan</h3>
                <p class="mt-0.5 text-xs text-ink-muted">
                  Ulasan milik <strong class="text-ink-heading">{{ reportModal.review?.username }}</strong>
                </p>
              </div>
              <button
                type="button"
                class="rounded-lg p-1 text-ink-muted hover:bg-white/10 hover:text-white"
                @click="closeReportModal"
              >
                <X class="h-4 w-4" />
              </button>
            </div>

            <form class="mt-4 space-y-4" @submit.prevent="submitReport">
              <div>
                <label class="mb-1.5 block text-xs font-semibold text-ink-muted">Alasan Pelaporan *</label>
                <div class="space-y-2">
                  <label
                    v-for="opt in REVIEW_REPORT_REASONS"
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
                  <label class="font-semibold text-ink-muted">Catatan Tambahan (Opsional)</label>
                  <span class="font-mono text-[11px] text-ink-muted tabular-nums">{{ reportModal.detail.length }}/300</span>
                </div>
                <textarea
                  v-model="reportModal.detail"
                  rows="3"
                  maxlength="300"
                  placeholder="Jelaskan secara singkat bagian yang melanggar..."
                  class="input-field text-xs"
                />
              </div>

              <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button" class="btn-secondary !py-2 text-xs" @click="closeReportModal">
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
  </section>
</template>
