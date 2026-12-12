<script setup>
import { ref, reactive, onMounted } from 'vue';
import { Plus, Trash2, Save } from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import AnimeSearchSelect from '@/components/AnimeSearchSelect.vue';
import { getScreeningBadge } from '@/utils/formatters';

const toast = useToastStore();
const confirmDialog = useConfirmStore();
const mappings = ref([]);
const cinemaMovies = ref([]);
const loading = ref(true);
const creating = ref(false);
const busyMapId = ref(null);

const newForm = reactive({
  anime_id: '',
  cinema_movie_id: '',
  screening_status: 'NOW_SHOWING',
  is_featured: false,
  release_note: '',
});

async function loadMappings() {
  loading.value = true;
  try {
    const [mapRes, movieRes] = await Promise.all([
      http.get('/admin/theatrical'),
      http.get('/cinema/movies?anime_only=1').catch(() => ({ data: [] })),
    ]);
    mappings.value = (mapRes.data || []).map((row) => ({ ...row }));
    cinemaMovies.value = movieRes.data || [];
  } catch (err) {
    toast.error(err.message || 'Gagal memuat pemetaan anime bioskop.');
  } finally {
    loading.value = false;
  }
}

async function createMapping() {
  creating.value = true;
  try {
    await http.post('/admin/theatrical', {
      anime_id: Number(newForm.anime_id),
      cinema_movie_id: Number(newForm.cinema_movie_id),
      screening_status: newForm.screening_status,
      is_featured: newForm.is_featured,
      release_note: newForm.release_note,
    });
    toast.success('Pemetaan anime ke bioskop berhasil ditambahkan.');
    Object.assign(newForm, {
      anime_id: '',
      cinema_movie_id: '',
      screening_status: 'NOW_SHOWING',
      is_featured: false,
      release_note: '',
    });
    await loadMappings();
  } catch (err) {
    toast.error(err.message || 'Gagal menambahkan pemetaan.');
  } finally {
    creating.value = false;
  }
}

async function updateMapping(row) {
  busyMapId.value = row.map_id;
  try {
    await http.put(`/admin/theatrical/${row.map_id}`, {
      screening_status: row.screening_status,
      is_featured: row.is_featured,
      release_note: row.release_note || '',
      version: row.version,
    });
    toast.success(`Pemetaan "${row.anime_title}" diperbarui.`);
    await loadMappings();
  } catch (err) {
    toast.error(err.message || 'Gagal memperbarui pemetaan.');
  } finally {
    busyMapId.value = null;
  }
}

