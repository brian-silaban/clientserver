<script setup>
import { ref, reactive, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  MessageSquarePlus,
  Inbox,
  MailOpen,
  CheckCircle2,
  Trash2,
  RefreshCw,
  Search,
  ChevronLeft,
  ChevronRight,
  ExternalLink,
  Save,
  Sparkles,
  Bug,
  Film,
  MessageCircle,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import { formatDateTimeId } from '@/utils/formatters';

const toast = useToastStore();
const confirmDialog = useConfirmStore();

const items = ref([]);
const counts = ref({ total: 0, new: 0, read: 0, resolved: 0 });
const pager = ref({ current_page: 1, total_pages: 1, total_data: 0 });
const loading = ref(true);
const busyId = ref(null);

const filters = reactive({
  status: 'ALL',
  category: 'ALL',
  q: '',
  page: 1,
});

const CATEGORY_META = {
  FEATURE: { label: 'Saran Fitur', cls: 'border-sky-400/30 bg-sky-500/15 text-sky-300', icon: Sparkles },
  BUG: { label: 'Laporan Kendala', cls: 'border-crimson/35 bg-crimson-soft text-rose-300', icon: Bug },
  ANIME_REQUEST: { label: 'Request Anime', cls: 'border-ambercine/35 bg-ambercine-soft text-ambercine', icon: Film },
  OTHER: { label: 'Lainnya', cls: 'border-white/15 bg-white/[0.06] text-stone-300', icon: MessageCircle },
};

const STATUS_META = {
  NEW: { label: 'Baru', cls: 'bg-crimson text-white' },
  READ: { label: 'Dibaca', cls: 'bg-ambercine-soft text-ambercine' },
  RESOLVED: { label: 'Selesai', cls: 'bg-emeraldok-soft text-emeraldok' },
};

function getCategoryMeta(cat) {
  return CATEGORY_META[cat] || CATEGORY_META.OTHER;
}

function getStatusMeta(status) {
  return STATUS_META[status] || STATUS_META.NEW;
}

function formatNumber(val) {
  return Number(val || 0).toLocaleString('id-ID');
}

async function loadFeedback() {
  loading.value = true;
  const params = new URLSearchParams({
    status: filters.status,
    category: filters.category,
    page: String(filters.page),
    per_page: '15',
  });
  if (filters.q.trim()) params.set('q', filters.q.trim());

  try {
    const res = await http.get(`/admin/feedback?${params.toString()}`, { fresh: true });
    items.value = (res.data || []).map((row) => ({
      ...row,
      draft_note: row.admin_note || '',
    }));
    counts.value = res.counts || { total: 0, new: 0, read: 0, resolved: 0 };
    pager.value = res.pager || { current_page: 1, total_pages: 1, total_data: 0 };
  } catch (err) {
    toast.error(err.message || 'Gagal memuat daftar masukan pengguna.');
  } finally {
    loading.value = false;
  }
}

function selectStatusFilter(status) {
  filters.status = status;
  filters.page = 1;
  loadFeedback();
}

async function updateFeedback(row, nextStatus) {
  busyId.value = row.feedback_id;
  try {
    await http.patch(`/admin/feedback/${row.feedback_id}`, {
      status: nextStatus || row.status,
      admin_note: row.draft_note,
    });
    toast.success('Status masukan berhasil diperbarui.');
    await loadFeedback();
  } catch (err) {
    toast.error(err.message || 'Gagal memperbarui masukan.');
  } finally {
    busyId.value = null;
  }
}

async function deleteFeedback(row) {
  const confirmed = await confirmDialog.ask({
    title: 'Hapus Masukan?',
    message: `Hapus masukan #${row.feedback_id} secara permanen dari daftar?`,
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) return;

  busyId.value = row.feedback_id;
  try {
    await http.delete(`/admin/feedback/${row.feedback_id}`);
    toast.info(`Masukan #${row.feedback_id} berhasil dihapus.`);
    await loadFeedback();
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus masukan.');
  } finally {
    busyId.value = null;
  }
}

onMounted(loadFeedback);
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/10 pb-5">
      <div>
        <p class="font-mono text-[11px] font-semibold uppercase tracking-[0.16em] text-crimson">
          Komunitas &amp; Pengguna &middot; AniCine
        </p>
        <h1 class="mt-1.5 font-display text-2xl font-bold tracking-tight text-ink-heading sm:text-3xl">
          Masukan &amp; Saran Pengguna
        </h1>
        <p class="mt-1 text-xs text-ink-muted">
          Tinjau ide fitur, laporan kendala, dan permintaan judul anime yang dikirim pengunjung maupun anggota.
        </p>
      </div>

      <button type="button" class="btn-secondary !py-2 text-xs" :disabled="loading" @click="loadFeedback">
        <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" :stroke-width="1.75" />
        Segarkan Data
      </button>
    </div>

    <!-- 4 Kartu Status Interaktif -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <button
        type="button"
        class="rounded-2xl border p-4 text-left transition-colors"
        :class="
          filters.status === 'ALL'
            ? 'border-crimson/50 bg-charcoal-elevated'
            : 'border-white/10 bg-charcoal-elevated/70 hover:border-white/20'
        "
        @click="selectStatusFilter('ALL')"
      >
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[11px] font-semibold uppercase tracking-wider">Total Masukan</span>
          <Inbox class="h-4 w-4 text-sky-400" :stroke-width="1.75" />
        </div>
        <p class="mt-2 font-display text-2xl font-bold text-ink-heading tabular-nums">
          {{ formatNumber(counts.total) }}
        </p>
      </button>

      <button
        type="button"
        class="rounded-2xl border p-4 text-left transition-colors"
        :class="
          filters.status === 'NEW'
            ? 'border-crimson/50 bg-charcoal-elevated'
            : 'border-white/10 bg-charcoal-elevated/70 hover:border-white/20'
        "
        @click="selectStatusFilter('NEW')"
      >
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[11px] font-semibold uppercase tracking-wider">Baru</span>
          <MessageSquarePlus class="h-4 w-4 text-crimson" :stroke-width="1.75" />
        </div>
        <p class="mt-2 font-display text-2xl font-bold text-rose-400 tabular-nums">
          {{ formatNumber(counts.new) }}
        </p>
      </button>

      <button
        type="button"
        class="rounded-2xl border p-4 text-left transition-colors"
        :class="
          filters.status === 'READ'
            ? 'border-ambercine/50 bg-charcoal-elevated'
            : 'border-white/10 bg-charcoal-elevated/70 hover:border-white/20'
        "
        @click="selectStatusFilter('READ')"
      >
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[11px] font-semibold uppercase tracking-wider">Sudah Dibaca</span>
          <MailOpen class="h-4 w-4 text-ambercine" :stroke-width="1.75" />
        </div>
        <p class="mt-2 font-display text-2xl font-bold text-ambercine tabular-nums">
          {{ formatNumber(counts.read) }}
        </p>
      </button>

      <button
        type="button"
        class="rounded-2xl border p-4 text-left transition-colors"
        :class="
          filters.status === 'RESOLVED'
            ? 'border-emeraldok/50 bg-charcoal-elevated'
            : 'border-white/10 bg-charcoal-elevated/70 hover:border-white/20'
        "
        @click="selectStatusFilter('RESOLVED')"
      >
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[11px] font-semibold uppercase tracking-wider">Selesai</span>
          <CheckCircle2 class="h-4 w-4 text-emeraldok" :stroke-width="1.75" />
        </div>
        <p class="mt-2 font-display text-2xl font-bold text-emeraldok tabular-nums">
          {{ formatNumber(counts.resolved) }}
        </p>
      </button>
    </div>

    <!-- Filter Kategori & Pencarian -->
    <form
      class="grid grid-cols-1 gap-3 rounded-2xl border border-white/10 bg-charcoal-elevated p-4 sm:grid-cols-12"
      @submit.prevent="filters.page = 1; loadFeedback()"
    >
      <div class="sm:col-span-4">
        <select v-model="filters.category" class="input-field text-xs" @change="filters.page = 1; loadFeedback()">
          <option value="ALL">Semua Kategori</option>
          <option value="FEATURE">Saran Fitur</option>
          <option value="BUG">Laporan Kendala</option>
          <option value="ANIME_REQUEST">Request Anime</option>
          <option value="OTHER">Lainnya</option>
        </select>
      </div>
      <div class="relative sm:col-span-6">
        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" />
        <input
          v-model="filters.q"
          type="text"
          placeholder="Cari isi masukan, nama pengirim, email, atau halaman..."
          class="input-field !pl-9 text-xs"
        />
      </div>
      <div class="sm:col-span-2">
        <button type="submit" class="btn-primary w-full !py-2.5 text-xs">Cari</button>
      </div>
    </form>

    <!-- Daftar Masukan -->
    <div v-if="loading" class="space-y-3">
      <div v-for="n in 3" :key="n" class="h-36 animate-pulse rounded-2xl bg-charcoal-elevated" />
    </div>

    <div
      v-else-if="items.length === 0"
      class="rounded-2xl border border-dashed border-white/15 bg-charcoal-elevated px-6 py-14 text-center"
    >
      <Inbox class="mx-auto h-9 w-9 text-stone-500" :stroke-width="1.5" />
      <p class="mt-3 text-sm font-semibold text-ink-heading">Belum ada masukan pada filter ini</p>
      <p class="mt-1 text-xs text-ink-muted">
        Masukan dari tombol kanan bawah di halaman publik akan otomatis tampil di sini.
      </p>
    </div>

    <div v-else class="space-y-3.5">
      <article
        v-for="row in items"
        :key="row.feedback_id"
        class="rounded-2xl border bg-charcoal-elevated p-5 transition-colors"
        :class="row.status === 'NEW' ? 'border-crimson/40' : 'border-white/10'"
      >
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-mono text-xs text-stone-500">#{{ row.feedback_id }}</span>
            <span
              class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
              :class="getCategoryMeta(row.category).cls"
            >
              <component :is="getCategoryMeta(row.category).icon" class="h-3 w-3" />
              {{ getCategoryMeta(row.category).label }}
            </span>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
              :class="getStatusMeta(row.status).cls"
            >
              {{ getStatusMeta(row.status).label }}
            </span>
          </div>

          <span class="text-xs text-stone-400 tabular-nums">
            {{ formatDateTimeId(row.created_at) }}
          </span>
        </div>

        <!-- Isi Pesan -->
        <p class="mt-3 whitespace-pre-wrap rounded-xl border border-white/[0.07] bg-charcoal/70 px-4 py-3 text-sm leading-relaxed text-stone-200">
          {{ row.message }}
        </p>

        <!-- Metadata Pengirim & Halaman Asal -->
        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-muted">
          <span>
            Pengirim:
            <RouterLink
              v-if="row.account_username"
              :to="`/u/${row.account_username}`"
              class="font-semibold text-white hover:text-rose-400"
            >
              {{ row.account_username }}
            </RouterLink>
            <strong v-else class="text-stone-200">{{ row.sender_name || 'Pengunjung Tamu' }}</strong>
            <span v-if="row.sender_contact" class="text-stone-400"> ({{ row.sender_contact }})</span>
          </span>

          <RouterLink
            v-if="row.page_url && row.page_url.startsWith('/')"
            :to="row.page_url"
            class="inline-flex items-center gap-1 font-mono text-[11px] text-sky-400 hover:underline"
          >
            Halaman: {{ row.page_url }}
            <ExternalLink class="h-3 w-3" />
          </RouterLink>
        </div>

        <!-- Catatan Admin & Tombol Tindakan -->
        <div class="mt-4 flex flex-col gap-3 border-t border-white/[0.07] pt-3.5 sm:flex-row sm:items-center sm:justify-between">
          <div class="flex flex-1 items-center gap-2">
            <input
              v-model="row.draft_note"
              type="text"
              maxlength="400"
              placeholder="Catatan tindak lanjut internal (opsional)..."
              class="input-field !py-1.5 text-xs"
            />
            <button
              type="button"
              v-tester-lock
              class="btn-secondary shrink-0 !px-3 !py-1.5 text-xs"
              :disabled="busyId === row.feedback_id"
              @click="updateFeedback(row, row.status)"
            >
              <Save class="h-3.5 w-3.5" />
              Simpan
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-1.5">
            <button
              v-if="row.status === 'NEW'"
              type="button"
              v-tester-lock
              class="rounded-lg border border-ambercine/35 bg-ambercine/10 px-3 py-1.5 text-xs font-medium text-ambercine hover:bg-ambercine/20 disabled:opacity-50"
              :disabled="busyId === row.feedback_id"
              @click="updateFeedback(row, 'READ')"
            >
              Tandai Dibaca
            </button>
            <button
              v-if="row.status !== 'RESOLVED'"
              type="button"
              v-tester-lock
              class="rounded-lg border border-emeraldok/35 bg-emeraldok/10 px-3 py-1.5 text-xs font-medium text-emeraldok hover:bg-emeraldok/20 disabled:opacity-50"
              :disabled="busyId === row.feedback_id"
              @click="updateFeedback(row, 'RESOLVED')"
            >
              Tandai Selesai
            </button>
            <button
              type="button"
              v-tester-lock
              class="rounded-lg border border-crimson/35 bg-crimson/10 p-1.5 text-rose-300 hover:bg-crimson/20 disabled:opacity-50"
              title="Hapus masukan"
              :disabled="busyId === row.feedback_id"
              @click="deleteFeedback(row)"
            >
              <Trash2 class="h-3.5 w-3.5" />
            </button>
          </div>
        </div>
      </article>
    </div>

    <!-- Paginasi -->
    <div
      v-if="!loading && pager.total_pages > 1"
      class="flex items-center justify-between rounded-2xl border border-white/10 bg-charcoal-elevated px-4 py-3 text-xs text-ink-muted tabular-nums"
    >
      <span>Halaman {{ pager.current_page }} dari {{ pager.total_pages }} ({{ formatNumber(pager.total_data) }} masukan)</span>
      <div class="flex gap-2">
        <button
          type="button"
          class="btn-secondary !px-3 !py-1.5 text-xs"
          :disabled="filters.page <= 1"
          @click="filters.page--; loadFeedback()"
        >
          <ChevronLeft class="h-3.5 w-3.5" />
        </button>
        <button
          type="button"
          class="btn-secondary !px-3 !py-1.5 text-xs"
          :disabled="filters.page >= pager.total_pages"
          @click="filters.page++; loadFeedback()"
        >
          <ChevronRight class="h-3.5 w-3.5" />
        </button>
      </div>
    </div>
  </div>
</template>
