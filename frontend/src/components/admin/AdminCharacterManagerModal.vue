<script setup>
import { ref, reactive, watch, onMounted, onBeforeUnmount } from 'vue';
import { X, Plus, Pencil, Trash2, Mic2, UserRound, RotateCcw, Save } from 'lucide-vue-next';
import { http } from '@/api/http';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';

const props = defineProps({
  anime: {
    type: Object,
    required: true,
  },
});

const emit = defineEmits(['close']);

const toast = useToastStore();
const confirmDialog = useConfirmStore();

const characters = ref([]);
const loading = ref(true);
const saving = ref(false);
const editingCharId = ref(null);
const formErrors = ref({});

const vaSuggestions = ref([]);
const showVaDropdown = ref(false);
let vaSearchTimer = null;

const form = reactive({
  character_name: '',
  character_image_url: '',
  role: 'MAIN',
  display_order: '',
  va_name: '',
  va_language: 'Japanese',
  va_image_url: '',
});

function resetForm() {
  editingCharId.value = null;
  formErrors.value = {};
  Object.assign(form, {
    character_name: '',
    character_image_url: '',
    role: characters.value.length < 4 ? 'MAIN' : 'SUPPORTING',
    display_order: '',
    va_name: '',
    va_language: 'Japanese',
    va_image_url: '',
  });
  showVaDropdown.value = false;
}

async function loadCharacters() {
  loading.value = true;
  try {
    const res = await http.get(`/admin/anime/${props.anime.anime_id}/characters`, { fresh: true });
    characters.value = res.data?.characters || [];
    if (editingCharId.value === null) {
      form.role = characters.value.length < 4 ? 'MAIN' : 'SUPPORTING';
    }
  } catch (err) {
    toast.error(err.message || 'Gagal memuat daftar karakter.');
  } finally {
    loading.value = false;
  }
}

function startEdit(item) {
  editingCharId.value = item.character_id;
  formErrors.value = {};
  Object.assign(form, {
    character_name: item.character_name || '',
    character_image_url: item.character_image_url || '',
    role: item.role || 'SUPPORTING',
    display_order: item.display_order || '',
    va_name: item.va_name || '',
    va_language: item.va_language || 'Japanese',
    va_image_url: item.va_image_url || '',
  });
  showVaDropdown.value = false;
}

function onVaNameInput() {
  clearTimeout(vaSearchTimer);
  const query = form.va_name.trim();
  if (query.length < 2) {
    vaSuggestions.value = [];
    showVaDropdown.value = false;
    return;
  }

  vaSearchTimer = setTimeout(async () => {
    try {
      const res = await http.get(`/admin/voice-actors?q=${encodeURIComponent(query)}`, { fresh: true });
      vaSuggestions.value = res.data || [];
      showVaDropdown.value = vaSuggestions.value.length > 0;
    } catch {
      vaSuggestions.value = [];
      showVaDropdown.value = false;
    }
  }, 220);
}

function pickVaSuggestion(va) {
  form.va_name = va.name || '';
  form.va_language = va.language || 'Japanese';
  form.va_image_url = va.image_url || '';
  showVaDropdown.value = false;
}

function hideVaDropdownDelayed() {
  setTimeout(() => {
    showVaDropdown.value = false;
  }, 160);
}

async function submitForm() {
  saving.value = true;
  formErrors.value = {};

  const payload = {
    character_name: form.character_name.trim(),
    character_image_url: form.character_image_url.trim(),
    role: form.role,
    display_order: form.display_order === '' ? '' : Number(form.display_order),
    va_name: form.va_name.trim(),
    va_language: form.va_language.trim() || 'Japanese',
    va_image_url: form.va_image_url.trim(),
  };

  try {
    let res;
    if (editingCharId.value === null) {
      res = await http.post(`/admin/anime/${props.anime.anime_id}/characters`, payload);
      toast.success(`Karakter "${payload.character_name}" berhasil ditambahkan.`);
    } else {
      res = await http.put(`/admin/anime/${props.anime.anime_id}/characters/${editingCharId.value}`, payload);
      toast.success(`Data karakter "${payload.character_name}" berhasil diperbarui.`);
    }

    characters.value = res.data?.characters || [];
    resetForm();
  } catch (err) {
    formErrors.value = err.errors || {};
    toast.error(err.message || 'Gagal menyimpan data karakter.');
  } finally {
    saving.value = false;
  }
}