async function deleteMapping(row) {
  const confirmed = await confirmDialog.ask({
    title: 'Hapus Pemetaan Bioskop?',
    message: `Hapus pemetaan bioskop untuk "${row.anime_title}"?`,
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) return;
  busyMapId.value = row.map_id;
  try {
    await http.delete(`/admin/theatrical/${row.map_id}`);
    toast.info('Pemetaan berhasil dihapus.');
    await loadMappings();
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus pemetaan.');
  } finally {
    busyMapId.value = null;
  }
}

onMounted(loadMappings);
</script>

<template>
  <div class="space-y-6">
    <div>
      <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
        Penayangan Bioskop · Kota Medan
      </p>
      <h1 class="mt-1 font-display text-2xl font-bold text-ink-heading">
        Pemetaan Anime Tayang di Bioskop Medan
      </h1>
      <p class="mt-1 text-sm text-ink-muted">
        Mengatur judul anime yang ditampilkan di halaman publik Bioskop Medan beserta status penayangannya.
      </p>
    </div>

    <!-- Form Tambah Pemetaan -->
    <form class="ticket-card grid grid-cols-1 gap-3 p-5 sm:grid-cols-12" @submit.prevent="createMapping">
      <div class="sm:col-span-4">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Pilih Judul Anime *</label>
        <AnimeSearchSelect
          v-model="newForm.anime_id"
          required
          placeholder="Ketik judul anime untuk dipetakan..."
        />
      </div>
      <div class="sm:col-span-3">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Film Anime di Bioskop *</label>
        <select v-if="cinemaMovies.length > 0" v-model="newForm.cinema_movie_id" required class="input-field text-xs">
          <option value="" disabled>Pilih film anime bioskop...</option>
          <option v-for="m in cinemaMovies" :key="m.movie_id" :value="m.movie_id">
            {{ m.title }} (#{{ m.movie_id }})
          </option>
        </select>
        <input v-else v-model="newForm.cinema_movie_id" type="number" required placeholder="ID film bioskop" class="input-field tabular-nums" />
      </div>
      <div class="sm:col-span-2">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Status Tayang</label>
        <select v-model="newForm.screening_status" class="input-field">
          <option value="NOW_SHOWING">Sedang Tayang</option>
          <option value="UPCOMING">Akan Tayang</option>
          <option value="ENDED">Selesai Tayang</option>
        </select>
      </div>
      <div class="sm:col-span-3">
        <label class="mb-1 block text-xs font-semibold text-ink-muted">Catatan Penayangan</label>
        <input v-model="newForm.release_note" type="text" placeholder="Tayang di Delipark XXI..." class="input-field" />
      </div>
      <div class="flex justify-end sm:col-span-12">
        <button type="submit" class="btn-primary" :disabled="creating">
          <Plus class="h-4 w-4" :stroke-width="1.75" />
          Tambah Pemetaan
        </button>
      </div>
    </form>

    <!-- Daftar Pemetaan -->
    <div class="overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-white/10 text-left text-sm">
          <thead class="bg-subtle/60 text-xs font-semibold uppercase text-ink-muted">
            <tr>
              <th class="px-4 py-3">Judul Anime</th>
              <th class="px-4 py-3">ID Film Bioskop</th>
              <th class="px-4 py-3">Status Tayang</th>
              <th class="px-4 py-3">Spotlight</th>
              <th class="px-4 py-3">Catatan</th>
              <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/10">
            <tr v-if="loading">
              <td colspan="6" class="px-4 py-8 text-center text-ink-muted">Memuat pemetaan...</td>
            </tr>
            <tr v-for="row in mappings" v-else :key="row.map_id">
              <td class="px-4 py-3">
                <p class="font-semibold text-ink-heading">{{ row.anime_title }}</p>
                <p class="font-mono text-xs text-ink-muted">ID #{{ row.anime_id }} · Revisi {{ row.version }}</p>
              </td>
              <td class="px-4 py-3 font-mono text-xs tabular-nums">#{{ row.cinema_movie_id }}</td>
              <td class="px-4 py-3">
                <select v-model="row.screening_status" class="input-field !w-36 !py-1.5 text-xs">
                  <option value="NOW_SHOWING">Sedang Tayang</option>
                  <option value="UPCOMING">Akan Tayang</option>
                  <option value="ENDED">Selesai Tayang</option>
                </select>
                <span
                  class="mt-1 inline-block rounded px-1.5 py-0.5 text-[10px] font-semibold"
                  :class="getScreeningBadge(row.screening_status).className"
                >
                  {{ getScreeningBadge(row.screening_status).label }}
                </span>
              </td>
              <td class="px-4 py-3">
                <label class="inline-flex items-center gap-1.5 text-xs">
                  <input v-model="row.is_featured" type="checkbox" class="rounded border-white/15 text-crimson focus:ring-crimson" />
                  Featured
                </label>
              </td>
              <td class="px-4 py-3">
                <input v-model="row.release_note" type="text" class="input-field !min-w-[180px] !py-1.5 text-xs" />
              </td>
              <td class="px-4 py-3 text-right">
                <div class="inline-flex gap-1.5">
                  <button
                    type="button"
                    class="btn-primary !px-2.5 !py-1.5 text-xs"
                    :disabled="busyMapId === row.map_id"
                    @click="updateMapping(row)"
                  >
                    <Save class="h-3.5 w-3.5" :stroke-width="1.75" />
                    Simpan
                  </button>
                  <button
                    type="button"
                    class="btn-secondary !px-2.5 !py-1.5 text-xs text-crimson hover:bg-crimson-soft/40"
                    :disabled="busyMapId === row.map_id"
                    @click="deleteMapping(row)"
                  >
                    <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
