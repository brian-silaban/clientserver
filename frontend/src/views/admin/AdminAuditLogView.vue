<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue';
import {
  Eye,
  X,
  ChevronLeft,
  ChevronRight,
  RefreshCw,
  Search,
  ShieldCheck,
  RotateCcw,
  ArrowRight,
  Copy,
  Check,
  PlusCircle,
  PencilLine,
  Trash2,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';
import { formatDateTimeId } from '@/utils/formatters';

const toast = useToastStore();
const logs = ref([]);
const pager = ref({ current_page: 1, total_pages: 1, total_data: 0 });
const loading = ref(true);
const selectedLog = ref(null);
const modalTab = ref('changes');
const copiedRaw = ref(false);

const filters = reactive({
  table_name: '',
  operation: '',
  app_user: '',
  page: 1,
});

const TABLE_LABELS = {
  anime: 'Daftar Anime',
  anime_cinema_map: 'Penayangan Bioskop',
  app_user: 'Akun Pengguna',
  user_anime_list: 'Daftar Tontonan',
  anime_review: 'Ulasan Komunitas',
  review_reply: 'Balasan Ulasan',
  review_report: 'Laporan Ulasan',
  user_profile_report: 'Laporan Profil',
  anime_streaming_link: 'Tautan Tonton Legal',
  character: 'Karakter Anime',
  voice_actor: 'Pengisi Suara',
  user_feedback: 'Masukan & Saran',
};

const FIELD_LABELS = {
  user_id: 'ID Pengguna',
  username: 'Username',
  email: 'Email',
  role: 'Peran',
  gender: 'Jenis Kelamin',
  location: 'Domisili',
  birth_date: 'Tanggal Lahir',
  join_date: 'Tanggal Gabung',
  last_online: 'Terakhir Aktif',
  is_active: 'Status Aktif',
  avatar_url: 'Foto Profil',
  bio: 'Bio Profil',
  xp: 'Total XP',
  level: 'Level',
  anime_id: 'ID Anime',
  title: 'Judul',
  title_english: 'Judul Inggris',
  title_japanese: 'Judul Jepang',
  score: 'Skor Referensi',
  community_score: 'Skor Komunitas',
  community_review_count: 'Jumlah Ulasan',
  episodes: 'Jumlah Episode',
  status: 'Status',
  rating: 'Rating',
  body: 'Isi Teks',
  is_spoiler: 'Tanda Spoiler',
  is_hidden: 'Disembunyikan',
  screening_status: 'Status Tayang',
  is_featured: 'Sorotan Utama',
  release_note: 'Catatan Rilis',
  cinema_movie_id: 'ID Film Bioskop',
  platform_name: 'Nama Platform',
  watch_url: 'Tautan Tonton',
  access_type: 'Tipe Akses',
  region: 'Wilayah',
  note: 'Catatan',
  reason: 'Alasan Laporan',
  detail: 'Keterangan',
  admin_note: 'Catatan Admin',
  action_taken: 'Tindakan Diambil',
  version: 'Revisi',
  created_at: 'Dibuat Pada',
  updated_at: 'Diperbarui Pada',
};

const HIDDEN_SENSITIVE_KEYS = new Set(['password_hash']);

const hasActiveFilters = computed(() => Boolean(filters.table_name || filters.operation || filters.app_user.trim()));

function formatNumber(val) {
  return Number(val || 0).toLocaleString('id-ID');
}

function getTableLabel(name) {
  return TABLE_LABELS[name] || name;
}

function getFieldLabel(key) {
  return FIELD_LABELS[key] || key.replace(/_/g, ' ');
}

function getOpMeta(op) {
  if (op === 'INSERT') {
    return {
      label: 'Penambahan',
      short: 'Tambah',
      badge: 'border-emeraldok/30 bg-emeraldok-soft text-emeraldok',
      icon: PlusCircle,
    };
  }
  if (op === 'UPDATE') {
    return {
      label: 'Pembaruan',
      short: 'Ubah',
      badge: 'border-ambercine/30 bg-ambercine-soft text-ambercine',
      icon: PencilLine,
    };
  }
  return {
    label: 'Penghapusan',
    short: 'Hapus',
    badge: 'border-crimson/35 bg-crimson-soft text-rose-300',
    icon: Trash2,
  };
}

function formatActor(row) {
  if (row.actor_username) {
    return { name: row.actor_username, meta: `#${row.app_user}` };
  }
  if (!row.app_user || row.app_user === 'seeder' || row.app_user === 'migration') {
    return { name: 'Sistem', meta: row.app_user === 'seeder' ? 'Pengisian awal' : 'Otomatis' };
  }
  return { name: `Pengguna #${row.app_user}`, meta: '' };
}

function normalizeValue(val) {
  if (val === null || val === undefined || val === '') return '—';
  if (typeof val === 'boolean') return val ? 'Ya' : 'Tidak';
  if (typeof val === 'object') return JSON.stringify(val);
  return String(val);
}

function isSameValue(a, b) {
  return JSON.stringify(a ?? null) === JSON.stringify(b ?? null);
}

/**
 * Menghitung daftar perbedaan kolom antara old_data dan new_data
 * (menyembunyikan kolom sensitif seperti password_hash).
 */
function extractFieldDiffs(row) {
  const oldObj = row?.old_data && typeof row.old_data === 'object' ? row.old_data : {};
  const newObj = row?.new_data && typeof row.new_data === 'object' ? row.new_data : {};

  const keys = Array.from(new Set([...Object.keys(oldObj), ...Object.keys(newObj)])).filter(
    (k) => !HIDDEN_SENSITIVE_KEYS.has(k)
  );

  const allEntries = keys.map((key) => {
    const oldVal = oldObj[key];
    const newVal = newObj[key];
    const changed = !isSameValue(oldVal, newVal);
    return {
      key,
      label: getFieldLabel(key),
      oldRaw: oldVal,
      newRaw: newVal,
      oldText: normalizeValue(oldVal),
      newText: normalizeValue(newVal),
      changed,
    };
  });

  // Abaikan perubahan metadata timestamp/version saja bila ada perubahan data substansial
  const changedEntries = allEntries.filter((e) => e.changed);
  const meaningfulChanges = changedEntries.filter((e) => !['updated_at', 'version'].includes(e.key));

  return {
    allEntries,
    changedEntries: meaningfulChanges.length > 0 ? meaningfulChanges : changedEntries,
  };
}

function summarizeRow(row) {
  if (row.operation === 'UPDATE') {
    const { changedEntries } = extractFieldDiffs(row);
    if (changedEntries.length === 0) return 'Tidak ada perubahan nilai kolom';
    if (changedEntries.length === 1) {
      const f = changedEntries[0];
      const oldShort = f.oldText.length > 22 ? `${f.oldText.slice(0, 20)}…` : f.oldText;
      const newShort = f.newText.length > 22 ? `${f.newText.slice(0, 20)}…` : f.newText;
      return `${f.label}: ${oldShort} → ${newShort}`;
    }
    const previewNames = changedEntries
      .slice(0, 2)
      .map((f) => f.label)
      .join(', ');
    const extra = changedEntries.length > 2 ? ` +${changedEntries.length - 2} lainnya` : '';
    return `${changedEntries.length} kolom diubah (${previewNames}${extra})`;
  }

  const target = row.operation === 'INSERT' ? row.new_data : row.old_data;
  if (!target || typeof target !== 'object') {
    return row.operation === 'INSERT' ? 'Data baru ditambahkan' : 'Data dihapus dari sistem';
  }
  const headline = target.title || target.username || target.platform_name || target.reason || '';
  if (headline) {
    const short = String(headline).length > 42 ? `${String(headline).slice(0, 40)}…` : String(headline);
    return row.operation === 'INSERT' ? `Menambahkan "${short}"` : `Menghapus "${short}"`;
  }
  return row.operation === 'INSERT' ? 'Data baru dicatat' : 'Data dihapus';
}

const selectedDiffs = computed(() => {
  if (!selectedLog.value) return { allEntries: [], changedEntries: [] };
  return extractFieldDiffs(selectedLog.value);
});

function openDetail(row) {
  selectedLog.value = row;
  modalTab.value = 'changes';
  copiedRaw.value = false;
}

function closeDetail() {
  selectedLog.value = null;
}

function onKeydown(e) {
  if (e.key === 'Escape' && selectedLog.value) {
    closeDetail();
  }
}

async function copySelectedSnapshot() {
  if (!selectedLog.value) return;
  try {
    const payload = {
      id: selectedLog.value.id,
      kategori: getTableLabel(selectedLog.value.table_name),
      aktivitas: getOpMeta(selectedLog.value.operation).label,
      id_data: selectedLog.value.row_pk,
      pelaku: formatActor(selectedLog.value).name,
      waktu: selectedLog.value.changed_at,
      sebelum: selectedLog.value.old_data,
      sesudah: selectedLog.value.new_data,
    };
    await navigator.clipboard.writeText(JSON.stringify(payload, null, 2));
    copiedRaw.value = true;
    toast.success('Rincian catatan audit disalin ke papan klip.');
    setTimeout(() => {
      copiedRaw.value = false;
    }, 2000);
  } catch {
    toast.error('Tidak dapat menyalin rincian audit.');
  }
}

function setQuickOperation(op) {
  filters.operation = op;
  filters.page = 1;
  loadLogs();
}

function resetFilters() {
  filters.table_name = '';
  filters.operation = '';
  filters.app_user = '';
  filters.page = 1;
  loadLogs();
}

async function loadLogs() {
  loading.value = true;
  const params = new URLSearchParams({
    page: String(filters.page),
    per_page: '20',
  });
  if (filters.table_name) params.set('table_name', filters.table_name);
  if (filters.operation) params.set('operation', filters.operation);
  if (filters.app_user.trim()) params.set('app_user', filters.app_user.trim());

  try {
    const res = await http.get(`/admin/audit-logs?${params.toString()}`, { fresh: true });
    logs.value = res.data || [];
    pager.value = res.pager || { current_page: 1, total_pages: 1, total_data: 0 };
  } catch (err) {
    toast.error(err.message || 'Gagal memuat audit log.');
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  loadLogs();
  window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/10 pb-5">
      <div>
        <div class="inline-flex items-center gap-2 font-mono text-[11px] font-semibold uppercase tracking-[0.16em] text-crimson">
          <ShieldCheck class="h-3.5 w-3.5 text-emeraldok" />
          Riwayat Aktivitas &middot; Hanya Baca
        </div>
        <h1 class="mt-1.5 font-display text-2xl font-bold tracking-tight text-ink-heading sm:text-3xl">
          Audit Log Aktivitas
        </h1>
        <p class="mt-1 text-xs text-ink-muted">
          Rekaman permanen setiap penambahan, pembaruan, dan penghapusan data penting pada sistem (tidak dapat diubah atau dihapus).
        </p>
      </div>

      <div class="flex items-center gap-2.5">
        <span class="rounded-full border border-white/10 bg-charcoal-elevated px-3 py-1.5 font-mono text-xs text-stone-300 tabular-nums">
          {{ formatNumber(pager.total_data) }} catatan
        </span>
        <button type="button" class="btn-secondary !py-2 text-xs" :disabled="loading" @click="loadLogs">
          <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" :stroke-width="1.75" />
          Segarkan
        </button>
      </div>
    </div>

    <!-- Filter Cepat & Toolbar -->
    <form
      class="space-y-3 rounded-2xl border border-white/10 bg-charcoal-elevated p-4"
      @submit.prevent="filters.page = 1; loadLogs()"
    >
      <!-- Pill Filter Operasi -->
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5">
          <button
            v-for="opt in [
              { value: '', label: 'Semua Aktivitas' },
              { value: 'INSERT', label: 'Penambahan' },
              { value: 'UPDATE', label: 'Pembaruan' },
              { value: 'DELETE', label: 'Penghapusan' },
            ]"
            :key="opt.value || 'all'"
            type="button"
            class="rounded-full border px-3 py-1 text-xs font-medium transition-colors"
            :class="
              filters.operation === opt.value
                ? 'border-crimson bg-crimson text-white'
                : 'border-white/10 bg-white/[0.03] text-stone-300 hover:bg-white/10'
            "
            @click="setQuickOperation(opt.value)"
          >
            {{ opt.label }}
          </button>
        </div>

        <button
          v-if="hasActiveFilters"
          type="button"
          class="inline-flex items-center gap-1.5 text-xs font-medium text-rose-400 hover:text-rose-300"
          @click="resetFilters"
        >
          <RotateCcw class="h-3.5 w-3.5" />
          Reset Filter
        </button>
      </div>

      <!-- Baris Filter Kategori & Pencarian Pelaku -->
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
        <div class="sm:col-span-5">
          <select v-model="filters.table_name" class="input-field text-xs" @change="filters.page = 1; loadLogs()">
            <option value="">Semua Kategori Data</option>
            <option value="anime">Daftar Anime</option>
            <option value="character">Karakter Anime</option>
            <option value="voice_actor">Pengisi Suara</option>
            <option value="anime_cinema_map">Penayangan Bioskop</option>
            <option value="app_user">Akun Pengguna</option>
            <option value="user_anime_list">Daftar Tontonan</option>
            <option value="anime_review">Ulasan Komunitas</option>
            <option value="review_reply">Balasan Ulasan</option>
            <option value="review_report">Laporan Ulasan</option>
            <option value="user_profile_report">Laporan Profil</option>
            <option value="user_feedback">Masukan &amp; Saran</option>
            <option value="anime_streaming_link">Tautan Tonton Legal</option>
          </select>
        </div>

        <div class="relative sm:col-span-5">
          <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" />
          <input
            v-model="filters.app_user"
            type="text"
            placeholder="Cari username atau ID pelaku..."
            class="input-field !pl-9 text-xs"
          />
        </div>

        <div class="sm:col-span-2">
          <button type="submit" class="btn-primary w-full !py-2.5 text-xs">Terapkan</button>
        </div>
      </div>
    </form>

    <!-- Tabel Audit Log -->
    <div class="overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-white/10 text-left text-xs">
          <thead class="bg-subtle/60 text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
            <tr>
              <th class="px-4 py-3.5">Waktu &amp; ID</th>
              <th class="px-4 py-3.5">Kategori Data</th>
              <th class="px-4 py-3.5">Aktivitas</th>
              <th class="px-4 py-3.5">Ringkasan Perubahan</th>
              <th class="px-4 py-3.5">Pelaku</th>
              <th class="px-4 py-3.5 text-right">Rincian</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/[0.07]">
            <tr v-if="loading">
              <td colspan="6" class="px-4 py-12 text-center text-ink-muted">Memuat riwayat audit log...</td>
            </tr>
            <tr v-else-if="logs.length === 0">
              <td colspan="6" class="px-4 py-12 text-center">
                <p class="text-sm font-semibold text-ink-heading">Belum ada catatan yang cocok</p>
                <p class="mt-1 text-xs text-ink-muted">Coba ubah filter kategori data atau jenis aktivitas di atas.</p>
              </td>
            </tr>
            <tr
              v-for="row in logs"
              v-else
              :key="row.id"
              class="transition-colors hover:bg-white/[0.025]"
            >
              <td class="whitespace-nowrap px-4 py-3 tabular-nums">
                <p class="font-medium text-ink-heading">{{ formatDateTimeId(row.changed_at) }}</p>
                <p class="mt-0.5 font-mono text-[11px] text-stone-500">Log #{{ row.id }}</p>
              </td>

              <td class="whitespace-nowrap px-4 py-3">
                <p class="font-semibold text-ink-heading">{{ getTableLabel(row.table_name) }}</p>
                <p class="mt-0.5 font-mono text-[11px] text-stone-500">ID Data #{{ row.row_pk }}</p>
              </td>

              <td class="whitespace-nowrap px-4 py-3">
                <span
                  class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                  :class="getOpMeta(row.operation).badge"
                >
                  <component :is="getOpMeta(row.operation).icon" class="h-3 w-3" />
                  {{ getOpMeta(row.operation).label }}
                </span>
              </td>

              <td class="max-w-xs px-4 py-3">
                <p class="truncate text-stone-300" :title="summarizeRow(row)">
                  {{ summarizeRow(row) }}
                </p>
              </td>

              <td class="whitespace-nowrap px-4 py-3">
                <p class="font-medium text-ink-heading">{{ formatActor(row).name }}</p>
                <p v-if="formatActor(row).meta" class="mt-0.5 font-mono text-[11px] text-stone-500">
                  {{ formatActor(row).meta }}
                </p>
              </td>

              <td class="whitespace-nowrap px-4 py-3 text-right">
                <button
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/[0.03] px-3 py-1.5 text-xs font-medium text-stone-200 transition-colors hover:border-crimson/40 hover:bg-crimson/10 hover:text-rose-300"
                  @click="openDetail(row)"
                >
                  <Eye class="h-3.5 w-3.5" :stroke-width="1.75" />
                  Rincian
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Paginasi -->
      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 px-4 py-3 text-xs text-ink-muted tabular-nums">
        <span>
          Halaman <strong class="text-white">{{ pager.current_page }}</strong> dari
          <strong class="text-white">{{ pager.total_pages }}</strong>
          ({{ formatNumber(pager.total_data) }} catatan)
        </span>
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="btn-secondary !px-3 !py-1.5 text-xs"
            :disabled="filters.page <= 1"
            @click="filters.page--; loadLogs()"
          >
            <ChevronLeft class="h-3.5 w-3.5" />
            Sebelumnya
          </button>
          <button
            type="button"
            class="btn-secondary !px-3 !py-1.5 text-xs"
            :disabled="filters.page >= pager.total_pages"
            @click="filters.page++; loadLogs()"
          >
            Berikutnya
            <ChevronRight class="h-3.5 w-3.5" />
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Rincian Perubahan Audit (Visual Diff Cerdas) -->
    <Transition name="modal-fade">
      <div
        v-if="selectedLog"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
        @click.self="closeDetail"
      >
        <div class="flex max-h-[88vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-white/15 bg-charcoal-elevated shadow-2xl">
          <!-- Header Modal -->
          <div class="flex items-start justify-between gap-4 border-b border-white/10 px-6 py-4">
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                  :class="getOpMeta(selectedLog.operation).badge"
                >
                  <component :is="getOpMeta(selectedLog.operation).icon" class="h-3 w-3" />
                  {{ getOpMeta(selectedLog.operation).label }}
                </span>
                <span class="font-mono text-xs text-stone-400">Log #{{ selectedLog.id }}</span>
              </div>
              <h2 class="mt-1.5 font-display text-xl font-bold text-ink-heading">
                {{ getTableLabel(selectedLog.table_name) }}
                <span class="font-mono text-sm font-normal text-stone-400">#{{ selectedLog.row_pk }}</span>
              </h2>
              <p class="mt-1 text-xs text-ink-muted">
                Pelaku: <strong class="text-stone-200">{{ formatActor(selectedLog).name }}</strong>
                <span v-if="formatActor(selectedLog).meta" class="text-stone-500"> ({{ formatActor(selectedLog).meta }})</span>
                &middot; {{ formatDateTimeId(selectedLog.changed_at) }}
              </p>
            </div>

            <div class="flex items-center gap-1.5">
              <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-white/[0.04] px-2.5 py-1.5 text-xs text-stone-300 hover:bg-white/10 hover:text-white"
                @click="copySelectedSnapshot"
              >
                <Check v-if="copiedRaw" class="h-3.5 w-3.5 text-emeraldok" />
                <Copy v-else class="h-3.5 w-3.5" />
                {{ copiedRaw ? 'Disalin' : 'Salin' }}
              </button>
              <button
                type="button"
                class="rounded-lg p-1.5 text-stone-400 hover:bg-white/10 hover:text-white"
                aria-label="Tutup rincian"
                @click="closeDetail"
              >
                <X class="h-5 w-5" />
              </button>
            </div>
          </div>

          <!-- Tab Switcher Modal -->
          <div class="flex items-center justify-between border-b border-white/10 bg-charcoal/50 px-6 py-2.5">
            <div class="flex items-center gap-1.5">
              <button
                type="button"
                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors"
                :class="
                  modalTab === 'changes'
                    ? 'bg-crimson text-white'
                    : 'text-stone-400 hover:bg-white/5 hover:text-white'
                "
                @click="modalTab = 'changes'"
              >
                {{
                  selectedLog.operation === 'UPDATE'
                    ? `Kolom Berubah (${selectedDiffs.changedEntries.length})`
                    : 'Ringkasan Data'
                }}
              </button>
              <button
                type="button"
                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors"
                :class="
                  modalTab === 'all'
                    ? 'bg-crimson text-white'
                    : 'text-stone-400 hover:bg-white/5 hover:text-white'
                "
                @click="modalTab = 'all'"
              >
                Semua Kolom ({{ selectedDiffs.allEntries.length }})
              </button>
            </div>
            <span class="hidden text-[11px] text-stone-500 sm:inline">Tekan Esc untuk menutup</span>
          </div>

          <!-- Isi Modal -->
          <div class="flex-1 overflow-y-auto p-6">
            <!-- Tab 1: Ringkasan Perubahan (Fokus pada yang berubah) -->
            <template v-if="modalTab === 'changes'">
              <div v-if="selectedLog.operation === 'UPDATE'" class="space-y-3">
                <div
                  v-if="selectedDiffs.changedEntries.length === 0"
                  class="rounded-xl border border-white/10 bg-charcoal/70 p-6 text-center text-xs text-ink-muted"
                >
                  Tidak ada perubahan nilai kolom yang terdeteksi pada pembaruan ini.
                </div>

                <div
                  v-for="item in selectedDiffs.changedEntries"
                  :key="item.key"
                  class="rounded-xl border border-white/10 bg-charcoal/70 p-4"
                >
                  <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-400">
                    {{ item.label }}
                  </p>
                  <div class="mt-2.5 grid items-center gap-2.5 sm:grid-cols-[1fr_auto_1fr]">
                    <div class="rounded-lg border border-crimson/25 bg-crimson/10 px-3 py-2 text-xs text-rose-200 break-words">
                      <span class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-rose-400">
                        Sebelum
                      </span>
                      <span class="whitespace-pre-wrap">{{ item.oldText }}</span>
                    </div>
                    <ArrowRight class="hidden h-4 w-4 text-stone-500 sm:block" />
                    <div class="rounded-lg border border-emeraldok/25 bg-emeraldok/10 px-3 py-2 text-xs text-emerald-200 break-words">
                      <span class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-emeraldok">
                        Sesudah
                      </span>
                      <span class="whitespace-pre-wrap">{{ item.newText }}</span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Untuk INSERT atau DELETE: tampilkan daftar kolom rapi -->
              <div v-else class="divide-y divide-white/[0.07] rounded-xl border border-white/10 bg-charcoal/70">
                <div
                  v-for="item in selectedDiffs.allEntries"
                  :key="item.key"
                  class="grid gap-1 px-4 py-2.5 text-xs sm:grid-cols-12 sm:gap-4"
                >
                  <span class="font-semibold text-stone-400 sm:col-span-4">{{ item.label }}</span>
                  <span
                    class="whitespace-pre-wrap break-words sm:col-span-8"
                    :class="selectedLog.operation === 'INSERT' ? 'text-emerald-200' : 'text-rose-200'"
                  >
                    {{ selectedLog.operation === 'INSERT' ? item.newText : item.oldText }}
                  </span>
                </div>
              </div>
            </template>

            <!-- Tab 2: Perbandingan Semua Kolom -->
            <template v-else>
              <div class="overflow-hidden rounded-xl border border-white/10 bg-charcoal/70">
                <table class="min-w-full divide-y divide-white/10 text-left text-xs">
                  <thead class="bg-white/[0.03] text-[11px] font-semibold uppercase tracking-wider text-stone-400">
                    <tr>
                      <th class="px-3.5 py-2.5">Kolom</th>
                      <th class="px-3.5 py-2.5 text-rose-300">Sebelum</th>
                      <th class="px-3.5 py-2.5 text-emeraldok">Sesudah</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-white/[0.06]">
                    <tr
                      v-for="item in selectedDiffs.allEntries"
                      :key="item.key"
                      :class="item.changed ? 'bg-ambercine/[0.06]' : ''"
                    >
                      <td class="whitespace-nowrap px-3.5 py-2.5 font-medium text-stone-300">
                        <span>{{ item.label }}</span>
                        <span
                          v-if="item.changed"
                          class="ml-1.5 rounded bg-ambercine-soft px-1.5 py-0.5 text-[10px] font-semibold text-ambercine"
                        >
                          Berubah
                        </span>
                      </td>
                      <td class="max-w-xs break-words px-3.5 py-2.5 text-stone-400">
                        {{ item.oldText }}
                      </td>
                      <td
                        class="max-w-xs break-words px-3.5 py-2.5"
                        :class="item.changed ? 'font-medium text-emerald-200' : 'text-stone-300'"
                      >
                        {{ item.newText }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
          </div>
        </div>
      </div>
    </Transition>
  </div>
</template>
