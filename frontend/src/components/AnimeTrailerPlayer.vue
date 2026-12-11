<script setup>
import { ref, computed, watch } from 'vue';
import { Play, ExternalLink, Film } from 'lucide-vue-next';

const props = defineProps({
  animeTitle: {
    type: String,
    default: '',
  },
  youtubeId: {
    type: String,
    default: null,
  },
});

const playing = ref(false);

const isValidYoutubeId = computed(() => {
  return typeof props.youtubeId === 'string' && /^[A-Za-z0-9_-]{11}$/.test(props.youtubeId);
});

const thumbnailUrl = computed(() => {
  if (!isValidYoutubeId.value) return '';
  return `https://i.ytimg.com/vi/${props.youtubeId}/hqdefault.jpg`;
});

const embedUrl = computed(() => {
  if (!isValidYoutubeId.value) return '';
  return `https://www.youtube-nocookie.com/embed/${props.youtubeId}?autoplay=1&rel=0`;
});

const youtubeWatchUrl = computed(() => {
  if (isValidYoutubeId.value) {
    return `https://www.youtube.com/watch?v=${props.youtubeId}`;
  }
  const q = encodeURIComponent(`${props.animeTitle} official anime trailer`);
  return `https://www.youtube.com/results?search_query=${q}`;
});

watch(
  () => props.youtubeId,
  () => {
    playing.value = false;
  }
);
</script>

<template>
  <section class="ticket-card overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 bg-subtle/40 px-5 py-3.5">
      <div class="flex items-center gap-2">
        <Film class="h-4 w-4 text-crimson" :stroke-width="1.75" />
        <h3 class="font-display text-base font-bold text-ink-heading">Trailer Resmi</h3>
      </div>
      <a
        :href="youtubeWatchUrl"
        target="_blank"
        rel="noopener noreferrer"
        class="inline-flex items-center gap-1 text-xs font-semibold text-ink-muted transition-colors hover:text-crimson"
      >
        Buka di YouTube
        <ExternalLink class="h-3.5 w-3.5" :stroke-width="1.75" />
      </a>
    </div>

    <!-- Pemutar YouTube Click-to-Play (Hemat Bandwidth & Cepat) -->
    <div v-if="isValidYoutubeId" class="relative aspect-video w-full bg-charcoal">
      <iframe
        v-if="playing"
        :src="embedUrl"
        :title="`Trailer resmi ${animeTitle}`"
        class="h-full w-full"
        frameborder="0"
        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
        allowfullscreen
      />
      <button
        v-else
        type="button"
        class="group relative block h-full w-full overflow-hidden text-left focus-visible:outline-none"
        @click="playing = true"
      >
        <img
          :src="thumbnailUrl"
          :alt="`Pratinjau trailer ${animeTitle}`"
          class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
        />
        <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/30 to-black/20 transition-colors group-hover:bg-black/45" />
        <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-4 text-center">
          <span class="flex h-16 w-16 items-center justify-center rounded-full bg-crimson text-white shadow-xl transition-transform duration-200 group-hover:scale-110">
            <Play class="ml-1 h-7 w-7 fill-white" :stroke-width="1.75" />
          </span>
          <span class="rounded-full bg-black/70 px-3.5 py-1 text-xs font-semibold text-white backdrop-blur-sm">
            Putar Trailer Resmi · {{ animeTitle }}
          </span>
        </div>
      </button>
    </div>

    <!-- Fallback bila Anime Klasik Belum Memiliki ID Trailer -->
    <div v-else class="flex flex-col items-start justify-between gap-3 p-5 sm:flex-row sm:items-center">
      <p class="text-xs leading-relaxed text-ink-muted">
        Trailer video resmi untuk <strong>{{ animeTitle }}</strong> belum tersedia di arsip kami. Anda dapat mencarinya langsung di kanal resmi YouTube.
      </p>
      <a
        :href="youtubeWatchUrl"
        target="_blank"
        rel="noopener noreferrer"
        class="btn-secondary shrink-0 !px-3.5 !py-2 text-xs"
      >
        Cari Trailer Resmi
        <ExternalLink class="h-3.5 w-3.5" :stroke-width="1.75" />
      </a>
    </div>
  </section>
</template>
