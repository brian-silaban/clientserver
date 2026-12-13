<script setup>
import { ref, reactive, onMounted } from 'vue';
import { Plus, Save, Trash2, ExternalLink, Search, ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import AnimeSearchSelect from '@/components/AnimeSearchSelect.vue';
import { getAccessTypeBadge } from '@/utils/formatters';

const toast = useToastStore();
const confirmDialog = useConfirmStore();
const links = ref([]);
const pager = ref({ current_page: 1, total_pages: 1, total_data: 0 });
const loading = ref(true);
const creating = ref(false);
const busyLinkId = ref(null);
const searchQuery = ref('');
const page = ref(1);

const newForm = reactive({
  anime_id: '',
  platform_name: 'Crunchyroll',
  watch_url: '',
  access_type: 'SUBSCRIPTION',
  region: 'ID',
  note: '',
});

const platformPresets = [
  'Crunchyroll',
  'Netflix',
  'Muse Indonesia',
  'Ani-One Asia',
  'Bstation',
  'iQIYI',
  'Prime Video',
];

async function loadLinks() {
  loading.value = true;
  const params = new URLSearchParams({
    page: String(page.value),
    per_page: '20',
  });
  if (searchQuery.value.trim() !== '') {
    params.set('q', searchQuery.value.trim());
  }

  try {
    const res = await http.get(`/admin/streaming-links?${params.toString()}`);
    links.value = (res.data || []).map((row) => ({ ...row }));
    pager.value = res.pager || { current_page: 1, total_pages: 1, total_data: 0 };
  } catch (err) {
    toast.error(err.message || 'Gagal memuat tautan tonton legal.');
  } finally {
    loading.value = false;
  }
}

async function createLink() {
  creating.value = true;
  try {
    await http.post('/admin/streaming-links', {
      anime_id: Number(newForm.anime_id),
      platform_name: newForm.platform_name,
      watch_url: newForm.watch_url,
      access_type: newForm.access_type,
      region: newForm.region,
      note: newForm.note,
    });
    toast.success('Tautan tonton legal berhasil ditambahkan.');
    Object.assign(newForm, {
      anime_id: '',
      platform_name: 'Crunchyroll',
      watch_url: '',
      access_type: 'SUBSCRIPTION',
      region: 'ID',
      note: '',
    });
    page.value = 1;
    await loadLinks();
  } catch (err) {
    const detail = err.errors ? Object.values(err.errors).join(' ') : err.message;
    toast.error(detail || 'Gagal menambahkan tautan.');
  } finally {
    creating.value = false;
  }
}

async function updateLink(row) {
  busyLinkId.value = row.link_id;
  try {
    await http.put(`/admin/streaming-links/${row.link_id}`, {
      platform_name: row.platform_name,
      watch_url: row.watch_url,
      access_type: row.access_type,
      region: row.region,
      note: row.note || '',
      version: row.version,
    });
    toast.success(`Tautan ${row.platform_name} untuk "${row.anime_title}" diperbarui.`);
    await loadLinks();
  } catch (err) {
    const detail = err.errors ? Object.values(err.errors).join(' ') : err.message;
    toast.error(detail || 'Gagal memperbarui tautan.');
  } finally {
    busyLinkId.value = null;
  }
}

async function deleteLink(row) {
  const confirmed = await confirmDialog.ask({
    title: 'Hapus Tautan Legal?',
    message: `Hapus tautan ${row.platform_name} untuk "${row.anime_title}"?`,
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) {
    return;
  }

  busyLinkId.value = row.link_id;
  try {
    await http.delete(`/admin/streaming-links/${row.link_id}`);
    toast.info('Tautan tonton legal berhasil dihapus.');
    await loadLinks();
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus tautan.');
  } finally {
    busyLinkId.value = null;
  }
}

onMounted(loadLinks);
</script>

<template>
  <div class="space-y-6">
    <div>
      <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
        Kurasi Platform · Tonton Legal
      </p>
      <h1 class="mt-1 font-display text-2xl font-bold text-ink-heading">
        Kelola Tautan Tonton Legal
      </h1>
      <p class="mt-1 text-sm text-ink-muted">
        Kurasi tautan resmi ke platform streaming anime legal (Crunchyroll, Netflix, Muse Indonesia, Bstation, iQIYI, dll.) yang ditampilkan pada halaman detail anime.
      </p>
    </div>

    <!-- Form Tambah Tautan Legal -->
    <form class="ticket-card grid grid-cols-1 gap-3 p-5 sm:grid-cols-12" @submit.prevent="createLink">
      <div class="sm:col-span-4">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Pilih Judul Anime *</label>
        <AnimeSearchSelect
          v-model="newForm.anime_id"
          required
          placeholder="Ketik judul anime (contoh: Naruto, Kimi)..."
        />
      </div>
      <div class="sm:col-span-2">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Platform *</label>
        <input
          v-model="newForm.platform_name"
          type="text"
          list="platform-presets"
          required
          class="input-field"
        />
        <datalist id="platform-presets">
          <option v-for="p in platformPresets" :key="p" :value="p" />
        </datalist>
      </div>
      <div class="sm:col-span-4">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">URL Tonton (wajib https://) *</label>
        <input
          v-model="newForm.watch_url"
          type="url"
          required
          placeholder="https://www.crunchyroll.com/..."
          class="input-field font-mono text-xs"
        />
      </div>
      <div class="sm:col-span-2">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Jenis Akses</label>
        <select v-model="newForm.access_type" class="input-field">
          <option value="FREE">Gratis</option>
          <option value="FREEMIUM">Freemium</option>
          <option value="SUBSCRIPTION">Langganan</option>
          <option value="RENT">Sewa / Beli</option>
        </select>
      </div>
      <div class="sm:col-span-2">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Region</label>
        <input v-model="newForm.region" type="text" maxlength="20" class="input-field font-mono uppercase" />
      </div>
      <div class="sm:col-span-8">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Catatan Singkat (Opsional)</label>
        <input
          v-model="newForm.note"
          type="text"
          maxlength="120"
          placeholder="Contoh: Subtitle Bahasa Indonesia resmi tersedia..."
          class="input-field"
        />
      </div>
      <div class="flex items-end sm:col-span-2">
        <button type="submit" v-tester-lock class="btn-primary w-full" :disabled="creating">
          <Plus class="h-4 w-4" :stroke-width="1.75" />
          Tambah
        </button>
      </div>
    </form>

    <!-- Pencarian Daftar Tautan -->
    <form class="flex gap-2" @submit.prevent="page = 1; loadLinks()">
      <div class="relative max-w-md flex-1">
        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted" :stroke-width="1.75" />
        <input
          v-model="searchQuery"
          type="text"
          placeholder="Cari judul anime atau nama platform..."
          class="input-field !pl-9 text-xs"
        />
      </div>
      <button type="submit" class="btn-secondary !py-2 text-xs">Cari</button>
    </form>

    <!-- Tabel Tautan -->
    <div class="overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-white/10 text-left text-xs">
          <thead class="bg-subtle/60 font-semibold uppercase text-ink-muted">
            <tr>
              <th class="px-4 py-3">Anime</th>
              <th class="px-4 py-3">Platform &amp; Akses</th>
              <th class="px-4 py-3">URL &amp; Catatan</th>
              <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/10">
            <tr v-if="loading">
              <td colspan="4" class="px-4 py-8 text-center text-ink-muted">Memuat tautan legal...</td>
            </tr>
            <tr v-else-if="links.length === 0">
              <td colspan="4" class="px-4 py-8 text-center text-ink-muted">Belum ada tautan tonton legal yang terdaftar.</td>
            </tr>
            <tr v-for="row in links" v-else :key="row.link_id" class="align-top">
              <td class="px-4 py-3">
                <p class="font-semibold text-ink-heading">{{ row.anime_title }}</p>
                <p class="font-mono text-[11px] text-ink-muted">ID #{{ row.anime_id }} · Revisi {{ row.version }}</p>
              </td>
              <td class="space-y-1.5 px-4 py-3">
                <input v-model="row.platform_name" type="text" class="input-field !w-36 !py-1 text-xs font-semibold" />
                <div class="flex items-center gap-1.5">
                  <select v-model="row.access_type" class="input-field !w-32 !py-1 text-[11px]">
                    <option value="FREE">Gratis</option>
                    <option value="FREEMIUM">Freemium</option>
                    <option value="SUBSCRIPTION">Langganan</option>
                    <option value="RENT">Sewa / Beli</option>
                  </select>
                  <span
                    class="rounded border px-1.5 py-0.5 text-[10px] font-semibold"
                    :class="getAccessTypeBadge(row.access_type).className"
                  >
                    {{ row.region }}
                  </span>
                </div>
              </td>
              <td class="min-w-[260px] space-y-1.5 px-4 py-3">
                <div class="flex items-center gap-1.5">
                  <input v-model="row.watch_url" type="url" class="input-field !py-1 font-mono text-[11px]" />
                  <a
                    :href="row.watch_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="rounded-lg border border-white/10 p-1.5 text-ink-muted hover:border-crimson hover:text-crimson"
                    title="Buka tautan"
                  >
                    <ExternalLink class="h-3.5 w-3.5" :stroke-width="1.75" />
                  </a>
                </div>
                <input
                  v-model="row.note"
                  type="text"
                  placeholder="Catatan opsional..."
                  class="input-field !py-1 text-[11px]"
                />
              </td>
              <td class="px-4 py-3 text-right">
                <div class="inline-flex gap-1.5">
                  <button
                    type="button"
                    v-tester-lock
                    class="btn-primary !px-2.5 !py-1.5 text-xs"
                    :disabled="busyLinkId === row.link_id"
                    @click="updateLink(row)"
                  >
                    <Save class="h-3.5 w-3.5" :stroke-width="1.75" />
                    Simpan
                  </button>
                  <button
                    type="button"
                    v-tester-lock
                    class="btn-secondary !px-2.5 !py-1.5 text-xs text-crimson hover:bg-crimson-soft/40"
                    :disabled="busyLinkId === row.link_id"
                    @click="deleteLink(row)"
                  >
                    <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex items-center justify-between border-t border-white/10 px-4 py-3 text-xs text-ink-muted tabular-nums">
        <span>Halaman {{ pager.current_page }} dari {{ pager.total_pages }} ({{ pager.total_data }} tautan)</span>
        <div class="flex gap-2">
          <button type="button" class="btn-secondary !px-3 !py-1.5" :disabled="page <= 1" @click="page--; loadLinks()">
            <ChevronLeft class="h-3.5 w-3.5" />
          </button>
          <button type="button" class="btn-secondary !px-3 !py-1.5" :disabled="page >= pager.total_pages" @click="page++; loadLinks()">
            <ChevronRight class="h-3.5 w-3.5" />
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
