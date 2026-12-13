<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Users,
  UserCheck,
  UserX,
  Shield,
  Search,
  X,
  RefreshCw,
  ChevronLeft,
  ChevronRight,
  MapPin,
  Calendar,
  ExternalLink,
  RotateCcw,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import { formatDateId } from '@/utils/formatters';
import UserAvatar from '@/components/UserAvatar.vue';
import RankBadge from '@/components/RankBadge.vue';

const auth = useAuthStore();
const toast = useToastStore();
const confirmDialog = useConfirmStore();

const users = ref([]);
const loading = ref(true);
const busyId = ref(null);
const pageSize = 20;

const filters = reactive({
  q: '',
  role: '',
  level: '',
  status: '',
  sort: 'newest',
  page: 1,
});

const summary = computed(() => {
  const total = users.value.length;
  let active = 0;
  let admins = 0;
  for (const u of users.value) {
    if (u.is_active) active++;
    if (u.role === 'admin') admins++;
  }
  return {
    total,
    active,
    inactive: total - active,
    admins,
  };
});

const hasActiveFilters = computed(
  () => Boolean(filters.q.trim() || filters.role || filters.level || filters.status || filters.sort !== 'newest')
);

const filteredUsers = computed(() => {
  const keyword = filters.q.trim().toLowerCase();

  const list = users.value.filter((u) => {
    if (filters.role && u.role !== filters.role) return false;
    if (filters.level && Number(u.level || 1) !== Number(filters.level)) return false;
    if (filters.status === 'active' && !u.is_active) return false;
    if (filters.status === 'inactive' && u.is_active) return false;

    if (keyword) {
      const hay = `${u.username || ''} ${u.email || ''} ${u.location || ''} #${u.user_id}`.toLowerCase();
      if (!hay.includes(keyword)) return false;
    }
    return true;
  });

  const sorted = [...list];
  if (filters.sort === 'xp_desc') {
    sorted.sort((a, b) => (b.xp || 0) - (a.xp || 0) || (b.level || 1) - (a.level || 1));
  } else if (filters.sort === 'name_asc') {
    sorted.sort((a, b) => String(a.username || '').localeCompare(String(b.username || ''), 'id'));
  } else {
    sorted.sort((a, b) => {
      // Akun admin dan akun terbaru tetap muncul paling atas saat urutan default
      if (a.role === 'admin' && b.role !== 'admin') return -1;
      if (b.role === 'admin' && a.role !== 'admin') return 1;
      return (b.user_id || 0) - (a.user_id || 0);
    });
  }

  return sorted;
});

const totalPages = computed(() => Math.max(1, Math.ceil(filteredUsers.value.length / pageSize)));

const paginatedUsers = computed(() => {
  const safePage = Math.min(filters.page, totalPages.value);
  const start = (safePage - 1) * pageSize;
  return filteredUsers.value.slice(start, start + pageSize);
});

const rangeInfo = computed(() => {
  const total = filteredUsers.value.length;
  if (total === 0) return { start: 0, end: 0, total: 0 };
  const safePage = Math.min(filters.page, totalPages.value);
  const start = (safePage - 1) * pageSize + 1;
  const end = Math.min(total, safePage * pageSize);
  return { start, end, total };
});

const visiblePageNumbers = computed(() => {
  const total = totalPages.value;
  const current = Math.min(filters.page, total);
  if (total <= 5) {
    return Array.from({ length: total }, (_, i) => i + 1);
  }
  const pages = [1];
  const start = Math.max(2, current - 1);
  const end = Math.min(total - 1, current + 1);
  if (start > 2) pages.push('...');
  for (let p = start; p <= end; p++) pages.push(p);
  if (end < total - 1) pages.push('...');
  pages.push(total);
  return pages;
});

watch(
  () => [filters.q, filters.role, filters.level, filters.status, filters.sort],
  () => {
    filters.page = 1;
  }
);

function resetFilters() {
  filters.q = '';
  filters.role = '';
  filters.level = '';
  filters.status = '';
  filters.sort = 'newest';
  filters.page = 1;
}

function applyQuickStatFilter(type) {
  resetFilters();
  if (type === 'active') filters.status = 'active';
  if (type === 'inactive') filters.status = 'inactive';
  if (type === 'admin') filters.role = 'admin';
}

function formatNumber(val) {
  return Number(val || 0).toLocaleString('id-ID');
}

