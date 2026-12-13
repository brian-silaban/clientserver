<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue';
import { useRoute } from 'vue-router';
import { MessageSquarePlus, X, Send, Sparkles, Bug, Film, MessageCircle } from 'lucide-vue-next';
import { http } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

const route = useRoute();
const auth = useAuthStore();
const toast = useToastStore();

const isOpen = ref(false);
const submitting = ref(false);
const fieldErrors = ref({});
const wrapperRef = ref(null);

const form = reactive({
  category: 'FEATURE',
  sender_name: '',
  sender_contact: '',
  message: '',
  website: '', // Honeypot tersembunyi untuk menyaring bot
});

const categories = [
  { value: 'FEATURE', label: 'Saran Fitur', icon: Sparkles },
  { value: 'BUG', label: 'Laporan Kendala', icon: Bug },
  { value: 'ANIME_REQUEST', label: 'Request Anime', icon: Film },
  { value: 'OTHER', label: 'Lainnya', icon: MessageCircle },
];

const remainingChars = computed(() => 1000 - form.message.length);

function toggleOpen() {
  isOpen.value = !isOpen.value;
  if (isOpen.value) {
    fieldErrors.value = {};
    if (!form.sender_name && auth.isAuthenticated && auth.displayName) {
      form.sender_name = auth.displayName;
    }
    if (!form.sender_contact && auth.isAuthenticated && auth.user?.email) {
      form.sender_contact = auth.user.email;
    }
  }
}

function closePanel() {
  isOpen.value = false;
}

function handleDocumentClick(e) {
  if (isOpen.value && wrapperRef.value && !wrapperRef.value.contains(e.target)) {
    closePanel();
  }
}

function handleKeydown(e) {
  if (e.key === 'Escape' && isOpen.value) {
    closePanel();
  }
}

