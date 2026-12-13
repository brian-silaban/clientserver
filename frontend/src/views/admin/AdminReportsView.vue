<script setup>
import { ref, reactive, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Flag,
  MessageSquareWarning,
  UserX,
  RefreshCw,
  EyeOff,
  CheckCircle2,
  XCircle,
  ImageOff,
  Eraser,
  Ban,
  ExternalLink,
  Star,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import {
  formatDateTimeId,
  getReviewReportReasonLabel,
  getProfileReportReasonLabel,
  getReportStatusBadge,
} from '@/utils/formatters';
import UserAvatar from '@/components/UserAvatar.vue';

const toast = useToastStore();
const confirmDialog = useConfirmStore();

const activeTab = ref('review'); // 'review' | 'profile'
const statusFilter = ref('OPEN'); // 'OPEN' | 'RESOLVED' | 'DISMISSED' | 'ALL'
const loading = ref(true);
const busyKey = ref('');

const counts = ref({
  open_review_reports: 0,
  open_profile_reports: 0,
  total_open_reports: 0,
});
const reviewReports = ref([]);
const profileReports = ref([]);
const adminNotes = reactive({});

const statusTabs = [
  { value: 'OPEN', label: 'Menunggu Tinjauan' },
  { value: 'RESOLVED', label: 'Ditindaklanjuti' },
  { value: 'DISMISSED', label: 'Ditolak' },
  { value: 'ALL', label: 'Semua' },
];

async function loadReports() {
  loading.value = true;
  try {
    const params = new URLSearchParams({
      type: 'all',
      status: statusFilter.value,
    });
    const res = await http.get(`/admin/reports?${params.toString()}`);
    counts.value = res.data?.counts || counts.value;
    reviewReports.value = res.data?.review_reports || [];
    profileReports.value = res.data?.profile_reports || [];
  } catch (err) {
    toast.error(err.message || 'Gagal memuat daftar laporan moderasi.');
  } finally {
    loading.value = false;
  }
}

async function handleReviewAction(report, action) {
  const isHide = action === 'HIDE_REVIEW';
  const confirmed = await confirmDialog.ask({
    title: isHide ? 'Sembunyikan Ulasan?' : 'Tolak Laporan?',
    message: isHide
      ? `Sembunyikan ulasan milik ${report.author_username} dan selesaikan laporan ini?`
      : 'Tolak laporan ini tanpa menyembunyikan ulasan?',
    confirmText: isHide ? 'Ya, Sembunyikan' : 'Ya, Tolak',
    cancelText: 'Batal',
    variant: isHide ? 'danger' : 'warning',
  });
  if (!confirmed) return;

  const key = `review-${report.report_id}`;
  busyKey.value = key;
  try {
    const res = await http.patch(`/admin/reports/review/${report.report_id}`, {
      action,
      admin_note: String(adminNotes[key] || '').trim(),
    });
    toast.success(res.message || 'Tindakan laporan ulasan berhasil diterapkan.');
    delete adminNotes[key];
    await loadReports();
  } catch (err) {
    toast.error(err.message || 'Gagal memproses laporan ulasan.');
  } finally {
    busyKey.value = '';
  }
}

async function handleProfileAction(report, action) {
  const configs = {
    RESET_AVATAR: {
      title: 'Hapus Foto Profil?',
      message: `Hapus foto profil milik ${report.target_username}?`,
      confirmText: 'Ya, Hapus Foto',
      variant: 'danger',
    },
    CLEAR_BIO: {
      title: 'Kosongkan Bio?',
      message: `Kosongkan bio milik ${report.target_username}?`,
      confirmText: 'Ya, Kosongkan',
      variant: 'warning',
    },
    DEACTIVATE_USER: {
      title: 'Nonaktifkan Akun?',
      message: `Nonaktifkan akun ${report.target_username}? Pengguna tidak akan bisa masuk lagi.`,
      confirmText: 'Ya, Nonaktifkan',
      variant: 'danger',
    },
    DISMISS: {
      title: 'Tolak Laporan?',
      message: 'Tolak laporan profil ini tanpa mengubah akun pengguna?',
      confirmText: 'Ya, Tolak',
      variant: 'warning',
    },
  };
  const cfg = configs[action] || {
    title: 'Konfirmasi Tindakan',
    message: 'Terapkan tindakan ini?',
    confirmText: 'Ya, Terapkan',
    variant: 'warning',
  };
  const confirmed = await confirmDialog.ask({ ...cfg, cancelText: 'Batal' });
  if (!confirmed) return;

  const key = `profile-${report.report_id}`;
  busyKey.value = key;
  try {
    const res = await http.patch(`/admin/reports/profile/${report.report_id}`, {
      action,
      admin_note: String(adminNotes[key] || '').trim(),
    });
    toast.success(res.message || 'Tindakan laporan profil berhasil diterapkan.');
    delete adminNotes[key];
    await loadReports();
  } catch (err) {
    toast.error(err.message || 'Gagal memproses laporan profil.');
  } finally {
    busyKey.value = '';
  }
}

onMounted(loadReports);
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
          Moderasi Komunitas · AniCine
        </p>
        <h1 class="mt-1 font-display text-2xl font-bold text-ink-heading sm:text-3xl">
          Pusat Laporan Pengguna
        </h1>
        <p class="mt-1 text-sm text-ink-muted">
          Tinjau dan tindak lanjuti laporan ulasan serta profil pengguna secara langsung.
        </p>
      </div>
      <button type="button" class="btn-secondary !py-2 text-xs" :disabled="loading" @click="loadReports">
        <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" :stroke-width="1.75" />
        Segarkan
      </button>
    </div>

    <!-- Tab Jenis Laporan + Filter Status -->
    <div class="flex flex-col gap-3 rounded-2xl border border-white/10 bg-charcoal-elevated p-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex flex-wrap gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition-colors"
          :class="
            activeTab === 'review'
              ? 'bg-crimson text-white'
              : 'bg-white/5 text-ink-muted hover:bg-white/10 hover:text-white'
          "
          @click="activeTab = 'review'"
        >
          <MessageSquareWarning class="h-4 w-4" :stroke-width="1.75" />
          Laporan Ulasan
          <span
            v-if="counts.open_review_reports > 0"
            class="rounded-full bg-black/30 px-2 py-0.5 font-mono text-[11px] tabular-nums"
          >
            {{ counts.open_review_reports }}
          </span>
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition-colors"
          :class="
            activeTab === 'profile'
              ? 'bg-crimson text-white'
              : 'bg-white/5 text-ink-muted hover:bg-white/10 hover:text-white'
          "
          @click="activeTab = 'profile'"
        >
          <UserX class="h-4 w-4" :stroke-width="1.75" />
          Laporan Profil
          <span
            v-if="counts.open_profile_reports > 0"
            class="rounded-full bg-black/30 px-2 py-0.5 font-mono text-[11px] tabular-nums"
          >
            {{ counts.open_profile_reports }}
          </span>
        </button>
      </div>

      <div class="flex flex-wrap gap-1.5">
        <button
          v-for="st in statusTabs"
          :key="st.value"
          type="button"
          class="rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
          :class="
            statusFilter === st.value
              ? 'border-amber-400/60 bg-ambercine-soft text-ambercine'
              : 'border-white/10 bg-charcoal text-ink-muted hover:text-ink-heading'
          "
          @click="statusFilter = st.value; loadReports()"
        >
          {{ st.label }}
        </button>
      </div>
    </div>

    <!-- Loading -->
    <div v-if="loading" class="space-y-3">
      <div v-for="n in 3" :key="n" class="h-36 animate-pulse rounded-2xl bg-charcoal-elevated" />
    </div>

    <!-- TAB 1: Laporan Ulasan -->
    <div v-else-if="activeTab === 'review'" class="space-y-4">
      <div
        v-if="reviewReports.length === 0"
        class="ticket-card p-10 text-center"
      >
        <CheckCircle2 class="mx-auto h-9 w-9 text-emeraldok" :stroke-width="1.5" />
        <p class="mt-3 font-display text-lg font-bold text-ink-heading">Tidak Ada Laporan Ulasan</p>
        <p class="mt-1 text-xs text-ink-muted">
          Belum ada laporan ulasan pada status filter yang dipilih.
        </p>
      </div>

      <article
        v-for="rep in reviewReports"
        :key="rep.report_id"
        class="ticket-card space-y-4 p-5"
      >
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-white/10 pb-3.5">
          <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-mono text-xs text-ink-muted">#{{ rep.report_id }}</span>
              <span
                class="rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                :class="getReportStatusBadge(rep.status).className"
              >
                {{ getReportStatusBadge(rep.status).label }}
              </span>
              <span class="rounded-md bg-crimson-soft px-2 py-0.5 text-[11px] font-semibold text-crimson">
                <Flag class="mr-1 inline h-3 w-3" />
                {{ getReviewReportReasonLabel(rep.reason) }}
              </span>
            </div>
            <p class="text-xs text-ink-muted">
              Dilaporkan oleh
              <RouterLink :to="`/u/${rep.reporter_username}`" class="font-semibold text-ink-heading hover:text-crimson">
                {{ rep.reporter_username }}
              </RouterLink>
              · {{ formatDateTimeId(rep.created_at) }}
            </p>
          </div>

          <RouterLink
            :to="`/anime/${rep.anime_id}`"
            class="btn-secondary !px-3 !py-1.5 text-xs"
          >
            <ExternalLink class="h-3.5 w-3.5" />
            Lihat Anime
          </RouterLink>
        </div>

        <!-- Kutipan Ulasan yang Dilaporkan -->
        <div class="rounded-xl border border-white/10 bg-charcoal/80 p-4">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-semibold text-ink-heading">{{ rep.anime_title }}</span>
              <span class="text-ink-muted">· Penulis:</span>
              <RouterLink :to="`/u/${rep.author_username}`" class="font-semibold text-rose-300 hover:underline">
                {{ rep.author_username }}
              </RouterLink>
            </div>
            <div class="flex items-center gap-2">
              <span class="inline-flex items-center gap-1 font-mono font-bold text-ambercine tabular-nums">
                <Star class="h-3 w-3 fill-ambercine" />
                {{ rep.review_rating }}/10
              </span>
              <span
                v-if="rep.review_is_hidden"
                class="rounded bg-crimson-soft px-2 py-0.5 text-[11px] font-semibold text-crimson"
              >
                Sudah Disembunyikan
              </span>
            </div>
          </div>
          <p class="mt-2 text-sm font-bold text-ink-heading">{{ rep.review_title }}</p>
          <p class="mt-1 whitespace-pre-line text-xs leading-relaxed text-ink-body">{{ rep.review_body }}</p>
        </div>

        <p v-if="rep.detail" class="rounded-lg bg-white/[0.03] px-3 py-2 text-xs text-ink-body">
          <strong class="text-ink-muted">Keterangan Pelapor:</strong> {{ rep.detail }}
        </p>

        <!-- Riwayat Keputusan atau Aksi Admin -->
        <div v-if="rep.status !== 'OPEN'" class="rounded-lg border border-white/10 bg-subtle/40 px-3.5 py-2.5 text-xs text-ink-muted">
          Ditangani oleh <strong class="text-ink-heading">{{ rep.resolved_by_username || 'Admin' }}</strong>
          pada {{ formatDateTimeId(rep.resolved_at) }}
          <span v-if="rep.admin_note"> · Catatan: <em class="text-ink-body">"{{ rep.admin_note }}"</em></span>
        </div>

        <div v-else class="flex flex-col gap-3 pt-1 sm:flex-row sm:items-center">
          <input
            v-model="adminNotes[`review-${rep.report_id}`]"
            type="text"
            maxlength="300"
            placeholder="Catatan singkat tindakan admin (opsional)..."
            class="input-field flex-1 !py-2 text-xs"
          />
          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              v-tester-lock
              class="btn-primary !px-3.5 !py-2 text-xs"
              :disabled="busyKey === `review-${rep.report_id}`"
              @click="handleReviewAction(rep, 'HIDE_REVIEW')"
            >
              <EyeOff class="h-3.5 w-3.5" :stroke-width="1.75" />
              Sembunyikan Ulasan
            </button>
            <button
              type="button"
              v-tester-lock
              class="btn-secondary !px-3.5 !py-2 text-xs"
              :disabled="busyKey === `review-${rep.report_id}`"
              @click="handleReviewAction(rep, 'DISMISS')"
            >
              <XCircle class="h-3.5 w-3.5" :stroke-width="1.75" />
              Tolak Laporan
            </button>
          </div>
        </div>
      </article>
    </div>

    <!-- TAB 2: Laporan Profil -->
    <div v-else class="space-y-4">
      <div
        v-if="profileReports.length === 0"
        class="ticket-card p-10 text-center"
      >
        <CheckCircle2 class="mx-auto h-9 w-9 text-emeraldok" :stroke-width="1.5" />
        <p class="mt-3 font-display text-lg font-bold text-ink-heading">Tidak Ada Laporan Profil</p>
        <p class="mt-1 text-xs text-ink-muted">
          Belum ada laporan profil pengguna pada status filter yang dipilih.
        </p>
      </div>

      <article
        v-for="rep in profileReports"
        :key="rep.report_id"
        class="ticket-card space-y-4 p-5"
      >
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-white/10 pb-3.5">
          <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-mono text-xs text-ink-muted">#{{ rep.report_id }}</span>
              <span
                class="rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                :class="getReportStatusBadge(rep.status).className"
              >
                {{ getReportStatusBadge(rep.status).label }}
              </span>
              <span class="rounded-md bg-crimson-soft px-2 py-0.5 text-[11px] font-semibold text-crimson">
                <Flag class="mr-1 inline h-3 w-3" />
                {{ getProfileReportReasonLabel(rep.reason) }}
              </span>
            </div>
            <p class="text-xs text-ink-muted">
              Dilaporkan oleh
              <RouterLink :to="`/u/${rep.reporter_username}`" class="font-semibold text-ink-heading hover:text-crimson">
                {{ rep.reporter_username }}
              </RouterLink>
              · {{ formatDateTimeId(rep.created_at) }}
            </p>
          </div>

          <RouterLink
            :to="`/u/${rep.target_username}`"
            class="btn-secondary !px-3 !py-1.5 text-xs"
          >
            <ExternalLink class="h-3.5 w-3.5" />
            Buka Profil
          </RouterLink>
        </div>

        <!-- Ringkasan Profil yang Dilaporkan -->
        <div class="flex flex-col gap-4 rounded-xl border border-white/10 bg-charcoal/80 p-4 sm:flex-row sm:items-center">
          <UserAvatar
            :username="rep.target_username"
            :avatar-url="rep.target_avatar_url || ''"
            :is-admin="rep.target_role === 'admin'"
            size="md"
          />
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <p class="font-display text-base font-bold text-ink-heading">{{ rep.target_username }}</p>
              <span
                class="rounded px-2 py-0.5 text-[11px] font-semibold"
                :class="rep.target_is_active ? 'bg-emeraldok-soft text-emeraldok' : 'bg-white/10 text-ink-muted'"
              >
                {{ rep.target_is_active ? 'Akun Aktif' : 'Akun Nonaktif' }}
              </span>
            </div>
            <p v-if="rep.target_bio" class="mt-1 whitespace-pre-line text-xs text-ink-body">
              Bio: {{ rep.target_bio }}
            </p>
            <p v-else class="mt-1 text-xs italic text-ink-muted">Bio saat ini kosong.</p>
          </div>
        </div>

        <p v-if="rep.detail" class="rounded-lg bg-white/[0.03] px-3 py-2 text-xs text-ink-body">
          <strong class="text-ink-muted">Keterangan Pelapor:</strong> {{ rep.detail }}
        </p>

        <div v-if="rep.status !== 'OPEN'" class="rounded-lg border border-white/10 bg-subtle/40 px-3.5 py-2.5 text-xs text-ink-muted">
          Ditangani oleh <strong class="text-ink-heading">{{ rep.resolved_by_username || 'Admin' }}</strong>
          pada {{ formatDateTimeId(rep.resolved_at) }}
          <span v-if="rep.admin_note"> · Catatan: <em class="text-ink-body">"{{ rep.admin_note }}"</em></span>
        </div>

        <div v-else class="space-y-3 pt-1">
          <input
            v-model="adminNotes[`profile-${rep.report_id}`]"
            type="text"
            maxlength="300"
            placeholder="Catatan singkat tindakan admin (opsional)..."
            class="input-field !py-2 text-xs"
          />
          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              v-tester-lock
              class="btn-secondary !px-3 !py-2 text-xs text-amber-300 hover:bg-ambercine-soft/40"
              :disabled="busyKey === `profile-${rep.report_id}`"
              @click="handleProfileAction(rep, 'RESET_AVATAR')"
            >
              <ImageOff class="h-3.5 w-3.5" :stroke-width="1.75" />
              Hapus Foto
            </button>
            <button
              type="button"
              v-tester-lock
              class="btn-secondary !px-3 !py-2 text-xs text-amber-300 hover:bg-ambercine-soft/40"
              :disabled="busyKey === `profile-${rep.report_id}`"
              @click="handleProfileAction(rep, 'CLEAR_BIO')"
            >
              <Eraser class="h-3.5 w-3.5" :stroke-width="1.75" />
              Kosongkan Bio
            </button>
            <button
              v-if="rep.target_role !== 'admin'"
              type="button"
              v-tester-lock
              class="btn-primary !px-3 !py-2 text-xs"
              :disabled="busyKey === `profile-${rep.report_id}`"
              @click="handleProfileAction(rep, 'DEACTIVATE_USER')"
            >
              <Ban class="h-3.5 w-3.5" :stroke-width="1.75" />
              Nonaktifkan Akun
            </button>
            <button
              type="button"
              v-tester-lock
              class="btn-secondary !px-3 !py-2 text-xs"
              :disabled="busyKey === `profile-${rep.report_id}`"
              @click="handleProfileAction(rep, 'DISMISS')"
            >
              <XCircle class="h-3.5 w-3.5" :stroke-width="1.75" />
              Tolak Laporan
            </button>
          </div>
        </div>
      </article>
    </div>
  </div>
</template>