async function loadUsers() {
  loading.value = true;
  try {
    const res = await http.get('/admin/users', { fresh: true });
    users.value = res.data || [];
  } catch (err) {
    toast.error(err.message || 'Gagal memuat daftar pengguna.');
  } finally {
    loading.value = false;
  }
}

async function toggleRole(row) {
  const nextRole = row.role === 'admin' ? 'user' : 'admin';
  const confirmed = await confirmDialog.ask({
    title: nextRole === 'admin' ? `Angkat ${row.username} Jadi Admin?` : `Cabut Akses Admin ${row.username}?`,
    message:
      nextRole === 'admin'
        ? 'Akun ini akan memperoleh akses penuh ke seluruh panel administrator AniCine.'
        : 'Akun ini akan dikembalikan menjadi pengguna biasa dan tidak dapat mengakses panel admin.',
    confirmText: nextRole === 'admin' ? 'Ya, Jadikan Admin' : 'Ya, Ubah ke Pengguna',
    cancelText: 'Batal',
    variant: nextRole === 'admin' ? 'warning' : 'danger',
  });
  if (!confirmed) return;

  busyId.value = row.user_id;
  try {
    await http.patch(`/admin/users/${row.user_id}`, { role: nextRole });
    toast.success(`Peran ${row.username} berhasil diubah menjadi ${nextRole === 'admin' ? 'Admin' : 'Pengguna'}.`);
    await loadUsers();
  } catch (err) {
    toast.error(err.message || 'Gagal mengubah peran akun.');
  } finally {
    busyId.value = null;
  }
}

async function toggleActive(row) {
  const nextActive = !row.is_active;
  const confirmed = await confirmDialog.ask({
    title: nextActive ? `Aktifkan Kembali ${row.username}?` : `Nonaktifkan Akun ${row.username}?`,
    message: nextActive
      ? 'Pengguna akan kembali dapat masuk dan berpartisipasi di komunitas AniCine.'
      : 'Pengguna tidak akan dapat masuk dan profil publiknya akan disembunyikan.',
    confirmText: nextActive ? 'Ya, Aktifkan' : 'Ya, Nonaktifkan',
    cancelText: 'Batal',
    variant: nextActive ? 'default' : 'danger',
  });
  if (!confirmed) return;

  busyId.value = row.user_id;
  try {
    await http.patch(`/admin/users/${row.user_id}`, { is_active: nextActive });
    toast.info(`Akun ${row.username} berhasil ${nextActive ? 'diaktifkan' : 'dinonaktifkan'}.`);
    await loadUsers();
  } catch (err) {
    toast.error(err.message || 'Gagal mengubah status aktif.');
  } finally {
    busyId.value = null;
  }
}

