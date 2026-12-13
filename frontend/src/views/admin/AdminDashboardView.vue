<script setup>
import { ref, computed, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Library,
  Film,
  MessageSquare,
  MessageSquarePlus,
  Flag,
  PlayCircle,
  Users,
  HardDrive,
  RefreshCw,
  ArrowUpRight,
  Star,
  Activity,
  Music2,
  ShieldCheck,
  Award,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';
import { formatDateTimeId } from '@/utils/formatters';
import RankBadge from '@/components/RankBadge.vue';

const toast = useToastStore();
const stats = ref(null);
const loading = ref(true);
const lastUpdatedAt = ref(null);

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

const LEVEL_BAR_COLORS = {
  1: 'bg-stone-400',
  2: 'bg-sky-400',
  3: 'bg-violet-400',
  4: 'bg-rose-500',
  5: 'bg-amber-400',
  6: 'bg-gradient-to-r from-amber-400 to-rose-500',
};

const totalLevelUsers = computed(() => {
  const list = stats.value?.level_distribution || [];
  return list.reduce((sum, item) => sum + Number(item.count || 0), 0);
});

const maxLevelCount = computed(() => {
  const list = stats.value?.level_distribution || [];
  return Math.max(1, ...list.map((item) => Number(item.count || 0)));
});

function formatNumber(val) {
  return Number(val || 0).toLocaleString('id-ID');
}

function getTableLabel(name) {
  return TABLE_LABELS[name] || name;
}

function getOpMeta(op) {
  if (op === 'INSERT') {
    return { label: 'Tambah', cls: 'bg-emeraldok-soft text-emeraldok border-emeraldok/25' };
  }
  if (op === 'UPDATE') {
    return { label: 'Ubah', cls: 'bg-ambercine-soft text-ambercine border-ambercine/25' };
  }
  return { label: 'Hapus', cls: 'bg-crimson-soft text-rose-300 border-crimson/25' };
}

function formatActor(item) {
  if (item.actor_username) return item.actor_username;
  if (!item.app_user || item.app_user === 'seeder' || item.app_user === 'migration') {
    return 'Sistem';
  }
  return `Pengguna #${item.app_user}`;
}

async function loadDashboard() {
  loading.value = true;
  try {
    const res = await http.get('/admin/dashboard', { fresh: true });
    stats.value = res.data;
    lastUpdatedAt.value = new Date();
  } catch (err) {
    toast.error(err.message || 'Gagal memuat dashboard admin.');
  } finally {
    loading.value = false;
  }
}

onMounted(loadDashboard);
</script>

<template>
  <div class="space-y-6">
    <!-- Header Operasional -->
    <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/10 pb-5">
      <div>
        <div class="inline-flex items-center gap-2 font-mono text-[11px] font-semibold uppercase tracking-[0.16em] text-crimson">
          <span class="h-1.5 w-1.5 rounded-full bg-emeraldok" />
          Panel Administrator &middot; AniCine
        </div>
        <h1 class="mt-1.5 font-display text-2xl font-bold tracking-tight text-ink-heading sm:text-3xl">
          Ringkasan Operasional AniCine
        </h1>
        <p class="mt-1 text-xs text-ink-muted">
          Pantau perkembangan daftar anime, ulasan komunitas, kesehatan layanan, dan aktivitas terbaru secara real-time.
        </p>
      </div>

      <div class="flex items-center gap-3">
        <span v-if="lastUpdatedAt" class="hidden text-[11px] text-stone-400 tabular-nums sm:inline">
          Diperbarui {{ formatDateTimeId(lastUpdatedAt) }}
        </span>
        <button type="button" class="btn-secondary !py-2 text-xs" :disabled="loading" @click="loadDashboard">
          <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" :stroke-width="1.75" />
          Segarkan Data
        </button>
      </div>
    </div>

    <!-- Skeleton Loading -->
    <div v-if="loading && !stats" class="space-y-6">
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div v-for="n in 4" :key="n" class="h-32 animate-pulse rounded-2xl bg-charcoal-elevated" />
      </div>
      <div class="grid gap-6 lg:grid-cols-12">
        <div class="h-72 animate-pulse rounded-2xl bg-charcoal-elevated lg:col-span-7" />
        <div class="h-72 animate-pulse rounded-2xl bg-charcoal-elevated lg:col-span-5" />
      </div>
    </div>

    <template v-else-if="stats">
      <!-- 4 Kartu Metrik Utama Interaktif -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <RouterLink
          to="/admin/anime"
          class="group relative overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated p-5 transition-colors hover:border-crimson/40"
        >
          <div class="flex items-start justify-between">
            <div>
              <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
                Total Judul Anime
              </span>
              <p class="mt-2 font-display text-3xl font-bold text-ink-heading tabular-nums">
                {{ formatNumber(stats.total_anime) }}
              </p>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-crimson/15 text-crimson">
              <Library class="h-5 w-5" :stroke-width="1.75" />
            </div>
          </div>
          <div class="mt-3 flex items-center justify-between text-xs text-ink-muted">
            <span>Judul anime terdaftar</span>
            <ArrowUpRight class="h-3.5 w-3.5 text-stone-500 transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-crimson" />
          </div>
        </RouterLink>

        <RouterLink
          to="/admin/bioskop"
          class="group relative overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated p-5 transition-colors hover:border-ambercine/40"
        >
          <div class="flex items-start justify-between">
            <div>
              <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
                Tayang di Bioskop
              </span>
              <div class="mt-2 flex items-baseline gap-2">
                <p class="font-display text-3xl font-bold text-ink-heading tabular-nums">
                  {{ formatNumber(stats.now_showing_count) }}
                </p>
                <span class="rounded-full bg-ambercine-soft px-2 py-0.5 text-[11px] font-semibold text-ambercine tabular-nums">
                  +{{ formatNumber(stats.upcoming_count) }} Akan Tayang
                </span>
              </div>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-ambercine/15 text-ambercine">
              <Film class="h-5 w-5" :stroke-width="1.75" />
            </div>
          </div>
          <div class="mt-3 flex items-center justify-between text-xs text-ink-muted">
            <span>Jadwal kurasi bioskop Medan</span>
            <ArrowUpRight class="h-3.5 w-3.5 text-stone-500 transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-ambercine" />
          </div>
        </RouterLink>

        <RouterLink
          to="/admin/reviews"
          class="group relative overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated p-5 transition-colors hover:border-emeraldok/40"
        >
          <div class="flex items-start justify-between">
            <div>
              <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
                Ulasan Komunitas
              </span>
              <div class="mt-2 flex items-baseline gap-2">
                <p class="font-display text-3xl font-bold text-ink-heading tabular-nums">
                  {{ formatNumber(stats.community?.visible_reviews) }}
                </p>
                <span class="inline-flex items-center gap-1 text-xs font-semibold text-ambercine tabular-nums">
                  <Star class="h-3.5 w-3.5 fill-ambercine text-ambercine" />
                  {{
                    stats.community?.avg_community_rating !== null &&
                    stats.community?.avg_community_rating !== undefined
                      ? Number(stats.community.avg_community_rating).toFixed(2)
                      : '–'
                  }}
                </span>
              </div>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emeraldok/15 text-emeraldok">
              <MessageSquare class="h-5 w-5" :stroke-width="1.75" />
            </div>
          </div>
          <div class="mt-3 flex items-center justify-between text-xs text-ink-muted tabular-nums">
            <span>
              {{ formatNumber(stats.community?.total_streaming_links) }} tautan legal
              <template v-if="(stats.community?.hidden_reviews || 0) > 0">
                &middot; {{ formatNumber(stats.community.hidden_reviews) }} disembunyikan
              </template>
            </span>
            <ArrowUpRight class="h-3.5 w-3.5 text-stone-500 transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-emeraldok" />
          </div>
        </RouterLink>

        <RouterLink
          to="/admin/users"
          class="group relative overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated p-5 transition-colors hover:border-sky-400/40"
        >
          <div class="flex items-start justify-between">
            <div>
              <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
                Akun &amp; Laporan
              </span>
              <div class="mt-2 flex items-baseline gap-2">
                <p class="font-display text-3xl font-bold text-ink-heading tabular-nums">
                  {{ formatNumber(stats.registered_users) }}
                </p>
                <span
                  v-if="(stats.open_reports?.total || 0) > 0"
                  class="rounded-full bg-crimson px-2 py-0.5 text-[11px] font-semibold text-white tabular-nums"
                >
                  {{ stats.open_reports.total }} laporan
                </span>
                <span
                  v-else
                  class="rounded-full bg-emeraldok-soft px-2 py-0.5 text-[11px] font-semibold text-emeraldok"
                >
                  Aman
                </span>
              </div>
            </div>
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-sky-500/15 text-sky-400">
              <Users class="h-5 w-5" :stroke-width="1.75" />
            </div>
          </div>
          <div class="mt-3 flex items-center justify-between text-xs text-ink-muted tabular-nums">
            <span>{{ formatNumber(stats.audit_events_24h) }} aktivitas dalam 24 jam</span>
            <ArrowUpRight class="h-3.5 w-3.5 text-stone-500 transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-sky-400" />
          </div>
        </RouterLink>
      </div>

      <!-- Baris Tengah: Layanan + Akses Cepat (kiri) & Distribusi Level Komunitas (kanan) -->
      <div class="grid gap-6 lg:grid-cols-12">
        <div class="space-y-6 lg:col-span-7">
          <!-- Status Layanan Terhubung -->
          <section class="rounded-2xl border border-white/10 bg-charcoal-elevated p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2.5">
                <ShieldCheck class="h-4 w-4 text-emeraldok" :stroke-width="1.75" />
                <h2 class="font-display text-lg font-bold text-ink-heading">Status Layanan Terhubung</h2>
              </div>
              <span class="rounded-full border border-white/10 bg-white/[0.03] px-2.5 py-0.5 text-[11px] text-stone-300">
                Hanya Baca &middot; Khusus Anime &middot; {{ stats.cinema_connection?.city_target || 'Medan' }}
              </span>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
              <div class="rounded-xl border border-white/10 bg-charcoal/70 p-4">
                <div class="flex items-center justify-between gap-2">
                  <span class="inline-flex items-center gap-2 text-xs font-semibold text-white">
                    <Film class="h-4 w-4 text-ambercine" :stroke-width="1.75" />
                    Jadwal Bioskop Medan
                  </span>
                  <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                    :class="
                      stats.cinema_connection?.mode === 'EXTERNAL_API'
                        ? 'bg-emeraldok-soft text-emeraldok'
                        : 'bg-ambercine-soft text-ambercine'
                    "
                  >
                    <span
                      class="h-1.5 w-1.5 rounded-full"
                      :class="stats.cinema_connection?.mode === 'EXTERNAL_API' ? 'bg-emeraldok' : 'bg-ambercine'"
                    />
                    {{ stats.cinema_connection?.mode === 'EXTERNAL_API' ? 'Terhubung' : 'Data Cadangan' }}
                  </span>
                </div>
                <p class="mt-2.5 text-xs text-ink-muted tabular-nums">
                  {{ formatNumber(stats.cinema_connection?.anime_movies_count ?? 0) }} judul film anime terdeteksi pada sumber jadwal.
                </p>
              </div>

              <div class="rounded-xl border border-white/10 bg-charcoal/70 p-4">
                <div class="flex items-center justify-between gap-2">
                  <span class="inline-flex items-center gap-2 text-xs font-semibold text-white">
                    <Music2 class="h-4 w-4 text-rose-400" :stroke-width="1.75" />
                    Soundtrack Anime
                  </span>
                  <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                    :class="
                      stats.soundtrack_connection?.external_online
                        ? 'bg-emeraldok-soft text-emeraldok'
                        : 'bg-crimson-soft text-rose-300'
                    "
                  >
                    <span
                      class="h-1.5 w-1.5 rounded-full"
                      :class="stats.soundtrack_connection?.external_online ? 'bg-emeraldok' : 'bg-crimson'"
                    />
                    {{ stats.soundtrack_connection?.external_online ? 'Terhubung' : 'Tidak Aktif' }}
                  </span>
                </div>
                <p class="mt-2.5 text-xs text-ink-muted tabular-nums">
                  {{ formatNumber(stats.soundtrack_connection?.total_anime_tracks ?? 0) }} koleksi lagu tema &amp; OST anime tersedia.
                </p>
              </div>
            </div>
          </section>

          <!-- Akses Cepat Manajemen -->
          <section class="rounded-2xl border border-white/10 bg-charcoal-elevated p-5">
            <h2 class="font-display text-lg font-bold text-ink-heading">Akses Cepat Manajemen</h2>
            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
              <RouterLink
                to="/admin/reports"
                class="group flex items-center justify-between rounded-xl border border-white/10 bg-charcoal/60 p-3.5 transition-colors hover:border-crimson/40 hover:bg-white/[0.04]"
              >
                <div class="flex items-center gap-3">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-crimson/15 text-crimson">
                    <Flag class="h-4 w-4" :stroke-width="1.75" />
                  </div>
                  <div>
                    <p class="text-xs font-semibold text-white">Pusat Laporan Pengguna</p>
                    <p class="text-[11px] text-ink-muted">Tinjau laporan ulasan &amp; profil</p>
                  </div>
                </div>
                <span
                  v-if="(stats.open_reports?.total || 0) > 0"
                  class="rounded-full bg-crimson px-2 py-0.5 font-mono text-[10px] font-bold text-white tabular-nums"
                >
                  {{ stats.open_reports.total }}
                </span>
                <ArrowUpRight v-else class="h-4 w-4 text-stone-500 group-hover:text-white" />
              </RouterLink>

              <RouterLink
                to="/admin/reviews"
                class="group flex items-center justify-between rounded-xl border border-white/10 bg-charcoal/60 p-3.5 transition-colors hover:border-emeraldok/40 hover:bg-white/[0.04]"
              >
                <div class="flex items-center gap-3">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emeraldok/15 text-emeraldok">
                    <MessageSquare class="h-4 w-4" :stroke-width="1.75" />
                  </div>
                  <div>
                    <p class="text-xs font-semibold text-white">Moderasi Ulasan</p>
                    <p class="text-[11px] text-ink-muted">Kelola visibilitas ulasan anggota</p>
                  </div>
                </div>
                <ArrowUpRight class="h-4 w-4 text-stone-500 group-hover:text-white" />
              </RouterLink>

              <RouterLink
                to="/admin/streaming"
                class="group flex items-center justify-between rounded-xl border border-white/10 bg-charcoal/60 p-3.5 transition-colors hover:border-ambercine/40 hover:bg-white/[0.04]"
              >
                <div class="flex items-center gap-3">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-ambercine/15 text-ambercine">
                    <PlayCircle class="h-4 w-4" :stroke-width="1.75" />
                  </div>
                  <div>
                    <p class="text-xs font-semibold text-white">Tautan Tonton Legal</p>
                    <p class="text-[11px] text-ink-muted">Atur platform streaming resmi</p>
                  </div>
                </div>
                <ArrowUpRight class="h-4 w-4 text-stone-500 group-hover:text-white" />
              </RouterLink>

              <RouterLink
                to="/admin/feedback"
                class="group flex items-center justify-between rounded-xl border border-white/10 bg-charcoal/60 p-3.5 transition-colors hover:border-sky-400/40 hover:bg-white/[0.04]"
              >
                <div class="flex items-center gap-3">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400">
                    <MessageSquarePlus class="h-4 w-4" :stroke-width="1.75" />
                  </div>
                  <div>
                    <p class="text-xs font-semibold text-white">Masukan &amp; Saran</p>
                    <p class="text-[11px] text-ink-muted">Baca masukan dari pengunjung</p>
                  </div>
                </div>
                <span
                  v-if="(stats.new_feedback_count || 0) > 0"
                  class="rounded-full bg-crimson px-2 py-0.5 font-mono text-[10px] font-bold text-white tabular-nums"
                >
                  {{ stats.new_feedback_count }}
                </span>
                <ArrowUpRight v-else class="h-4 w-4 text-stone-500 group-hover:text-white" />
              </RouterLink>

              <RouterLink
                to="/admin/backups"
                class="group flex items-center justify-between rounded-xl border border-white/10 bg-charcoal/60 p-3.5 transition-colors hover:border-white/25 hover:bg-white/[0.04]"
              >
                <div class="flex items-center gap-3">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/10 text-stone-300">
                    <HardDrive class="h-4 w-4" :stroke-width="1.75" />
                  </div>
                  <div>
                    <p class="text-xs font-semibold text-white">Backup &amp; Verifikasi</p>
                    <p class="text-[11px] text-ink-muted">Cadangkan &amp; cek keutuhan arsip</p>
                  </div>
                </div>
                <ArrowUpRight class="h-4 w-4 text-stone-500 group-hover:text-white" />
              </RouterLink>
            </div>
          </section>
        </div>

        <!-- Sebaran Level Komunitas -->
        <section class="flex flex-col justify-between rounded-2xl border border-white/10 bg-charcoal-elevated p-5 lg:col-span-5">
          <div>
            <div class="flex items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <Award class="h-4 w-4 text-ambercine" :stroke-width="1.75" />
                <h2 class="font-display text-lg font-bold text-ink-heading">Sebaran Level Komunitas</h2>
              </div>
              <span class="font-mono text-[11px] text-ink-muted tabular-nums">
                {{ formatNumber(totalLevelUsers) }} akun
              </span>
            </div>
            <p class="mt-1 text-xs text-ink-muted">
              Distribusi gelar anggota berdasarkan akumulasi XP ulasan, tanda bermanfaat, dan daftar tontonan.
            </p>

            <div class="mt-5 space-y-3.5">
              <div
                v-for="tier in stats.level_distribution || []"
                :key="tier.level"
                class="space-y-1.5"
              >
                <div class="flex items-center justify-between gap-2 text-xs">
                  <RankBadge
                    :level="tier.level"
                    :rank-key="tier.rank_key"
                    :rank-title="tier.rank_title"
                    :is-admin="tier.level === 6"
                    size="xs"
                  />
                  <div class="flex items-center gap-2 font-mono text-[11px] tabular-nums">
                    <span class="font-semibold text-ink-heading">{{ formatNumber(tier.count) }}</span>
                    <span class="w-10 text-right text-stone-500">
                      {{ totalLevelUsers > 0 ? Math.round((tier.count / totalLevelUsers) * 100) : 0 }}%
                    </span>
                  </div>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full bg-white/[0.06]">
                  <div
                    class="h-full rounded-full transition-all duration-300"
                    :class="LEVEL_BAR_COLORS[tier.level] || 'bg-stone-400'"
                    :style="{
                      width: tier.count > 0 ? `${Math.max(4, (tier.count / maxLevelCount) * 100)}%` : '0%',
                    }"
                  />
                </div>
              </div>
            </div>
          </div>

          <div class="mt-5 flex items-center justify-between border-t border-white/10 pt-3.5 text-xs text-ink-muted">
            <span>
              Aktif: <strong class="text-emeraldok tabular-nums">{{ formatNumber(stats.users_summary?.active ?? stats.registered_users) }}</strong>
              &middot; Admin: <strong class="text-ink-heading tabular-nums">{{ formatNumber(stats.users_summary?.admins ?? 1) }}</strong>
            </span>
            <RouterLink to="/admin/users" class="font-medium text-rose-400 hover:text-rose-300">
              Kelola Akun &rarr;
            </RouterLink>
          </div>
        </section>
      </div>

      <!-- Baris Bawah: Anime Terpopuler di Komunitas & Aktivitas Audit Terbaru -->
      <div class="grid gap-6 lg:grid-cols-12">
        <!-- 5 Anime Paling Ramai Diulas -->
        <section class="rounded-2xl border border-white/10 bg-charcoal-elevated p-5 lg:col-span-6">
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <Star class="h-4 w-4 text-ambercine" :stroke-width="1.75" />
              <h2 class="font-display text-lg font-bold text-ink-heading">Anime Paling Ramai Diulas</h2>
            </div>
            <RouterLink to="/admin/reviews" class="text-xs font-medium text-rose-400 hover:text-rose-300">
              Moderasi &rarr;
            </RouterLink>
          </div>

          <div v-if="(stats.top_reviewed_anime || []).length === 0" class="py-8 text-center text-xs text-ink-muted">
            Belum ada ulasan komunitas yang tercatat.
          </div>

          <ul v-else class="mt-4 divide-y divide-white/[0.07]">
            <li
              v-for="(anime, idx) in stats.top_reviewed_anime"
              :key="anime.anime_id"
              class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
            >
              <RouterLink
                :to="`/anime/${anime.anime_id}`"
                class="group flex min-w-0 items-center gap-3"
              >
                <span class="w-4 shrink-0 font-mono text-xs font-bold text-stone-500 tabular-nums">
                  {{ idx + 1 }}
                </span>
                <img
                  v-if="anime.image_url"
                  :src="anime.image_url"
                  :alt="anime.title"
                  loading="lazy"
                  class="h-11 w-8 shrink-0 rounded object-cover ring-1 ring-white/10"
                />
                <div class="min-w-0">
                  <p class="truncate text-xs font-semibold text-ink-heading transition-colors group-hover:text-rose-400">
                    {{ anime.title }}
                  </p>
                  <p class="mt-0.5 text-[11px] text-ink-muted tabular-nums">
                    {{ formatNumber(anime.community_review_count) }} ulasan komunitas
                  </p>
                </div>
              </RouterLink>

              <div class="shrink-0 text-right">
                <span class="inline-flex items-center gap-1 rounded-lg bg-ambercine-soft px-2 py-1 font-mono text-xs font-bold text-ambercine tabular-nums">
                  <Star class="h-3 w-3 fill-ambercine text-ambercine" />
                  {{ anime.community_score !== null ? Number(anime.community_score).toFixed(2) : '–' }}
                </span>
              </div>
            </li>
          </ul>
        </section>

        <!-- Aktivitas Audit Terbaru -->
        <section class="rounded-2xl border border-white/10 bg-charcoal-elevated p-5 lg:col-span-6">
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <Activity class="h-4 w-4 text-crimson" :stroke-width="1.75" />
              <h2 class="font-display text-lg font-bold text-ink-heading">Aktivitas Sistem Terbaru</h2>
            </div>
            <RouterLink to="/admin/audit-logs" class="text-xs font-medium text-rose-400 hover:text-rose-300">
              Lihat Semua &rarr;
            </RouterLink>
          </div>

          <div v-if="(stats.recent_activities || []).length === 0" class="py-8 text-center text-xs text-ink-muted">
            Belum ada catatan aktivitas terbaru.
          </div>

          <ul v-else class="mt-4 divide-y divide-white/[0.07]">
            <li
              v-for="act in stats.recent_activities"
              :key="act.id"
              class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
            >
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    class="rounded border px-1.5 py-0.5 font-mono text-[10px] font-semibold uppercase"
                    :class="getOpMeta(act.operation).cls"
                  >
                    {{ getOpMeta(act.operation).label }}
                  </span>
                  <span class="truncate text-xs font-semibold text-ink-heading">
                    {{ getTableLabel(act.table_name) }}
                  </span>
                  <span class="font-mono text-[11px] text-stone-500">#{{ act.row_pk }}</span>
                </div>
                <p class="mt-1 text-[11px] text-ink-muted">
                  Pelaku: <span class="text-stone-300">{{ formatActor(act) }}</span>
                </p>
              </div>
              <span class="shrink-0 text-[11px] text-stone-500 tabular-nums">
                {{ formatDateTimeId(act.changed_at) }}
              </span>
            </li>
          </ul>
        </section>
      </div>
    </template>
  </div>
</template>
