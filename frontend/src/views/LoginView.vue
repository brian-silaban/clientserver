<script setup>
import { reactive, ref, onMounted, onBeforeUnmount } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { LogIn, Eye, EyeOff, HelpCircle, Sparkles, X, ShieldCheck } from 'lucide-vue-next';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import AuthCharacterStage from '@/components/AuthCharacterStage.vue';

const auth = useAuthStore();
const toast = useToastStore();
const route = useRoute();
const router = useRouter();

const form = reactive({
  identifier: '',
  password: '',
});

const errorMsg = ref('');
const fieldErrors = ref({});
const showPassword = ref(false);
const testerInfoOpen = ref(false);
const testerPopoverRef = ref(null);

function fillTesterCredentials() {
  form.identifier = 'tester@anicine.local';
  form.password = 'Tester#AniCine2026';
  errorMsg.value = '';
  fieldErrors.value = {};
  testerInfoOpen.value = false;
  toast.info('Akun Admin Tester diisikan. Klik Masuk untuk melihat tampilan penuh (hanya baca).');
}

function handleOutsideClick(event) {
  if (testerInfoOpen.value && testerPopoverRef.value && !testerPopoverRef.value.contains(event.target)) {
    testerInfoOpen.value = false;
  }
}

function handleKeydown(event) {
  if (event.key === 'Escape' && testerInfoOpen.value) {
    testerInfoOpen.value = false;
  }
}

async function handleSubmit() {
  errorMsg.value = '';
  fieldErrors.value = {};

  try {
    const user = await auth.login(form.identifier, form.password);
    if (user.role === 'admin_tester' || user.is_readonly) {
      toast.welcome(
        `Mode Admin Tester aktif (${user.username})`,
        'Anda dapat meninjau seluruh halaman & Panel Admin secara hanya baca.'
      );
    } else {
      toast.welcome(
        `Selamat datang kembali, ${user.username}!`,
        'Anda berhasil masuk ke akun AniCine.'
      );
    }

    const redirectPath = typeof route.query.redirect === 'string' ? route.query.redirect : null;
    if (redirectPath) {
      router.push(redirectPath);
    } else if (user.role === 'admin' || user.role === 'admin_tester') {
      router.push({ name: 'admin-dashboard' });
    } else {
      router.push({ name: 'home' });
    }
  } catch (err) {
    errorMsg.value = err.message || 'Gagal masuk ke akun.';
    fieldErrors.value = err.errors || {};
  }
}