onMounted(loadUsers);
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/10 pb-5">
      <div>
        <p class="font-mono text-[11px] font-semibold uppercase tracking-[0.16em] text-crimson">
          Manajemen Akun &middot; AniCine
        </p>
        <h1 class="mt-1.5 font-display text-2xl font-bold tracking-tight text-ink-heading sm:text-3xl">
          Kelola Akun Pengguna
        </h1>
        <p class="mt-1 text-xs text-ink-muted">
          Cari, saring berdasarkan level atau peran, dan kelola status aktif seluruh anggota komunitas AniCine.
        </p>
      </div>
      <button type="button" class="btn-secondary !py-2 text-xs" :disabled="loading" @click="loadUsers">
        <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" :stroke-width="1.75" />
        Segarkan Data
      </button>
    </div>

    <!-- 4 Kartu Ringkasan Interaktif -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <button
        type="button"
        class="rounded-2xl border p-4 text-left transition-colors"
        :class="
          !filters.role && !filters.status
            ? 'border-crimson/50 bg-charcoal-elevated'
            : 'border-white/10 bg-charcoal-elevated/70 hover:border-white/20'
        "
        @click="applyQuickStatFilter('all')"
      >
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[11px] font-semibold uppercase tracking-wider">Total Akun</span>
          <Users class="h-4 w-4 text-sky-400" :stroke-width="1.75" />
        </div>
        <p class="mt-2 font-display text-2xl font-bold text-ink-heading tabular-nums">
          {{ formatNumber(summary.total) }}
        </p>
      </button>

      <button
        type="button"
        class="rounded-2xl border p-4 text-left transition-colors"
        :class="
          filters.status === 'active'
            ? 'border-emeraldok/50 bg-charcoal-elevated'
            : 'border-white/10 bg-charcoal-elevated/70 hover:border-white/20'
        "
        @click="applyQuickStatFilter('active')"
      >
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[11px] font-semibold uppercase tracking-wider">Akun Aktif</span>
          <UserCheck class="h-4 w-4 text-emeraldok" :stroke-width="1.75" />
        </div>
        <p class="mt-2 font-display text-2xl font-bold text-emeraldok tabular-nums">
          {{ formatNumber(summary.active) }}
        </p>
      </button>

      <button
        type="button"
        class="rounded-2xl border p-4 text-left transition-colors"
        :class="
          filters.role === 'admin'
            ? 'border-ambercine/50 bg-charcoal-elevated'
            : 'border-white/10 bg-charcoal-elevated/70 hover:border-white/20'
        "
        @click="applyQuickStatFilter('admin')"
      >
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[11px] font-semibold uppercase tracking-wider">Administrator</span>
          <Shield class="h-4 w-4 text-ambercine" :stroke-width="1.75" />
        </div>
        <p class="mt-2 font-display text-2xl font-bold text-ink-heading tabular-nums">
          {{ formatNumber(summary.admins) }}
        </p>
      </button>

      <button
        type="button"
        class="rounded-2xl border p-4 text-left transition-colors"
        :class="
          filters.status === 'inactive'
            ? 'border-rose-400/50 bg-charcoal-elevated'
            : 'border-white/10 bg-charcoal-elevated/70 hover:border-white/20'
        "
        @click="applyQuickStatFilter('inactive')"
      >
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[11px] font-semibold uppercase tracking-wider">Nonaktif</span>
          <UserX class="h-4 w-4 text-stone-400" :stroke-width="1.75" />
        </div>
        <p class="mt-2 font-display text-2xl font-bold text-stone-300 tabular-nums">
          {{ formatNumber(summary.inactive) }}
        </p>
      </button>
    </div>

    <!-- Toolbar Pencarian & Filter -->
    <div class="rounded-2xl border border-white/10 bg-charcoal-elevated p-4">
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="relative sm:col-span-2 lg:col-span-4">
          <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" />
          <input
            v-model="filters.q"
            type="text"
            placeholder="Cari username, email, domisili, atau #ID..."
            class="input-field !pl-9 !pr-8 text-xs"
          />
          <button
            v-if="filters.q"
            type="button"
            class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded p-0.5 text-stone-400 hover:text-white"
            aria-label="Hapus pencarian"
            @click="filters.q = ''"
          >
            <X class="h-3.5 w-3.5" />
          </button>
        </div>

        <div class="lg:col-span-2">
          <select v-model="filters.role" class="input-field text-xs">
            <option value="">Semua Peran</option>
            <option value="admin">Administrator</option>
            <option value="user">Pengguna</option>
          </select>
        </div>

        <div class="lg:col-span-2">
          <select v-model="filters.level" class="input-field text-xs">
            <option value="">Semua Level</option>
            <option value="1">Lv. 1 · Mortal</option>
            <option value="2">Lv. 2 · Apostle</option>
            <option value="3">Lv. 3 · Demigod</option>
            <option value="4">Lv. 4 · Monarch</option>
            <option value="5">Lv. 5 · Celestial</option>
            <option value="6">Lv. 6 · Supreme Being</option>
          </select>
        </div>

        <div class="lg:col-span-2">
          <select v-model="filters.status" class="input-field text-xs">
            <option value="">Semua Status</option>
            <option value="active">Aktif</option>
            <option value="inactive">Nonaktif</option>
          </select>
        </div>

        <div class="lg:col-span-2">
          <select v-model="filters.sort" class="input-field text-xs">
            <option value="newest">Urutan: Terbaru</option>
            <option value="xp_desc">Urutan: XP Tertinggi</option>
            <option value="name_asc">Urutan: Nama A–Z</option>
          </select>
        </div>
      </div>

      <div
        v-if="hasActiveFilters"
        class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-white/[0.07] pt-3 text-xs text-ink-muted"
      >
        <span class="tabular-nums">
          Ditemukan <strong class="text-white">{{ formatNumber(filteredUsers.length) }}</strong> akun yang cocok.
        </span>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 font-medium text-rose-400 hover:text-rose-300"
          @click="resetFilters"
        >
          <RotateCcw class="h-3.5 w-3.5" />
          Reset Filter
        </button>
      </div>
    </div>

    <!-- Tabel Pengguna dengan Paginasi -->
    <div class="overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-white/10 text-left text-sm">
          <thead class="bg-subtle/60 text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
            <tr>
              <th class="whitespace-nowrap px-5 py-3.5">Pengguna</th>
              <th class="whitespace-nowrap px-4 py-3.5">Gelar &amp; XP</th>
              <th class="whitespace-nowrap px-4 py-3.5">Domisili &amp; Bergabung</th>
              <th class="whitespace-nowrap px-4 py-3.5">Status</th>
              <th class="whitespace-nowrap px-5 py-3.5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/[0.07]">
            <tr v-if="loading">
              <td colspan="5" class="px-5 py-12 text-center text-xs text-ink-muted">
                Memuat daftar akun pengguna...
              </td>
            </tr>

            <tr v-else-if="paginatedUsers.length === 0">
              <td colspan="5" class="px-5 py-12 text-center">
                <p class="text-sm font-semibold text-ink-heading">Tidak ada akun yang cocok</p>
                <p class="mt-1 text-xs text-ink-muted">Coba ubah kata kunci pencarian atau reset filter di atas.</p>
              </td>
            </tr>

            <tr
              v-for="row in paginatedUsers"
              v-else
              :key="row.user_id"
              class="transition-colors hover:bg-white/[0.025]"
            >
              <!-- Kolom Pengguna (Nama, Badge Peran, & Email rapi tanpa memakan seluruh lebar) -->
              <td class="px-5 py-3.5">
                <div class="flex items-center gap-3">
                  <UserAvatar
                    :username="row.username"
                    :avatar-url="row.avatar_url || ''"
                    :level="row.level || 1"
                    :rank-key="row.rank_key || ''"
                    :is-admin="row.role === 'admin'"
                    size="sm"
                  />
                  <div class="min-w-0 max-w-[230px] xl:max-w-[280px]">
                    <div class="flex items-center gap-1.5">
                      <RouterLink
                        :to="`/u/${row.username}`"
                        class="truncate font-semibold text-ink-heading transition-colors hover:text-rose-400"
                      >
                        {{ row.username }}
                      </RouterLink>
                      <span
                        v-if="row.role === 'admin'"
                        class="inline-flex shrink-0 items-center gap-1 rounded-full border border-crimson/40 bg-crimson-soft px-2 py-0.5 text-[10px] font-semibold text-rose-300"
                      >
                        <Shield class="h-2.5 w-2.5" />
                        Admin
                      </span>
                      <span
                        v-else-if="row.role === 'admin_tester'"
                        class="inline-flex shrink-0 items-center gap-1 rounded-full border border-ambercine/40 bg-ambercine-soft px-2 py-0.5 text-[10px] font-semibold text-amber-300"
                      >
                        Tester
                      </span>
                      <RouterLink
                        :to="`/u/${row.username}`"
                        class="shrink-0 text-stone-500 hover:text-stone-300"
                        title="Lihat profil publik"
                      >
                        <ExternalLink class="h-3 w-3" />
                      </RouterLink>
                    </div>
                    <p
                      class="mt-0.5 truncate text-xs text-ink-muted"
                      :title="`${row.email} (#${row.user_id})`"
                    >
                      {{ row.email }}
                    </p>
                  </div>
                </div>
              </td>

              <!-- Kolom Gelar & XP -->
              <td class="whitespace-nowrap px-4 py-3.5">
                <RankBadge
                  :level="row.level || 1"
                  :rank-key="row.rank_key || ''"
                  :rank-title="row.rank_title || ''"
                  :is-admin="row.role === 'admin'"
                  size="xs"
                />
                <p
                  v-if="Number(row.level) === 10"
                  class="mt-1.5 font-mono text-[11px] font-medium text-amber-300/80"
                >
                  Gelar Eksklusif
                </p>
                <p v-else class="mt-1.5 font-mono text-[11px] text-ink-muted tabular-nums">
                  {{ formatNumber(row.xp ?? 0) }} XP
                </p>
              </td>

              <!-- Kolom Domisili & Tanggal Gabung (tidak patah baris) -->
              <td class="whitespace-nowrap px-4 py-3.5 text-xs">
                <div
                  class="flex max-w-[175px] items-center gap-1.5 text-ink-body"
                  :title="row.location || 'Tidak diisi'"
                >
                  <MapPin class="h-3.5 w-3.5 shrink-0 text-stone-500" />
                  <span class="truncate">{{ row.location || 'Tidak diisi' }}</span>
                </div>
                <div class="mt-1.5 flex items-center gap-1.5 text-[11px] text-stone-500 tabular-nums">
                  <Calendar class="h-3 w-3 shrink-0" />
                  <span>{{ row.join_date ? formatDateId(row.join_date) : '-' }}</span>
                  <span v-if="row.age !== null">&middot; {{ row.age }} thn</span>
                </div>
              </td>

              <!-- Kolom Status -->
              <td class="whitespace-nowrap px-4 py-3.5">
                <span
                  class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold"
                  :class="
                    row.is_active
                      ? 'bg-emeraldok-soft text-emeraldok'
                      : 'bg-white/10 text-stone-400'
                  "
                >
                  <span
                    class="h-1.5 w-1.5 rounded-full"
                    :class="row.is_active ? 'bg-emeraldok' : 'bg-stone-500'"
                  />
                  {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
              </td>

              <!-- Kolom Aksi (1 baris sejajar rapi, tidak menumpuk) -->
              <td class="whitespace-nowrap px-5 py-3.5 text-right">
                <span
                  v-if="row.user_id === auth.user?.user_id"
                  class="inline-block rounded-full border border-ambercine/30 bg-ambercine-soft px-3 py-1 text-[11px] font-medium text-ambercine"
                >
                  Akun Anda
                </span>
                <span
                  v-else-if="row.role === 'admin_tester'"
                  class="inline-block rounded-full border border-white/10 bg-white/[0.04] px-3 py-1 text-[11px] text-stone-400"
                >
                  Akun Demo Terlindungi
                </span>
                <div v-else class="inline-flex items-center justify-end gap-2">
                  <button
                    type="button"
                    v-tester-lock
                    class="whitespace-nowrap rounded-lg border border-white/15 bg-white/[0.03] px-3 py-1.5 text-xs font-medium text-stone-200 transition-colors hover:border-ambercine/40 hover:bg-ambercine/10 hover:text-amber-300 disabled:opacity-50"
                    :disabled="busyId === row.user_id"
                    @click="toggleRole(row)"
                  >
                    {{ row.role === 'admin' ? 'Cabut Admin' : 'Jadikan Admin' }}
                  </button>
                  <button
                    type="button"
                    v-tester-lock
                    class="whitespace-nowrap rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors disabled:opacity-50"
                    :class="
                      row.is_active
                        ? 'border-crimson/35 bg-crimson/10 text-rose-300 hover:bg-crimson/20'
                        : 'border-emeraldok/35 bg-emeraldok/10 text-emeraldok hover:bg-emeraldok/20'
                    "
                    :disabled="busyId === row.user_id"
                    @click="toggleActive(row)"
                  >
                    {{ row.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Paginasi Rapi -->
      <div
        v-if="!loading && filteredUsers.length > 0"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 px-4 py-3 text-xs text-ink-muted tabular-nums"
      >
        <span>
          Menampilkan <strong class="text-white">{{ formatNumber(rangeInfo.start) }}–{{ formatNumber(rangeInfo.end) }}</strong>
          dari <strong class="text-white">{{ formatNumber(rangeInfo.total) }}</strong> akun
        </span>

        <div class="flex items-center gap-1.5">
          <button
            type="button"
            class="btn-secondary !px-2.5 !py-1.5 text-xs"
            :disabled="filters.page <= 1"
            @click="filters.page--"
          >
            <ChevronLeft class="h-3.5 w-3.5" />
          </button>

          <template v-for="(item, i) in visiblePageNumbers" :key="`${item}-${i}`">
            <span v-if="item === '...'" class="px-1.5 text-stone-500">&hellip;</span>
            <button
              v-else
              type="button"
              class="min-w-[30px] rounded-lg border px-2 py-1 text-xs font-medium transition-colors"
              :class="
                filters.page === item
                  ? 'border-crimson bg-crimson text-white'
                  : 'border-white/10 bg-white/[0.03] text-stone-300 hover:bg-white/10'
              "
              @click="filters.page = item"
            >
              {{ item }}
            </button>
          </template>

          <button
            type="button"
            class="btn-secondary !px-2.5 !py-1.5 text-xs"
            :disabled="filters.page >= totalPages"
            @click="filters.page++"
          >
            <ChevronRight class="h-3.5 w-3.5" />
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