async function submitFeedback() {
  fieldErrors.value = {};
  if (form.message.trim().length < 10) {
    fieldErrors.value = { message: 'Tuliskan masukan minimal 10 karakter.' };
    return;
  }

  submitting.value = true;
  try {
    await http.post('/feedback', {
      category: form.category,
      sender_name: form.sender_name.trim(),
      sender_contact: form.sender_contact.trim(),
      message: form.message.trim(),
      page_url: route.fullPath || '/',
      website: form.website,
    });

    toast.success('Terima kasih! Masukan Anda telah terkirim ke tim AniCine.');
    form.message = '';
    form.category = 'FEATURE';
    if (!auth.isAuthenticated) {
      form.sender_name = '';
      form.sender_contact = '';
    }
    closePanel();
  } catch (err) {
    fieldErrors.value = err.errors || {};
    toast.error(err.message || 'Gagal mengirim masukan. Silakan coba lagi.');
  } finally {
    submitting.value = false;
  }
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick);
  window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocumentClick);
  window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <div ref="wrapperRef" class="fixed bottom-5 right-5 z-40 flex flex-col items-end">
    <!-- Pop-up Formulir Masukan & Saran -->
    <Transition name="dropdown-fade">
      <div
        v-if="isOpen"
        class="mb-3 w-[calc(100vw-2.5rem)] max-w-sm overflow-hidden rounded-2xl border border-white/15 bg-charcoal-elevated shadow-2xl"
        role="dialog"
        aria-label="Formulir Masukan dan Saran"
      >
        <div class="flex items-start justify-between gap-3 border-b border-white/10 bg-charcoal/80 px-4 py-3.5">
          <div>
            <p class="font-display text-base font-bold text-white">Masukan &amp; Saran</p>
            <p class="mt-0.5 text-[11px] leading-relaxed text-stone-400">
              Bantu kami mengembangkan AniCine. Tidak perlu masuk akun.
            </p>
          </div>
          <button
            type="button"
            class="rounded-lg p-1 text-stone-400 transition-colors hover:bg-white/10 hover:text-white"
            aria-label="Tutup formulir masukan"
            @click="closePanel"
          >
            <X class="h-4 w-4" />
          </button>
        </div>

        <form class="space-y-3.5 p-4" @submit.prevent="submitFeedback">
          <!-- Pilihan Kategori -->
          <div>
            <span class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wider text-stone-400">
              Kategori
            </span>
            <div class="grid grid-cols-2 gap-1.5">
              <button
                v-for="cat in categories"
                :key="cat.value"
                type="button"
                class="inline-flex items-center justify-center gap-1.5 rounded-lg border px-2.5 py-2 text-[11px] font-medium transition-colors"
                :class="
                  form.category === cat.value
                    ? 'border-crimson bg-crimson/15 text-rose-200'
                    : 'border-white/10 bg-charcoal/60 text-stone-300 hover:border-white/20 hover:text-white'
                "
                @click="form.category = cat.value"
              >
                <component :is="cat.icon" class="h-3.5 w-3.5 shrink-0" :stroke-width="1.75" />
                <span>{{ cat.label }}</span>
              </button>
            </div>
          </div>

          <!-- Nama & Kontak Opsional -->
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label for="fb-name" class="mb-1 block text-[11px] font-medium text-stone-300">
                Nama <span class="text-stone-500">(opsional)</span>
              </label>
              <input
                id="fb-name"
                v-model="form.sender_name"
                type="text"
                maxlength="80"
                placeholder="Nama Anda"
                class="input-field !py-2 text-xs"
              />
            </div>
            <div>
              <label for="fb-contact" class="mb-1 block text-[11px] font-medium text-stone-300">
                Email <span class="text-stone-500">(opsional)</span>
              </label>
              <input
                id="fb-contact"
                v-model="form.sender_contact"
                type="text"
                maxlength="120"
                placeholder="nama@email.com"
                class="input-field !py-2 text-xs"
              />
            </div>
          </div>

          <!-- Kolom Honeypot Tersembunyi (Anti-Bot) -->
          <div class="hidden" aria-hidden="true">
            <input v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
          </div>

          <!-- Pesan Masukan -->
          <div>
            <div class="mb-1 flex items-center justify-between text-[11px]">
              <label for="fb-message" class="font-medium text-stone-300">Pesan Masukan *</label>
              <span class="font-mono text-[10px] text-stone-500 tabular-nums">{{ remainingChars }}</span>
            </div>
            <textarea
              id="fb-message"
              v-model="form.message"
              rows="3"
              minlength="10"
              maxlength="1000"
              required
              placeholder="Tuliskan saran, kendala yang ditemui, atau judul anime yang ingin ditambahkan..."
              class="input-field resize-none !py-2 text-xs leading-relaxed"
            />
            <p v-if="fieldErrors.message" class="mt-1 text-[11px] text-rose-400">
              {{ fieldErrors.message }}
            </p>
          </div>

          <button type="submit" v-tester-lock class="btn-primary w-full justify-center !py-2.5 text-xs" :disabled="submitting">
            <Send class="h-3.5 w-3.5" :stroke-width="1.75" />
            {{ submitting ? 'Mengirim...' : 'Kirim Masukan' }}
          </button>
        </form>
      </div>
    </Transition>

    <!-- Tombol Bulat Melayang Kanan Bawah (Ikon Saja) -->
    <button
      type="button"
      class="flex h-12 w-12 items-center justify-center rounded-full border border-rose-400/30 bg-crimson text-white shadow-lg shadow-black/40 transition-transform duration-200 hover:scale-105 hover:bg-crimson-hover active:scale-95"
      :aria-label="isOpen ? 'Tutup formulir masukan' : 'Kirim masukan atau saran'"
      :title="isOpen ? 'Tutup' : 'Kirim Masukan & Saran'"
      @click="toggleOpen"
    >
      <X v-if="isOpen" class="h-5 w-5" :stroke-width="2" />
      <MessageSquarePlus v-else class="h-5 w-5" :stroke-width="1.9" />
    </button>
  </div>
</template>
