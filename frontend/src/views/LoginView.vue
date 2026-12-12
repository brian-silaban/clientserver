<script setup>
import { reactive, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { LogIn } from 'lucide-vue-next';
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

async function handleSubmit() {
  errorMsg.value = '';
  fieldErrors.value = {};

  try {
    const user = await auth.login(form.identifier, form.password);
    toast.welcome(
      `Selamat datang kembali, ${user.username}!`,
      'Anda berhasil masuk ke akun AniCine.'
    );

    const redirectPath = typeof route.query.redirect === 'string' ? route.query.redirect : null;
    if (redirectPath) {
      router.push(redirectPath);
    } else if (user.role === 'admin') {
      router.push({ name: 'admin-dashboard' });
    } else {
      router.push({ name: 'home' });
    }
  } catch (err) {
    errorMsg.value = err.message || 'Gagal masuk ke akun.';
    fieldErrors.value = err.errors || {};
  }
}
</script>

<template>
  <AuthCharacterStage card-width-class="max-w-md">
      <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
        Masuk Akun · AniCine
      </p>
      <h1 class="mt-1 font-display text-2xl font-bold text-ink-heading">
        Masuk ke Akun Anda
      </h1>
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
          <input
            id="login-password"
            v-model="form.password"
            type="password"
            autocomplete="current-password"
            required
            placeholder="Masukkan kata sandi"
            class="input-field"
          />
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