async function deleteCharacter(item) {
  const confirmed = await confirmDialog.ask({
    title: 'Hapus Karakter?',
    message: `Hapus karakter "${item.character_name}" dari anime "${props.anime.title}"?`,
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) return;

  try {
    const res = await http.delete(`/admin/anime/${props.anime.anime_id}/characters/${item.character_id}`);
    characters.value = res.data?.characters || [];
    if (editingCharId.value === item.character_id) {
      resetForm();
    }
    toast.info(`Karakter "${item.character_name}" berhasil dihapus.`);
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus karakter.');
  }
}

function onKeydown(e) {
  if (e.key === 'Escape') {
    emit('close');
  }
}

watch(
  () => props.anime.anime_id,
  () => {
    resetForm();
    loadCharacters();
  }
);

onMounted(() => {
  loadCharacters();
  window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
  clearTimeout(vaSearchTimer);
  window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
  <div
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
    @click.self="emit('close')"
  >
    <div class="flex max-h-[90vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-white/15 bg-charcoal-elevated shadow-2xl">
      <!-- Header Modal -->
      <div class="flex items-start justify-between gap-4 border-b border-white/10 px-6 py-4">
        <div class="flex min-w-0 items-center gap-3.5">
          <img
            v-if="anime.image_url"
            :src="anime.image_url"
            :alt="anime.title"
            class="h-12 w-9 shrink-0 rounded-lg object-cover ring-1 ring-white/10"
          />
          <div class="min-w-0">
            <p class="font-mono text-[11px] font-semibold uppercase tracking-wider text-crimson">
              Karakter &amp; Pengisi Suara &middot; #{{ anime.anime_id }}
            </p>
            <h2 class="truncate font-display text-lg font-bold text-ink-heading sm:text-xl">
              {{ anime.title }}
            </h2>
          </div>
        </div>
        <button
          type="button"
          class="rounded-lg p-1.5 text-stone-400 hover:bg-white/10 hover:text-white"
          aria-label="Tutup modal"
          @click="emit('close')"
        >
          <X class="h-5 w-5" />
        </button>
      </div>

      <!-- Konten 2 Kolom -->
      <div class="grid flex-1 gap-6 overflow-y-auto p-6 lg:grid-cols-12">
        <!-- Daftar Karakter & Seiyuu -->
        <div class="space-y-3 lg:col-span-7">
          <div class="flex items-center justify-between">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-muted">
              Daftar Terdaftar ({{ characters.length }})
            </h3>
            <span class="text-[11px] text-stone-500">Diurutkan sesuai urutan tampil</span>
          </div>

          <div v-if="loading" class="space-y-2.5">
            <div v-for="n in 4" :key="n" class="h-20 animate-pulse rounded-xl bg-charcoal/70" />
          </div>

          <div
            v-else-if="characters.length === 0"
            class="rounded-xl border border-dashed border-white/15 bg-charcoal/50 px-5 py-10 text-center"
          >
            <UserRound class="mx-auto h-8 w-8 text-stone-500" :stroke-width="1.5" />
            <p class="mt-2 text-sm font-semibold text-ink-heading">Belum ada karakter terdaftar</p>
            <p class="mt-1 text-xs text-ink-muted">
              Gunakan formulir di samping untuk menambahkan karakter beserta pengisi suaranya.
            </p>
          </div>

          <ul v-else class="space-y-2.5">
            <li
              v-for="item in characters"
              :key="item.character_id"
              class="rounded-xl border p-3 transition-colors"
              :class="
                editingCharId === item.character_id
                  ? 'border-crimson/60 bg-crimson/[0.08]'
                  : 'border-white/10 bg-charcoal/70 hover:border-white/20'
              "
            >
              <div class="flex items-center justify-between gap-3">
                <!-- Info Karakter -->
                <div class="flex min-w-0 items-center gap-3">
                  <div class="relative h-12 w-10 shrink-0 overflow-hidden rounded-lg bg-white/5 ring-1 ring-white/10">
                    <img
                      v-if="item.character_image_url"
                      :src="item.character_image_url"
                      :alt="item.character_name"
                      loading="lazy"
                      class="h-full w-full object-cover"
                    />
                    <div v-else class="flex h-full w-full items-center justify-center text-stone-500">
                      <UserRound class="h-4 w-4" />
                    </div>
                  </div>
                  <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                      <p class="truncate text-sm font-semibold text-ink-heading">{{ item.character_name }}</p>
                      <span
                        class="rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase"
                        :class="
                          item.role === 'MAIN'
                            ? 'bg-crimson-soft text-rose-300'
                            : 'bg-white/10 text-stone-300'
                        "
                      >
                        {{ item.role === 'MAIN' ? 'Utama' : 'Pendukung' }}
                      </span>
                      <span class="font-mono text-[10px] text-stone-500">#{{ item.display_order }}</span>
                    </div>

                    <!-- Info Pengisi Suara -->
                    <div class="mt-1 flex items-center gap-1.5 text-xs text-ink-muted">
                      <Mic2 class="h-3 w-3 shrink-0 text-ambercine" />
                      <template v-if="item.va_name">
                        <span class="truncate text-stone-300">{{ item.va_name }}</span>
                        <span class="text-[11px] text-stone-500">&middot; {{ item.va_language || 'Japanese' }}</span>
                      </template>
                      <span v-else class="italic text-stone-500">Pengisi suara belum diisi</span>
                    </div>
                  </div>
                </div>

                <!-- Foto VA + Aksi -->
                <div class="flex shrink-0 items-center gap-2">
                  <img
                    v-if="item.va_image_url"
                    :src="item.va_image_url"
                    :alt="item.va_name || 'Pengisi suara'"
                    loading="lazy"
                    class="hidden h-10 w-8 rounded object-cover ring-1 ring-white/10 sm:block"
                  />
                  <button
                    type="button"
                    class="rounded-lg border border-white/15 bg-white/[0.03] p-1.5 text-stone-300 hover:border-ambercine/40 hover:text-amber-300"
                    title="Edit karakter"
                    @click="startEdit(item)"
                  >
                    <Pencil class="h-3.5 w-3.5" />
                  </button>
                  <button
                    type="button"
                    v-tester-lock
                    class="rounded-lg border border-crimson/30 bg-crimson/10 p-1.5 text-rose-300 hover:bg-crimson/20"
                    title="Hapus karakter"
                    @click="deleteCharacter(item)"
                  >
                    <Trash2 class="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>
            </li>
          </ul>
        </div>

        <!-- Form Tambah / Edit Karakter & Pengisi Suara -->
        <div class="lg:col-span-5">
          <form
            class="sticky top-0 space-y-4 rounded-2xl border border-white/10 bg-charcoal/80 p-5"
            @submit.prevent="submitForm"
          >
            <div class="flex items-center justify-between border-b border-white/10 pb-3">
              <h3 class="font-display text-base font-bold text-ink-heading">
                {{ editingCharId === null ? 'Tambah Karakter Baru' : 'Ubah Karakter & Seiyuu' }}
              </h3>
              <button
                v-if="editingCharId !== null"
                type="button"
                class="inline-flex items-center gap-1 text-xs font-medium text-stone-400 hover:text-white"
                @click="resetForm"
              >
                <RotateCcw class="h-3.5 w-3.5" />
                Batal Edit
              </button>
            </div>

            <!-- Bagian 1: Data Karakter -->
            <div class="space-y-3">
              <p class="text-[11px] font-semibold uppercase tracking-wider text-crimson">Informasi Karakter</p>

              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">Nama Karakter *</label>
                <input
                  v-model="form.character_name"
                  type="text"
                  required
                  placeholder="Contoh: Tanjiro Kamado"
                  class="input-field text-xs"
                />
                <p v-if="formErrors.character_name" class="mt-1 text-[11px] text-rose-400">
                  {{ formErrors.character_name }}
                </p>
              </div>

              <div class="grid grid-cols-2 gap-3">
                <div>
                  <label class="mb-1 block text-xs font-semibold text-ink-muted">Peran</label>
                  <select v-model="form.role" class="input-field text-xs">
                    <option value="MAIN">Karakter Utama</option>
                    <option value="SUPPORTING">Karakter Pendukung</option>
                  </select>
                </div>
                <div>
                  <label class="mb-1 block text-xs font-semibold text-ink-muted">Urutan Tampil</label>
                  <input
                    v-model="form.display_order"
                    type="number"
                    min="1"
                    placeholder="Otomatis"
                    class="input-field text-xs tabular-nums"
                  />
                </div>
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">URL Foto Karakter (opsional)</label>
                <div class="flex items-center gap-2.5">
                  <input
                    v-model="form.character_image_url"
                    type="url"
                    placeholder="https://..."
                    class="input-field flex-1 text-xs"
                  />
                  <img
                    v-if="form.character_image_url"
                    :src="form.character_image_url"
                    alt="Pratinjau karakter"
                    class="h-9 w-7 shrink-0 rounded object-cover ring-1 ring-white/15"
                  />
                </div>
                <p v-if="formErrors.character_image_url" class="mt-1 text-[11px] text-rose-400">
                  {{ formErrors.character_image_url }}
                </p>
              </div>
            </div>

            <!-- Bagian 2: Data Pengisi Suara (Seiyuu) -->
            <div class="space-y-3 border-t border-white/10 pt-4">
              <p class="text-[11px] font-semibold uppercase tracking-wider text-ambercine">
                Pengisi Suara / Voice Actor (Opsional)
              </p>

              <div class="relative">
                <label class="mb-1 block text-xs font-semibold text-ink-muted">Nama Pengisi Suara</label>
                <input
                  v-model="form.va_name"
                  type="text"
                  placeholder="Contoh: Natsuki Hanae"
                  class="input-field text-xs"
                  autocomplete="off"
                  @input="onVaNameInput"
                  @blur="hideVaDropdownDelayed"
                />
                <div
                  v-if="showVaDropdown && vaSuggestions.length > 0"
                  class="absolute left-0 right-0 top-full z-20 mt-1 max-h-44 overflow-y-auto rounded-xl border border-white/15 bg-charcoal shadow-xl"
                >
                  <button
                    v-for="va in vaSuggestions"
                    :key="va.va_id"
                    type="button"
                    class="flex w-full items-center gap-2.5 px-3 py-2 text-left text-xs hover:bg-white/10"
                    @mousedown.prevent="pickVaSuggestion(va)"
                  >
                    <img
                      v-if="va.image_url"
                      :src="va.image_url"
                      :alt="va.name"
                      class="h-7 w-6 shrink-0 rounded object-cover"
                    />
                    <div class="min-w-0">
                      <p class="truncate font-semibold text-white">{{ va.name }}</p>
                      <p class="text-[10px] text-stone-400">{{ va.language }}</p>
                    </div>
                  </button>
                </div>
                <p v-if="formErrors.va_name" class="mt-1 text-[11px] text-rose-400">
                  {{ formErrors.va_name }}
                </p>
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">Bahasa Sulih Suara</label>
                <select v-model="form.va_language" class="input-field text-xs">
                  <option value="Japanese">Japanese (Jepang)</option>
                  <option value="Indonesian">Indonesian (Indonesia)</option>
                  <option value="English">English (Inggris)</option>
                  <option value="Korean">Korean (Korea)</option>
                  <option value="Mandarin">Mandarin</option>
                </select>
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">URL Foto Pengisi Suara (opsional)</label>
                <div class="flex items-center gap-2.5">
                  <input
                    v-model="form.va_image_url"
                    type="url"
                    placeholder="https://..."
                    class="input-field flex-1 text-xs"
                  />
                  <img
                    v-if="form.va_image_url"
                    :src="form.va_image_url"
                    alt="Pratinjau pengisi suara"
                    class="h-9 w-7 shrink-0 rounded object-cover ring-1 ring-white/15"
                  />
                </div>
                <p v-if="formErrors.va_image_url" class="mt-1 text-[11px] text-rose-400">
                  {{ formErrors.va_image_url }}
                </p>
              </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
              <button type="submit" v-tester-lock class="btn-primary w-full justify-center text-xs" :disabled="saving">
                <Save v-if="editingCharId !== null" class="h-3.5 w-3.5" />
                <Plus v-else class="h-3.5 w-3.5" />
                {{
                  saving
                    ? 'Menyimpan...'
                    : editingCharId === null
                      ? 'Tambah Karakter & Seiyuu'
                      : 'Simpan Perubahan'
                }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</template>
