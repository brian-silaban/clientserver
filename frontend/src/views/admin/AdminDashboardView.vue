<script setup>
import { ref, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Library,
  Film,
  MessageSquare,
  Flag,
  PlayCircle,
  Users,
  HardDrive,
  RefreshCw,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';

const toast = useToastStore();
const stats = ref(null);
const loading = ref(true);

async function loadDashboard() {
  loading.value = true;
  try {
    const res = await http.get('/admin/dashboard');
    stats.value = res.data;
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
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
          Panel Administrator · AniCine
        </p>
        <h1 class="mt-1 font-display text-2xl font-bold text-ink-heading sm:text-3xl">
          Ringkasan Operasional AniCine
        </h1>
      </div>
      <button type="button" class="btn-secondary !py-2 text-xs" :disabled="loading" @click="loadDashboard">
        <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" :stroke-width="1.75" />
        Segarkan Data
      </button>
    </div>

    <div v-if="loading && !stats" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <div v-for="n in 4" :key="n" class="h-28 animate-pulse rounded-2xl bg-charcoal-elevated" />
    </div>

    <template v-else-if="stats">
      <!-- Metrik Utama -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="ticket-card p-5">
          <div class="flex items-center justify-between text-ink-muted">
            <span class="text-xs font-semibold uppercase">Total Judul Anime</span>
            <Library class="h-4 w-4 text-crimson" :stroke-width="1.75" />
          </div>
          <p class="mt-2 font-display text-3xl font-bold text-ink-heading tabular-nums">
            {{ Number(stats.total_anime).toLocaleString('id-ID') }}
          </p>
          <p class="mt-1 text-xs text-ink-muted">Judul anime terdaftar</p>
        </div>

        <div class="ticket-card p-5">
          <div class="flex items-center justify-between text-ink-muted">
            <span class="text-xs font-semibold uppercase">Tayang di Bioskop</span>
            <Film class="h-4 w-4 text-ambercine" :stroke-width="1.75" />
          </div>
          <p class="mt-2 font-display text-3xl font-bold text-ink-heading tabular-nums">
            {{ stats.now_showing_count }}
            <span class="text-sm font-normal text-ink-muted">+ {{ stats.upcoming_count }} Akan Tayang</span>
          </p>
          <p class="mt-1 text-xs text-ink-muted">Jadwal aktif di bioskop Medan</p>
        </div>

        <div class="ticket-card p-5">
          <div class="flex items-center justify-between text-ink-muted">
            <span class="text-xs font-semibold uppercase">Ulasan &amp; Tautan Legal</span>
            <MessageSquare class="h-4 w-4 text-emeraldok" :stroke-width="1.75" />
          </div>
          <p class="mt-2 font-display text-3xl font-bold text-ink-heading tabular-nums">
            {{ stats.community?.visible_reviews ?? 0 }}
            <span class="text-sm font-normal text-ink-muted">Ulasan</span>
          </p>
          <p class="mt-1 text-xs text-ink-muted tabular-nums">
            Rata-rata {{ stats.community?.avg_community_rating !== null && stats.community?.avg_community_rating !== undefined ? Number(stats.community.avg_community_rating).toFixed(2) : '–' }}/10 · {{ stats.community?.total_streaming_links ?? 0 }} Tautan Legal
          </p>
        </div>

        <div class="ticket-card p-5">
          <div class="flex items-center justify-between text-ink-muted">
            <span class="text-xs font-semibold uppercase">Akun &amp; Laporan Aktif</span>
            <Users class="h-4 w-4 text-ink-slate" :stroke-width="1.75" />
          </div>
          <p class="mt-2 font-display text-3xl font-bold text-ink-heading tabular-nums">
            {{ stats.registered_users }}
            <span class="text-sm font-normal text-ink-muted">Akun</span>
          </p>
          <p class="mt-1 text-xs tabular-nums" :class="(stats.open_reports?.total || 0) > 0 ? 'font-semibold text-ambercine' : 'text-ink-muted'">
            {{ stats.open_reports?.total ?? 0 }} laporan menunggu · {{ stats.audit_events_24h }} aktivitas 24 jam
          </p>
        </div>
      </div>

      <!-- Status Integrasi Partner & Akses Cepat -->
      <div class="grid gap-6 lg:grid-cols-12">
        <div class="ticket-card p-5 lg:col-span-6">
          <h2 class="font-display text-lg font-bold text-ink-heading">Status Layanan Terhubung</h2>
          <dl class="mt-4 space-y-2.5 text-sm">
            <div class="flex items-center justify-between border-b border-white/10 pb-2">
              <dt class="text-ink-muted">Layanan Jadwal Bioskop</dt>
              <dd
                class="rounded px-2.5 py-0.5 text-xs font-semibold"
                :class="
                  stats.cinema_connection?.mode === 'EXTERNAL_API'
                    ? 'bg-emeraldok-soft text-emeraldok'
                    : 'bg-ambercine-soft text-ambercine'
                "
              >
                {{
                  stats.cinema_connection?.mode === 'EXTERNAL_API'
                    ? `Aktif (${stats.cinema_connection?.anime_movies_count ?? 0} film anime)`
                    : 'Data Cadangan'
                }}
              </dd>
            </div>
            <div class="flex items-center justify-between border-b border-white/10 pb-2">
              <dt class="text-ink-muted">Layanan Soundtrack Anime</dt>
              <dd
                class="rounded px-2.5 py-0.5 text-xs font-semibold tabular-nums"
                :class="
                  stats.soundtrack_connection?.external_online
                    ? 'bg-emeraldok-soft text-emeraldok'
                    : 'bg-crimson-soft text-rose-300'
                "
              >
                {{
                  stats.soundtrack_connection?.external_online
                    ? `Aktif (${Number(stats.soundtrack_connection?.total_anime_tracks ?? 0).toLocaleString('id-ID')} OST anime)`
                    : 'Tidak Aktif'
                }}
              </dd>
            </div>
            <div class="flex items-center justify-between">
              <dt class="text-ink-muted">Mode &amp; Cakupan</dt>
              <dd class="text-xs font-medium text-ink-heading">
                Hanya Baca · Khusus Anime · {{ stats.cinema_connection?.city_target || 'Medan' }}
              </dd>
            </div>
          </dl>
        </div>

        <div class="ticket-card p-5 lg:col-span-6">
          <h2 class="font-display text-lg font-bold text-ink-heading">Akses Cepat Manajemen</h2>
          <div class="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
            <RouterLink to="/admin/reports" class="btn-secondary justify-between text-xs">
              <span class="inline-flex items-center gap-2">
                <Flag class="h-4 w-4 text-crimson" :stroke-width="1.75" />
                Pusat Laporan Pengguna
              </span>
              <span
                v-if="(stats.open_reports?.total || 0) > 0"
                class="rounded-full bg-crimson px-2 py-0.5 font-mono text-[10px] font-bold text-white tabular-nums"
              >
                {{ stats.open_reports.total }}
              </span>
            </RouterLink>
            <RouterLink to="/admin/reviews" class="btn-secondary justify-start text-xs">
              <MessageSquare class="h-4 w-4 text-emeraldok" :stroke-width="1.75" />
              Moderasi Ulasan Komunitas
            </RouterLink>
            <RouterLink to="/admin/streaming" class="btn-secondary justify-start text-xs">
              <PlayCircle class="h-4 w-4 text-ambercine" :stroke-width="1.75" />
              Kelola Tautan Tonton Legal
            </RouterLink>
            <RouterLink to="/admin/backups" class="btn-secondary justify-start text-xs">
              <HardDrive class="h-4 w-4 text-ink-slate" :stroke-width="1.75" />
              Backup &amp; Verifikasi Data
            </RouterLink>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
