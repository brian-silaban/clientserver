<script setup>
import { ref, reactive, onMounted } from 'vue';
import { Plus, Trash2, Save, Sparkles, Link2, ChevronDown, ChevronUp, Film } from 'lucide-vue-next';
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
const showOptionalLink = ref(false);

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
      http.get('/admin/theatrical', { fresh: true }),
      http.get('/cinema/movies?anime_only=1').catch(() => ({ data: [] })),
    ]);
    mappings.value = (mapRes.data || []).map((row) => ({
      ...row,
      cinema_movie_id: row.cinema_movie_id ?? '',
    }));
    cinemaMovies.value = movieRes.data || [];
  } catch (err) {
    toast.error(err.message || 'Gagal memuat daftar penayangan bioskop.');
  } finally {
    loading.value = false;
  }
}

async function createMapping() {
  creating.value = true;
  try {
    const payload = {
      anime_id: Number(newForm.anime_id),
      screening_status: newForm.screening_status,
      is_featured: newForm.is_featured,
      release_note: newForm.release_note.trim(),
    };
    if (newForm.cinema_movie_id !== '' && newForm.cinema_movie_id !== null) {
      payload.cinema_movie_id = Number(newForm.cinema_movie_id);
    }

    await http.post('/admin/theatrical', payload);
    toast.success('Anime berhasil ditambahkan ke daftar penayangan bioskop Medan.');
    Object.assign(newForm, {
      anime_id: '',
      cinema_movie_id: '',
      screening_status: 'NOW_SHOWING',
      is_featured: false,
      release_note: '',
    });
    showOptionalLink.value = false;
    await loadMappings();
  } catch (err) {
    toast.error(err.message || 'Gagal menambahkan data penayangan.');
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
      release_note: (row.release_note || '').trim(),
      cinema_movie_id: row.cinema_movie_id === '' || row.cinema_movie_id === null ? null : Number(row.cinema_movie_id),
      version: row.version,
    });
    toast.success(`Status penayangan "${row.anime_title}" diperbarui.`);
    await loadMappings();
  } catch (err) {
    toast.error(err.message || 'Gagal memperbarui data penayangan.');
  } finally {
    busyMapId.value = null;
  }
}

