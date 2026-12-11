<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue';
import { Search, X, Loader2 } from 'lucide-vue-next';
import { http } from '@/api/http';
import { POSTER_FALLBACK_SVG, onPosterError } from '@/utils/formatters';

const props = defineProps({
  modelValue: {
    type: [Number, String],
    default: '',
  },
  placeholder: {
    type: String,
    default: 'Ketik judul anime untuk mencari...',
  },
  required: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['update:modelValue', 'select']);

const containerRef = ref(null);
const query = ref('');
const results = ref([]);
const selectedAnime = ref(null);
const loading = ref(false);
const open = ref(false);
let debounceTimer = null;

async function fetchOptions(keyword) {
  loading.value = true;
  try {
    const params = new URLSearchParams({
      page: '1',
      per_page: '8',
      sort: 'popularity',
    });
    if (keyword.trim() !== '') {
      params.set('q', keyword.trim());
    }
    const res = await http.get(`/anime?${params.toString()}`);
    results.value = res.data || [];
  } catch {
    results.value = [];
  } finally {
    loading.value = false;
  }
}

function handleInput() {
  open.value = true;
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => {
    fetchOptions(query.value);
  }, 250);
}

function handleFocus() {
  open.value = true;
  if (results.value.length === 0) {
    fetchOptions(query.value);
  }
}

function chooseAnime(item) {
  selectedAnime.value = item;
  query.value = item.title;
  open.value = false;
  emit('update:modelValue', item.anime_id);
  emit('select', item);
}

function clearSelection() {
  selectedAnime.value = null;
  query.value = '';
  emit('update:modelValue', '');
  emit('select', null);
}

function handleClickOutside(event) {
  if (containerRef.value && !containerRef.value.contains(event.target)) {
    open.value = false;
  }
}

watch(
  () => props.modelValue,
  (val) => {
    if (!val) {
      selectedAnime.value = null;
      query.value = '';
    }
  }
);

onMounted(() => {
  document.addEventListener('mousedown', handleClickOutside);
});

onBeforeUnmount(() => {
  clearTimeout(debounceTimer);
  document.removeEventListener('mousedown', handleClickOutside);
});
</script>

<template>
  <div ref="containerRef" class="relative">
    <!-- Input tersembunyi untuk validasi HTML required saat belum memilih -->
    <input
      v-if="required"
      type="text"
      :value="modelValue"
      required
      tabindex="-1"
      class="pointer-events-none absolute inset-0 h-full w-full opacity-0"
      aria-hidden="true"
    />

    <!-- Tampilan Anime Terpilih -->
    <div
      v-if="selectedAnime"
      class="flex items-center justify-between gap-2 rounded-lg border border-white/15 bg-charcoal-elevated px-2.5 py-1.5"
    >
      <div class="flex min-w-0 items-center gap-2">
        <img
          :src="selectedAnime.image_url || POSTER_FALLBACK_SVG"
          :alt="selectedAnime.title"
          class="h-7 w-5 shrink-0 rounded object-cover"
          @error="onPosterError"
        />
        <div class="min-w-0">
          <p class="truncate text-xs font-semibold text-ink-heading">{{ selectedAnime.title }}</p>
          <p class="truncate font-mono text-[10px] text-ink-muted">
            #{{ selectedAnime.anime_id }} · {{ selectedAnime.type_name || 'Anime' }}
            <span v-if="selectedAnime.premiered_year">· {{ selectedAnime.premiered_year }}</span>
          </p>
        </div>
      </div>
      <button
        type="button"
        class="shrink-0 rounded p-1 text-ink-muted hover:bg-subtle hover:text-crimson"
        title="Ganti anime"
        @click="clearSelection"
      >
        <X class="h-3.5 w-3.5" :stroke-width="2" />
      </button>
    </div>

    <!-- Input Pencarian Judul Anime -->
    <div v-else class="relative">
      <Search
        class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ink-muted"
        :stroke-width="1.75"
      />
      <input
        v-model="query"
        type="text"
        :placeholder="placeholder"
        class="input-field !pl-8 !pr-8 text-xs"
        autocomplete="off"
        @input="handleInput"
        @focus="handleFocus"
      />
      <Loader2
        v-if="loading"
        class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 animate-spin text-ink-muted"
      />
    </div>

    <!-- Dropdown Hasil Pencarian -->
    <div
      v-if="open && !selectedAnime"
      class="absolute left-0 right-0 z-50 mt-1.5 max-h-64 overflow-y-auto rounded-xl border border-white/10 bg-charcoal-elevated shadow-lg"
    >
      <div v-if="loading && results.length === 0" class="px-3.5 py-4 text-center text-xs text-ink-muted">
        Mencari judul anime...
      </div>
      <div v-else-if="results.length === 0" class="px-3.5 py-4 text-center text-xs text-ink-muted">
        Judul anime tidak ditemukan. Coba kata kunci lain.
      </div>
      <button
        v-for="item in results"
        v-else
        :key="item.anime_id"
        type="button"
        class="flex w-full items-center gap-2.5 border-b border-white/10 px-3 py-2 text-left transition-colors last:border-b-0 hover:bg-subtle/70"
        @click="chooseAnime(item)"
      >
        <img
          :src="item.image_url || POSTER_FALLBACK_SVG"
          :alt="item.title"
          class="h-10 w-7 shrink-0 rounded object-cover"
          @error="onPosterError"
        />
        <div class="min-w-0 flex-1">
          <p class="truncate text-xs font-semibold text-ink-heading">{{ item.title }}</p>
          <p class="truncate text-[11px] text-ink-muted">
            {{ item.type_name || 'Anime' }}
            <span v-if="item.premiered_year">· {{ item.premiered_year }}</span>
            <span class="ml-1 font-mono text-[10px]">(#{{ item.anime_id }})</span>
          </p>
        </div>
      </button>
    </div>
  </div>
</template>
