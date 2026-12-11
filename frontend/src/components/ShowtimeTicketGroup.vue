<script setup>
import { computed } from 'vue';
import { MapPin, Clock, Calendar } from 'lucide-vue-next';
import { formatRupiah, formatTimeWib, formatDateId, getScreeningBadge } from '@/utils/formatters';

const props = defineProps({
  showtimes: {
    type: Array,
    default: () => [],
  },
  screeningStatus: {
    type: String,
    default: 'NOW_SHOWING',
  },
});

const groupedVenues = computed(() => {
  const groups = new Map();

  for (const st of props.showtimes) {
    const key = st.cinema_name || 'Bioskop Medan';
    if (!groups.has(key)) {
      groups.set(key, {
        cinemaName: st.cinema_name || 'Bioskop Medan',
        kecamatan: st.kecamatan || 'Medan',
        address: st.address || 'Kota Medan, Sumatera Utara',
        items: [],
      });
    }
    groups.get(key).items.push(st);
  }

  return Array.from(groups.values());
});
</script>

<template>
  <div
    v-if="groupedVenues.length === 0"
    class="rounded-xl border border-dashed border-white/15 bg-subtle/50 p-6 text-center text-sm text-ink-muted"
  >
    Belum ada jadwal tayang bioskop Medan yang terdaftar untuk film ini.
  </div>

  <div v-else class="space-y-4">
    <div
      v-for="venue in groupedVenues"
      :key="venue.cinemaName"
      class="overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated"
    >
      <!-- Header Lokasi Bioskop Medan -->
      <div class="flex flex-wrap items-start justify-between gap-2 border-b border-dashed border-white/10 bg-subtle/40 px-4 py-3.5">
        <div>
          <h4 class="font-display text-base font-bold text-ink-heading">{{ venue.cinemaName }}</h4>
          <p class="mt-0.5 flex items-center gap-1 text-xs text-ink-muted">
            <MapPin class="h-3.5 w-3.5 shrink-0 text-crimson" :stroke-width="1.75" />
            {{ venue.address }}
          </p>
        </div>
        <span class="rounded-md border border-white/10 bg-charcoal-elevated px-2.5 py-1 text-[11px] font-semibold text-ink-body">
          {{ venue.kecamatan }}
        </span>
      </div>

      <!-- Baris Informasi Jadwal Tayang (Read-Only) -->
      <div class="divide-y divide-white/10">
        <div
          v-for="item in venue.items"
          :key="item.showtime_id"
          class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5 px-4 py-3.5"
        >
          <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-sm font-semibold text-ink-heading">{{ item.studio_name }}</span>
              <span class="rounded bg-subtle px-2 py-0.5 text-[11px] font-medium text-ink-body">
                {{ item.studio_type }}
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs text-ink-muted tabular-nums">
              <span class="inline-flex items-center gap-1 whitespace-nowrap">
                <Calendar class="h-3.5 w-3.5 shrink-0 text-ink-muted" :stroke-width="1.75" />
                {{ formatDateId(item.show_date) }}
              </span>
              <span class="inline-flex items-center gap-1 whitespace-nowrap font-semibold text-ink-heading">
                <Clock class="h-3.5 w-3.5 shrink-0 text-ambercine" :stroke-width="1.75" />
                {{ formatTimeWib(item.start_time) }}
              </span>
            </div>
          </div>

          <div class="flex shrink-0 items-center gap-3">
            <div class="text-left sm:text-right">
              <span class="block whitespace-nowrap text-[10px] font-medium uppercase tracking-wide text-ink-muted">
                Estimasi Tiket
              </span>
              <span class="block whitespace-nowrap font-mono text-sm font-semibold text-ink-heading tabular-nums">
                {{ formatRupiah(item.ticket_price) }}
              </span>
            </div>

            <span
              class="shrink-0 whitespace-nowrap rounded-lg px-2.5 py-1 text-[11px] font-semibold"
              :class="getScreeningBadge(item.screening_status || screeningStatus).className"
            >
              {{ getScreeningBadge(item.screening_status || screeningStatus).label }}
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