onMounted(() => {
  document.addEventListener('mousedown', handleOutsideClick);
  window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  document.removeEventListener('mousedown', handleOutsideClick);
  window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <AuthCharacterStage card-width-class="max-w-md">
    <div class="flex items-start justify-between gap-3">
      <div>
        <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
          Masuk Akun · AniCine
        </p>
        <h1 class="mt-1 font-display text-2xl font-bold text-ink-heading">
          Masuk ke Akun Anda
        </h1>
      </div>

      <!-- Tombol Info Kecil di Sudut Kanan Atas untuk Akses Admin Tester -->
      <div ref="testerPopoverRef" class="relative shrink-0">
        <button
          type="button"
          class="flex h-8 w-8 items-center justify-center rounded-full border border-white/15 bg-white/[0.04] text-stone-300 transition-colors hover:border-ambercine/50 hover:bg-ambercine/15 hover:text-amber-300"
          aria-label="Informasi akun Admin Tester"
          title="Info masuk Admin Tester (Mode Peninjau)"
          @click="testerInfoOpen = !testerInfoOpen"
        >
          <HelpCircle class="h-4 w-4" :stroke-width="1.9" />
        </button>

        <Transition name="dropdown-fade">
          <div
            v-if="testerInfoOpen"
            class="absolute right-0 top-10 z-30 w-72 rounded-2xl border border-ambercine/30 bg-[#15171c] p-4 shadow-2xl"
            role="dialog"
            aria-label="Informasi Akun Admin Tester"
          >
            <div class="flex items-start justify-between gap-2">
              <div class="flex items-center gap-1.5 text-amber-300">
                <ShieldCheck class="h-4 w-4 shrink-0" :stroke-width="1.9" />
                <p class="text-xs font-bold uppercase tracking-wider">Akun Admin Tester</p>
              </div>
              <button
                type="button"
                class="rounded p-0.5 text-stone-400 hover:bg-white/10 hover:text-white"
                aria-label="Tutup informasi"
                @click="testerInfoOpen = false"
              >
                <X class="h-3.5 w-3.5" />
              </button>
            </div>

            <p class="mt-2 text-xs leading-relaxed text-stone-300">
              Untuk dosen atau pengunjung yang ingin meninjau seluruh tampilan &amp; Panel Admin secara aman (<strong>hanya baca</strong>, tidak dapat mengubah data).
            </p>

            <div class="mt-3 space-y-1.5 rounded-xl border border-white/10 bg-charcoal/90 px-3 py-2.5 font-mono text-[11px] text-stone-200">
              <div class="flex items-center justify-between gap-2">
                <span class="text-stone-500">Email</span>
                <span class="select-all text-white">tester@anicine.local</span>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span class="text-stone-500">Sandi</span>
                <span class="select-all text-white">Tester#AniCine2026</span>
              </div>
            </div>

            <button
              type="button"
              class="mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-ambercine px-3 py-2 text-xs font-semibold text-charcoal transition-colors hover:bg-amber-400"
              @click="fillTesterCredentials"
            >
              <Sparkles class="h-3.5 w-3.5" :stroke-width="2" />
              Isi Otomatis
            </button>
          </div>
        </Transition>
      </div>
    </div>

    <p class="mt-1 text-sm text-ink-muted">
      Masuk untuk menulis ulasan, memberi rating anime, dan mengelola daftar tontonan pribadi.
    </p>

    <div
      v-if="errorMsg"
      class="mt-4 rounded-xl border border-crimson/40 bg-crimson-soft/50 px-4 py-3 text-sm text-crimson"
    >
      {{ errorMsg }}
    </div>

    <form class="mt-6 space-y-4" @submit.prevent="handleSubmit">
      <div>
        <label for="login-identifier" class="mb-1.5 block text-xs font-semibold text-ink-heading">
          Email atau Username
        </label>
        <input
          id="login-identifier"
          v-model="form.identifier"
          type="text"
          autocomplete="username"
          required
          placeholder="nama@email.com atau username"
          class="input-field"
        />
        <p v-if="fieldErrors.identifier" class="mt-1 text-xs text-crimson">{{ fieldErrors.identifier }}</p>
      </div>

      <div>
        <label for="login-password" class="mb-1.5 block text-xs font-semibold text-ink-heading">
          Kata Sandi
        </label>
        <div class="relative">
          <input
            id="login-password"
            v-model="form.password"
            :type="showPassword ? 'text' : 'password'"
            autocomplete="current-password"
            required
            placeholder="Masukkan kata sandi"
            class="input-field !pr-11"
          />
          <button
            type="button"
            class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-stone-400 transition-colors hover:bg-white/10 hover:text-white"
            :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
            :title="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
            @click="showPassword = !showPassword"
          >
            <EyeOff v-if="showPassword" class="h-4 w-4" :stroke-width="1.75" />
            <Eye v-else class="h-4 w-4" :stroke-width="1.75" />
          </button>
        </div>
        <p v-if="fieldErrors.password" class="mt-1 text-xs text-crimson">{{ fieldErrors.password }}</p>
      </div>

      <button type="submit" class="btn-primary w-full" :disabled="auth.loading">
        <LogIn class="h-4 w-4" :stroke-width="1.75" />
        {{ auth.loading ? 'Memverifikasi...' : 'Masuk' }}
      </button>
    </form>

    <p class="mt-5 text-center text-sm text-ink-muted">
      Belum punya akun?
      <RouterLink
        :to="{ name: 'register', query: route.query }"
        class="font-semibold text-crimson hover:underline"
      >
        Daftar sekarang
      </RouterLink>
    </p>
  </AuthCharacterStage>
</template>