async function deleteMapping(row) {
  const confirmed = await confirmDialog.ask({
    title: 'Hapus dari Daftar Bioskop?',
    message: `Hapus "${row.anime_title}" dari daftar penayangan bioskop Medan?`,
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) return;

  busyMapId.value = row.map_id;
  try {
    await http.delete(`/admin/theatrical/${row.map_id}`);
    toast.info(`"${row.anime_title}" telah dihapus dari daftar bioskop.`);
    await loadMappings();
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus data penayangan.');
  } finally {
    busyMapId.value = null;
  }
}

onMounted(loadMappings);
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="border-b border-white/10 pb-5">
      <p class="font-mono text-[11px] font-semibold uppercase tracking-[0.16em] text-crimson">
        Penayangan Bioskop &middot; Kota Medan
      </p>
      <h1 class="mt-1.5 font-display text-2xl font-bold tracking-tight text-ink-heading sm:text-3xl">
        Kurasi Anime Tayang di Bioskop Medan
      </h1>
      <p class="mt-1 text-xs text-ink-muted">
        Pilih judul anime yang ingin ditampilkan di halaman publik Bioskop Medan beserta status tayang, sorotan beranda, dan catatan bioskop lokal.
      </p>
    </div>

    <!-- Form Tambah Anime Tayang (Ringkas & Penautan Jadwal Opsional) -->
    <form class="space-y-4 rounded-2xl border border-white/10 bg-charcoal-elevated p-5" @submit.prevent="createMapping">
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
        <div class="sm:col-span-5">
          <label class="mb-1 block text-xs font-semibold text-ink-muted">Pilih Judul Anime *</label>
          <AnimeSearchSelect
            v-model="newForm.anime_id"
            required
            placeholder="Ketik judul anime untuk ditampilkan..."
          />
        </div>

        <div class="sm:col-span-3">
          <label class="mb-1 block text-xs font-semibold text-ink-muted">Status Tayang</label>
          <select v-model="newForm.screening_status" class="input-field text-xs">
            <option value="NOW_SHOWING">Sedang Tayang</option>
            <option value="UPCOMING">Akan Tayang</option>
            <option value="ENDED">Selesai Tayang</option>
          </select>
        </div>

        <div class="sm:col-span-4">
          <label class="mb-1 block text-xs font-semibold text-ink-muted">Catatan Bioskop Medan</label>
          <input
            v-model="newForm.release_note"
            type="text"
            placeholder="Contoh: Tayang spesial di Delipark XXI..."
            class="input-field text-xs"
          />
        </div>
      </div>

      <!-- Opsi Lanjutan: Tautan Jadwal Bioskop (Opsional) -->
      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/[0.07] pt-3.5">
        <div class="flex flex-wrap items-center gap-4">
          <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-stone-200">
            <input
              v-model="newForm.is_featured"
              type="checkbox"
              class="rounded border-white/20 text-crimson focus:ring-crimson"
            />
            <Sparkles class="h-3.5 w-3.5 text-ambercine" />
            Tampilkan sebagai Sorotan Utama
          </label>

          <button
            type="button"
            class="inline-flex items-center gap-1.5 text-xs font-medium text-stone-400 transition-colors hover:text-white"
            @click="showOptionalLink = !showOptionalLink"
          >
            <Link2 class="h-3.5 w-3.5" />
            Tautkan jadwal bioskop (opsional)
            <ChevronUp v-if="showOptionalLink" class="h-3.5 w-3.5" />
            <ChevronDown v-else class="h-3.5 w-3.5" />
          </button>
        </div>

        <button type="submit" v-tester-lock class="btn-primary text-xs" :disabled="creating">
          <Plus class="h-4 w-4" :stroke-width="1.75" />
          {{ creating ? 'Menambahkan...' : 'Tambahkan ke Daftar Bioskop' }}
        </button>
      </div>

      <div v-if="showOptionalLink" class="rounded-xl border border-white/10 bg-charcoal/70 p-3.5">
        <label class="mb-1 block text-xs font-semibold text-stone-300">
          Tautkan dengan Film pada Layanan Jadwal Bioskop (Opsional)
        </label>
        <p class="mb-2 text-[11px] text-ink-muted">
          Biarkan kosong jika film belum tersedia di layanan jadwal atau hanya ingin menampilkan informasi kurasi lokal Medan.
        </p>
        <select v-if="cinemaMovies.length > 0" v-model="newForm.cinema_movie_id" class="input-field max-w-md text-xs">
          <option value="">Tanpa tautan jadwal eksternal</option>
          <option v-for="m in cinemaMovies" :key="m.movie_id" :value="m.movie_id">
            {{ m.title }} (#{{ m.movie_id }})
          </option>
        </select>
        <input
          v-else
          v-model="newForm.cinema_movie_id"
          type="number"
          min="1"
          placeholder="Opsional: masukkan ID film bioskop"
          class="input-field max-w-xs text-xs tabular-nums"
        />
      </div>
    </form>

    <!-- Daftar Anime Tayang Terkurasi -->
    <div class="overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-white/10 text-left text-sm">
          <thead class="bg-subtle/60 text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
            <tr>
              <th class="px-4 py-3.5">Judul Anime</th>
              <th class="px-4 py-3.5">Status Tayang</th>
              <th class="px-4 py-3.5">Sorotan</th>
              <th class="px-4 py-3.5">Catatan Bioskop Medan</th>
              <th class="px-4 py-3.5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/[0.07]">
            <tr v-if="loading">
              <td colspan="5" class="px-4 py-10 text-center text-xs text-ink-muted">Memuat daftar penayangan...</td>
            </tr>
            <tr v-else-if="mappings.length === 0">
              <td colspan="5" class="px-4 py-12 text-center">
                <Film class="mx-auto h-8 w-8 text-stone-500" :stroke-width="1.5" />
                <p class="mt-2 text-sm font-semibold text-ink-heading">Belum ada anime yang dikurasi tayang</p>
                <p class="mt-1 text-xs text-ink-muted">Tambahkan judul anime melalui formulir di atas.</p>
              </td>
            </tr>
            <tr
              v-for="row in mappings"
              v-else
              :key="row.map_id"
              class="transition-colors hover:bg-white/[0.025]"
            >
              <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                  <img
                    v-if="row.anime_image_url"
                    :src="row.anime_image_url"
                    :alt="row.anime_title"
                    loading="lazy"
                    class="h-12 w-9 shrink-0 rounded object-cover ring-1 ring-white/10"
                  />
                  <div class="min-w-0">
                    <p class="font-semibold text-ink-heading">{{ row.anime_title }}</p>
                    <p class="mt-0.5 font-mono text-[11px] text-stone-500">
                      Anime #{{ row.anime_id }}
                      <template v-if="row.cinema_movie_id">
                        &middot; Jadwal #{{ row.cinema_movie_id }}
                      </template>
                      <template v-else>
                        &middot; Kurasi lokal
                      </template>
                    </p>
                  </div>
                </div>
              </td>

              <td class="px-4 py-3">
                <select v-model="row.screening_status" class="input-field !w-36 !py-1.5 text-xs">
                  <option value="NOW_SHOWING">Sedang Tayang</option>
                  <option value="UPCOMING">Akan Tayang</option>
                  <option value="ENDED">Selesai Tayang</option>
                </select>
                <span
                  class="mt-1.5 inline-block rounded px-2 py-0.5 text-[10px] font-semibold"
                  :class="getScreeningBadge(row.screening_status).className"
                >
                  {{ getScreeningBadge(row.screening_status).label }}
                </span>
              </td>

              <td class="px-4 py-3">
                <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs text-stone-200">
                  <input
                    v-model="row.is_featured"
                    type="checkbox"
                    class="rounded border-white/15 text-crimson focus:ring-crimson"
                  />
                  Spotlight
                </label>
              </td>

              <td class="px-4 py-3">
                <input
                  v-model="row.release_note"
                  type="text"
                  placeholder="Catatan penayangan di Medan..."
                  class="input-field !min-w-[210px] !py-1.5 text-xs"
                />
              </td>

              <td class="px-4 py-3 text-right">
                <div class="inline-flex gap-1.5">
                  <button
                    type="button"
                    v-tester-lock
                    class="btn-primary !px-3 !py-1.5 text-xs"
                    :disabled="busyMapId === row.map_id"
                    @click="updateMapping(row)"
                  >
                    <Save class="h-3.5 w-3.5" :stroke-width="1.75" />
                    Simpan
                  </button>
                  <button
                    type="button"
                    v-tester-lock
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
