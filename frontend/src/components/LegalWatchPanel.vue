<script setup>
import { ExternalLink, PlayCircle, Search, ShieldCheck } from 'lucide-vue-next';
import { getAccessTypeBadge } from '@/utils/formatters';

defineProps({
  animeTitle: {
    type: String,
    default: '',
  },
  streamingLinks: {
    type: Array,
    default: () => [],
  },
  fallbackSearches: {
    type: Array,
    default: () => [],
  },
  airingStatus: {
    type: String,
    default: '',
  },
  screeningStatus: {
    type: String,
    default: null,
  },
});
</script>

<template>
  <section class="ticket-card overflow-hidden">
    <div class="flex items-center justify-between gap-2 border-b border-dashed border-white/10 bg-subtle/40 px-5 py-4">
      <div class="flex items-center gap-2">
        <PlayCircle class="h-4 w-4 text-crimson" :stroke-width="1.75" />
        <h3 class="font-display text-base font-bold text-ink-heading">Tonton Secara Legal</h3>
      </div>
      <span class="inline-flex items-center gap-1 rounded-md bg-emeraldok-soft px-2 py-0.5 text-[11px] font-semibold text-emeraldok">
        <ShieldCheck class="h-3 w-3" :stroke-width="2" />
        Platform Resmi
      </span>
    </div>

    <!-- Daftar Tautan Langsung Terverifikasi dari Database -->
    <div v-if="streamingLinks.length > 0" class="divide-y divide-white/10">
      <a
        v-for="link in streamingLinks"
        :key="link.link_id"
        :href="link.watch_url"
        target="_blank"
        rel="noopener noreferrer"
        class="group flex items-center justify-between gap-3 px-5 py-3.5 transition-colors hover:bg-subtle/60 focus-visible:bg-subtle/60 focus-visible:outline-none"
      >
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm font-bold text-ink-heading group-hover:text-crimson">
              {{ link.platform_name }}
            </span>
            <span
              class="rounded border px-2 py-0.5 text-[10px] font-semibold"
              :class="getAccessTypeBadge(link.access_type).className"
            >
              {{ getAccessTypeBadge(link.access_type).label }}
            </span>
            <span class="font-mono text-[10px] text-ink-muted">{{ link.region }}</span>
          </div>
          <p v-if="link.note" class="mt-0.5 truncate text-xs text-ink-muted">
            {{ link.note }}
          </p>
        </div>

        <span class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-white/10 bg-charcoal-elevated px-3 py-1.5 text-xs font-semibold text-ink-heading transition-colors group-hover:border-crimson group-hover:text-crimson">
          Tonton
          <ExternalLink class="h-3.5 w-3.5" :stroke-width="1.75" />
        </span>
      </a>
    </div>

    <!-- Fallback Pencarian Resmi untuk Judul Katalog yang Belum Memiliki Tautan Langsung -->
    <div v-else-if="fallbackSearches.length > 0" class="p-5">
      <p class="text-xs leading-relaxed text-ink-muted">
        Tautan episode langsung untuk <strong>{{ animeTitle }}</strong> belum dikurasi admin. Anda dapat mencarinya langsung pada platform streaming anime resmi berikut:
      </p>
      <div class="mt-3.5 space-y-2">
        <a
          v-for="item in fallbackSearches"
          :key="item.platform_name"
          :href="item.search_url"
          target="_blank"
          rel="noopener noreferrer"
          class="group flex items-center justify-between gap-3 rounded-xl border border-white/10 bg-paper/60 px-3.5 py-2.5 text-xs transition-colors hover:border-crimson hover:bg-white/10"
        >
          <span class="inline-flex items-center gap-2 font-semibold text-ink-heading group-hover:text-crimson">
            <Search class="h-3.5 w-3.5 text-ink-muted group-hover:text-crimson" :stroke-width="1.75" />
            {{ item.label }}
          </span>
          <span class="inline-flex items-center gap-1.5">
            <span
              class="rounded border px-1.5 py-0.5 text-[10px] font-semibold"
              :class="getAccessTypeBadge(item.access_type).className"
            >
              {{ getAccessTypeBadge(item.access_type).label }}
            </span>
            <ExternalLink class="h-3.5 w-3.5 text-ink-muted group-hover:text-crimson" :stroke-width="1.75" />
          </span>
        </a>
      </div>
    </div>

    <!-- Status Belum Rilis / Akan Tayang Bioskop -->
    <div v-else class="p-5 text-xs leading-relaxed text-ink-muted">
      <span v-if="screeningStatus === 'UPCOMING'">
        Film anime ini berstatus <strong>Akan Tayang di Bioskop</strong>. Tautan streaming digital resmi akan tersedia setelah penayangan layar lebar selesai.
      </span>
      <span v-else-if="airingStatus === 'Not yet aired'">
        Anime ini belum mulai tayang. Tautan platform resmi akan diperbarui setelah rilis perdana.
      </span>
      <span v-else>
        Belum ada tautan platform tonton legal yang terdaftar untuk anime ini.
      </span>
    </div>
  </section>
</template>
