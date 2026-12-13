<script setup>
import { ref, reactive, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Search,
  Star,
  Eye,
  EyeOff,
  Trash2,
  AlertTriangle,
  ChevronLeft,
  ChevronRight,
  RefreshCw,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import { formatDateTimeId } from '@/utils/formatters';

const toast = useToastStore();
const confirmDialog = useConfirmStore();
const reviews = ref([]);
const pager = ref({ current_page: 1, total_pages: 1, total_data: 0 });
const loading = ref(true);
const busyId = ref(null);

const filters = reactive({
  hidden: '',
  q: '',
  page: 1,
});

async function loadReviews() {
  loading.value = true;
  const params = new URLSearchParams({
    page: String(filters.page),
    per_page: '15',
  });
  if (filters.hidden !== '') params.set('hidden', filters.hidden);
  if (filters.q.trim() !== '') params.set('q', filters.q.trim());

  try {
    const res = await http.get(`/admin/reviews?${params.toString()}`);
    reviews.value = res.data || [];
    pager.value = res.pager || { current_page: 1, total_pages: 1, total_data: 0 };
  } catch (err) {
    toast.error(err.message || 'Gagal memuat daftar ulasan.');
  } finally {
    loading.value = false;
  }
}

async function toggleVisibility(row) {
  busyId.value = row.review_id;
  try {
    const nextHidden = !row.is_hidden;
    await http.patch(`/admin/reviews/${row.review_id}/visibility`, {
      is_hidden: nextHidden,
    });
    toast.success(nextHidden ? 'Ulasan disembunyikan dan skor komunitas diperbarui.' : 'Ulasan ditampilkan kembali.');
    await loadReviews();
  } catch (err) {
    toast.error(err.message || 'Gagal memperbarui visibilitas ulasan.');
  } finally {
    busyId.value = null;
  }
}

async function deleteReview(row) {
  const confirmed = await confirmDialog.ask({
    title: 'Hapus Ulasan Permanen?',
    message: `Hapus permanen ulasan dari "${row.username}" untuk anime "${row.anime_title}"?`,
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) {
    return;
  }

  busyId.value = row.review_id;
  try {
    await http.delete(`/reviews/${row.review_id}`);
    toast.info('Ulasan berhasil dihapus dan skor komunitas telah diperbarui.');
    await loadReviews();
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus ulasan.');
  } finally {
    busyId.value = null;
  }
}

onMounted(loadReviews);
</script>

<template>
  <div class="space-y-6">
    <div>
      <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
        Moderasi Konten · Komunitas AniCine
      </p>
      <h1 class="mt-1 font-display text-2xl font-bold text-ink-heading">
        Moderasi Ulasan &amp; Rating Komunitas
      </h1>
      <p class="mt-1 text-sm text-ink-muted">
        Pantau ulasan pengguna, sembunyikan konten yang tidak pantas, atau hapus ulasan. Setiap perubahan otomatis menghitung ulang rata-rata rating komunitas.
      </p>
    </div>

    <!-- Filter Moderasi -->
    <form
      class="ticket-card grid grid-cols-1 gap-3 p-4 sm:grid-cols-12"
      @submit.prevent="filters.page = 1; loadReviews()"
    >
      <div class="relative sm:col-span-6">
        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted" :stroke-width="1.75" />
        <input
          v-model="filters.q"
          type="text"
          placeholder="Cari judul anime, username, atau judul ulasan..."
          class="input-field !pl-9 text-xs"
        />
      </div>
      <div class="sm:col-span-3">
        <select v-model="filters.hidden" class="input-field text-xs" @change="filters.page = 1; loadReviews()">
          <option value="">Semua Status</option>
          <option value="false">Tampil Publik</option>
          <option value="true">Disembunyikan</option>
        </select>
      </div>
      <div class="flex gap-2 sm:col-span-3">
        <button type="submit" class="btn-primary flex-1 !py-2 text-xs">Filter</button>
        <button type="button" class="btn-secondary !px-3 !py-2 text-xs" @click="loadReviews">
          <RefreshCw class="h-3.5 w-3.5" :stroke-width="1.75" />
        </button>
      </div>
    </form>

    <!-- Tabel Daftar Ulasan -->
    <div class="overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-white/10 text-left text-xs">
          <thead class="bg-subtle/60 font-semibold uppercase text-ink-muted">
            <tr>
              <th class="px-4 py-3">Anime &amp; Penulis</th>
              <th class="px-4 py-3">Rating</th>
              <th class="px-4 py-3">Ulasan</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/10">
            <tr v-if="loading">
              <td colspan="5" class="px-4 py-8 text-center text-ink-muted">Memuat daftar ulasan...</td>
            </tr>
            <tr v-else-if="reviews.length === 0">
              <td colspan="5" class="px-4 py-8 text-center text-ink-muted">Tidak ada ulasan yang cocok dengan filter ini.</td>
            </tr>
            <tr v-for="row in reviews" v-else :key="row.review_id" class="align-top hover:bg-subtle/30">
              <td class="px-4 py-3.5">
                <RouterLink
                  :to="`/anime/${row.anime_id}`"
                  class="font-semibold text-ink-heading hover:text-crimson"
                >
                  {{ row.anime_title }}
                </RouterLink>
                <p class="mt-0.5 font-mono text-[11px] text-ink-muted">
                  @{{ row.username }} · {{ formatDateTimeId(row.updated_at || row.created_at) }}
                </p>
              </td>
              <td class="px-4 py-3.5">
                <span class="inline-flex items-center gap-1 rounded-md bg-ambercine-soft px-2 py-0.5 font-mono font-bold text-ambercine tabular-nums">
                  <Star class="h-3 w-3 fill-ambercine" :stroke-width="1.75" />
                  {{ row.rating }}/10
                </span>
              </td>
              <td class="max-w-md px-4 py-3.5">
                <div class="flex flex-wrap items-center gap-1.5">
                  <span class="font-semibold text-ink-heading">{{ row.title }}</span>
                  <span
                    v-if="row.is_spoiler"
                    class="inline-flex items-center gap-0.5 rounded bg-crimson-soft px-1.5 py-0.5 text-[10px] font-semibold text-crimson"
                  >
                    <AlertTriangle class="h-2.5 w-2.5" :stroke-width="2" />
                    Spoiler
                  </span>
                </div>
                <p class="mt-1 line-clamp-3 text-ink-body">{{ row.body }}</p>
              </td>
              <td class="px-4 py-3.5">
                <span
                  class="inline-block rounded-md px-2 py-0.5 text-[11px] font-semibold"
                  :class="row.is_hidden ? 'bg-white/10 text-ink-muted' : 'bg-emeraldok-soft text-emeraldok'"
                >
                  {{ row.is_hidden ? 'Disembunyikan' : 'Tampil' }}
                </span>
              </td>
              <td class="px-4 py-3.5 text-right">
                <div class="inline-flex gap-1.5">
                  <button
                    type="button"
                    v-tester-lock
                    class="btn-secondary !px-2.5 !py-1.5 text-xs"
                    :disabled="busyId === row.review_id"
                    @click="toggleVisibility(row)"
                  >
                    <Eye v-if="row.is_hidden" class="h-3.5 w-3.5 text-emeraldok" :stroke-width="1.75" />
                    <EyeOff v-else class="h-3.5 w-3.5 text-ambercine" :stroke-width="1.75" />
                    {{ row.is_hidden ? 'Tampilkan' : 'Sembunyikan' }}
                  </button>
                  <button
                    type="button"
                    v-tester-lock
                    class="btn-secondary !px-2.5 !py-1.5 text-xs text-crimson hover:bg-crimson-soft/40"
                    :disabled="busyId === row.review_id"
                    @click="deleteReview(row)"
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
        <span>Halaman {{ pager.current_page }} dari {{ pager.total_pages }} ({{ pager.total_data }} ulasan)</span>
        <div class="flex gap-2">
          <button
            type="button"
            class="btn-secondary !px-3 !py-1.5"
            :disabled="filters.page <= 1"
            @click="filters.page--; loadReviews()"
          >
            <ChevronLeft class="h-3.5 w-3.5" />
          </button>
          <button
            type="button"
            class="btn-secondary !px-3 !py-1.5"
            :disabled="filters.page >= pager.total_pages"
            @click="filters.page++; loadReviews()"
          >
            <ChevronRight class="h-3.5 w-3.5" />
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
