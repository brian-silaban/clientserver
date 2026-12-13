<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import {
  Camera,
  Trash2,
  Save,
  KeyRound,
  Award,
  MessageSquare,
  ExternalLink,
  MapPin,
  Calendar,
  Star,
  ThumbsUp,
  CheckCircle2,
  Sparkles,
  Upload,
  Lock,
  Eye,
  EyeOff,
} from 'lucide-vue-next';
import { http } from '@/api/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import {
  RANK_TIERS,
  getRankMeta,
  formatDateId,
  formatDateTimeId,
  onPosterError,
  POSTER_FALLBACK_SVG,
} from '@/utils/formatters';
import UserAvatar from '@/components/UserAvatar.vue';
import RankBadge from '@/components/RankBadge.vue';

const MAX_AVATAR_BYTES = 1048576; // 1 MB
const ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const auth = useAuthStore();
const toast = useToastStore();

const activeTab = ref('profile'); // 'profile' | 'security' | 'ranks'
const loading = ref(true);
const savingProfile = ref(false);
const savingPassword = ref(false);
const uploadingAvatar = ref(false);
const deletingAvatar = ref(false);

const profileData = ref(null);
const reviewStats = ref({
  total_reviews: 0,
  helpful_received: 0,
  completed_anime: 0,
});
const myReviews = ref([]);

const selectedFile = ref(null);
const previewUrl = ref('');
const avatarError = ref('');
const fileInputRef = ref(null);

const profileForm = reactive({
  username: '',
  bio: '',
  location: '',
  gender: '',
  birth_date: '',
});
const profileErrors = ref({});

const passwordForm = reactive({
  current_password: '',
  new_password: '',
  new_password_confirm: '',
});
const showPasswordFields = reactive({
  current: false,
  next: false,
  confirm: false,
});
const passwordErrors = ref({});

const user = computed(() => profileData.value || auth.user || {});
const rankInfo = computed(() => {
  if (user.value?.rank_info) return user.value.rank_info;
  const lv = user.value?.role === 'admin' ? 6 : Number(user.value?.level || 1);
  return {
    level: lv,
    rank_key: user.value?.rank_key || getRankMeta(lv).key,
    rank_title: user.value?.rank_title || getRankMeta(lv).title,
    xp: Number(user.value?.xp || 0),
    min_xp: getRankMeta(lv).min_xp,
    next_level_xp: getRankMeta(lv).next_xp,
    xp_to_next: 0,
    progress_percent: lv >= 6 ? 100 : 0,
    is_max_rank: lv >= 6,
  };
});

const activeRankMeta = computed(() => getRankMeta(rankInfo.value.level, rankInfo.value.rank_key));
const nextTier = computed(() => {
  if (rankInfo.value.is_max_rank) return null;
  return RANK_TIERS.find((t) => t.level === rankInfo.value.level + 1) || null;
});

function syncFormFromUser(u) {
  if (!u) return;
  profileForm.username = u.username || '';
  profileForm.bio = u.bio || '';
  profileForm.location = u.location || '';
  profileForm.gender = u.gender || '';
  profileForm.birth_date = u.birth_date || '';
}

async function loadAll() {
  loading.value = true;
  try {
    const [meData, reviewsRes] = await Promise.all([
      auth.refreshProfile(),
      http.get('/reviews/me'),
    ]);
    if (meData?.user) {
      profileData.value = meData.user;
      syncFormFromUser(meData.user);
    }
    if (meData?.review_stats) {
      reviewStats.value = meData.review_stats;
    }
    myReviews.value = reviewsRes.data || [];
  } catch (err) {
    toast.error(err.message || 'Gagal memuat data profil.');
  } finally {
    loading.value = false;
  }
}

function handleFileChange(event) {
  avatarError.value = '';
  const file = event.target?.files?.[0] || null;
  if (!file) {
    selectedFile.value = null;
    previewUrl.value = '';
    return;
  }

  if (!ALLOWED_MIME_TYPES.includes(file.type)) {
    avatarError.value = 'Format foto hanya mendukung JPG, PNG, atau WebP.';
    selectedFile.value = null;
    previewUrl.value = '';
    return;
  }

  if (file.size > MAX_AVATAR_BYTES) {
    avatarError.value = 'Ukuran foto profil tidak boleh melebihi 1 MB.';
    selectedFile.value = null;
    previewUrl.value = '';
    return;
  }

  selectedFile.value = file;
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value);
  }
  previewUrl.value = URL.createObjectURL(file);
}

async function uploadAvatar() {
  if (!selectedFile.value) return;
  uploadingAvatar.value = true;
  avatarError.value = '';

  try {
    const formData = new FormData();
    formData.append('avatar', selectedFile.value);
    const res = await http.postForm('/auth/avatar', formData);
    if (res.data?.user) {
      profileData.value = res.data.user;
      auth.updateSession(res.data.user);
    }
    selectedFile.value = null;
    if (previewUrl.value) {
      URL.revokeObjectURL(previewUrl.value);
      previewUrl.value = '';
    }
    if (fileInputRef.value) {
      fileInputRef.value.value = '';
    }
    toast.success(res.message || 'Foto profil berhasil diperbarui.');
  } catch (err) {
    avatarError.value = err.errors?.avatar || err.message || 'Gagal mengunggah foto profil.';
    toast.error(avatarError.value);
  } finally {
    uploadingAvatar.value = false;
  }
}

async function deleteAvatar() {
  const confirmDialog = useConfirmStore();
  const confirmed = await confirmDialog.ask({
    title: 'Hapus Foto Profil?',
    message: 'Foto profil saat ini akan dihapus dan avatar Anda akan kembali menggunakan inisial.',
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
    variant: 'danger',
  });
  if (!confirmed) return;
  deletingAvatar.value = true;
  try {
    const res = await http.delete('/auth/avatar');
    if (res.data?.user) {
      profileData.value = res.data.user;
      auth.updateSession(res.data.user);
    }
    toast.info('Foto profil berhasil dihapus.');
  } catch (err) {
    toast.error(err.message || 'Gagal menghapus foto profil.');
  } finally {
    deletingAvatar.value = false;
  }
}

async function saveProfile() {
  savingProfile.value = true;
  profileErrors.value = {};

  try {
    const res = await http.put('/auth/me', {
      username: profileForm.username.trim(),
      bio: profileForm.bio.trim(),
      location: profileForm.location.trim(),
      gender: profileForm.gender,
      birth_date: profileForm.birth_date,
    });
    const updatedUser = res.data?.user;
    const freshToken = res.data?.token?.access_token || null;
    if (updatedUser) {
      profileData.value = updatedUser;
      auth.updateSession(updatedUser, freshToken);
      syncFormFromUser(updatedUser);
    }
    toast.success(res.message || 'Profil berhasil diperbarui.');
  } catch (err) {
    if (err.errors) {
      profileErrors.value = err.errors;
    }
    toast.error(err.message || 'Gagal memperbarui profil.');
  } finally {
    savingProfile.value = false;
  }
}

async function savePassword() {
  passwordErrors.value = {};
  if (passwordForm.new_password.length < 8) {
    passwordErrors.value = { new_password: 'Kata sandi baru minimal 8 karakter.' };
    return;
  }
  if (passwordForm.new_password !== passwordForm.new_password_confirm) {
    passwordErrors.value = { new_password_confirm: 'Konfirmasi kata sandi baru tidak cocok.' };
    return;
  }

  savingPassword.value = true;
  try {
    const res = await http.put('/auth/me', {
      current_password: passwordForm.current_password,
      new_password: passwordForm.new_password,
      new_password_confirm: passwordForm.new_password_confirm,
    });
    passwordForm.current_password = '';
    passwordForm.new_password = '';
    passwordForm.new_password_confirm = '';
    toast.success(res.message || 'Kata sandi berhasil diperbarui.');
  } catch (err) {
    if (err.errors) {
      passwordErrors.value = err.errors;
    }
    toast.error(err.message || 'Gagal memperbarui kata sandi.');
  } finally {
    savingPassword.value = false;
  }
}

onMounted(loadAll);
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
    <!-- Loading -->
    <div v-if="loading" class="space-y-5">
      <div class="h-52 animate-pulse rounded-2xl bg-charcoal-elevated" />
      <div class="h-80 animate-pulse rounded-2xl bg-charcoal-elevated" />
    </div>

    <div v-else class="space-y-6">
      <!-- Kartu Hero Profil & Progres XP -->
      <section
        v-reveal
        class="ticket-card overflow-hidden p-5 sm:p-7"
        :class="{ 'sovereign-profile-card': Number(rankInfo.level) === 10 }"
      >
        <div class="flex flex-col gap-6 sm:flex-row sm:items-start sm:justify-between">
          <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
            <UserAvatar
              :username="user.username"
              :avatar-url="previewUrl || user.avatar_url || ''"
              :level="rankInfo.level"
              :rank-key="rankInfo.rank_key"
              :is-admin="Boolean(user.is_admin || user.role === 'admin')"
              size="xl"
            />
            <div>
              <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-display text-2xl font-bold text-ink-heading sm:text-3xl">
                  {{ user.username }}
                </h1>
                <RankBadge
                  :level="rankInfo.level"
                  :rank-key="rankInfo.rank_key"
                  :rank-title="rankInfo.rank_title"
                  :is-admin="Boolean(user.is_admin || user.role === 'admin')"
                  size="md"
                />
              </div>

              <p v-if="user.bio" class="mt-2 max-w-xl whitespace-pre-line text-sm leading-relaxed text-ink-body">
                {{ user.bio }}
              </p>
              <p v-else class="mt-2 text-xs italic text-ink-muted">
                Belum ada bio singkat. Tambahkan bio agar pengunjung mengenal seleramu.
              </p>

              <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-muted">
                <span v-if="user.location" class="inline-flex items-center gap-1">
                  <MapPin class="h-3.5 w-3.5 text-crimson" :stroke-width="1.75" />
                  {{ user.location }}
                </span>
                <span v-if="user.join_date" class="inline-flex items-center gap-1">
                  <Calendar class="h-3.5 w-3.5 text-ambercine" :stroke-width="1.75" />
                  Bergabung {{ formatDateId(user.join_date) }}
                </span>
              </div>
            </div>
          </div>

          <RouterLink
            v-if="user.username"
            :to="{ name: 'public-profile', params: { username: user.username } }"
            class="btn-secondary shrink-0 !py-2 text-xs"
          >
            <ExternalLink class="h-3.5 w-3.5" :stroke-width="1.75" />
            Lihat Profil Publik
          </RouterLink>
        </div>

        <!-- Bar Progres XP & Ringkasan Aktivitas -->
        <div class="mt-6 rounded-xl border border-white/10 bg-charcoal/70 p-4 sm:p-5">
          <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
              <p class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Progres Gelar &amp; XP</p>
              <p v-if="Number(rankInfo.level) === 10" class="mt-1 font-display text-lg font-bold">
                <span class="sovereign-text">Lv. 10 Eternal Sovereign</span>
                <span class="font-sans text-xs font-medium text-amber-200/85">
                  · Gelar Eksklusif Pendiri AniCine
                </span>
              </p>
              <p v-else class="mt-1 font-display text-lg font-bold text-ink-heading tabular-nums">
                {{ rankInfo.xp }} XP
                <span v-if="!rankInfo.is_max_rank" class="font-sans text-xs font-normal text-ink-muted">
                  / {{ rankInfo.next_level_xp }} XP menuju
                  <strong class="text-ink-heading">Lv. {{ nextTier?.level }} {{ nextTier?.title }}</strong>
                </span>
                <span v-else class="font-sans text-xs font-normal text-amber-300">
                  · {{ user.role === 'admin' ? 'Administrator · Gelar Tertinggi Otomatis' : 'Gelar Tertinggi Tercapai!' }}
                </span>
              </p>
            </div>
            <span class="font-mono text-xs font-bold text-ink-heading tabular-nums">
              {{ rankInfo.progress_percent }}%
            </span>
          </div>

          <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-white/10">
            <div
              class="h-full rounded-full transition-all duration-700 ease-out"
              :class="activeRankMeta.barClass"
              :style="{ width: `${rankInfo.progress_percent}%` }"
            />
          </div>

          <div class="mt-4 grid grid-cols-3 gap-3 border-t border-white/10 pt-4 text-center sm:text-left">
            <div class="rounded-lg bg-white/[0.03] px-3 py-2">
              <p class="text-[11px] text-ink-muted">Ulasan Ditulis</p>
              <p class="mt-0.5 font-mono text-lg font-bold text-ink-heading tabular-nums">
                {{ reviewStats.total_reviews }}
              </p>
            </div>
            <div class="rounded-lg bg-white/[0.03] px-3 py-2">
              <p class="text-[11px] text-ink-muted">Tanda Bermanfaat</p>
              <p class="mt-0.5 font-mono text-lg font-bold text-emeraldok tabular-nums">
                {{ reviewStats.helpful_received }}
              </p>
            </div>
            <div class="rounded-lg bg-white/[0.03] px-3 py-2">
              <p class="text-[11px] text-ink-muted">Anime Selesai</p>
              <p class="mt-0.5 font-mono text-lg font-bold text-ambercine tabular-nums">
                {{ reviewStats.completed_anime }}
              </p>
            </div>
          </div>
        </div>
      </section>

      <!-- Tab Navigasi -->
      <div class="flex flex-wrap gap-2 border-b border-white/10 pb-3">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-semibold transition-colors"
          :class="
            activeTab === 'profile'
              ? 'bg-crimson text-white'
              : 'bg-charcoal-elevated text-ink-muted hover:text-ink-heading'
          "
          @click="activeTab = 'profile'"
        >
          <Camera class="h-3.5 w-3.5" :stroke-width="1.75" />
          Edit Profil &amp; Foto
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-semibold transition-colors"
          :class="
            activeTab === 'security'
              ? 'bg-crimson text-white'
              : 'bg-charcoal-elevated text-ink-muted hover:text-ink-heading'
          "
          @click="activeTab = 'security'"
        >
          <KeyRound class="h-3.5 w-3.5" :stroke-width="1.75" />
          Keamanan &amp; Kata Sandi
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-semibold transition-colors"
          :class="
            activeTab === 'ranks'
              ? 'bg-crimson text-white'
              : 'bg-charcoal-elevated text-ink-muted hover:text-ink-heading'
          "
          @click="activeTab = 'ranks'"
        >
          <Award class="h-3.5 w-3.5" :stroke-width="1.75" />
          Gelar &amp; Riwayat Ulasan ({{ myReviews.length }})
        </button>
      </div>

      <!-- TAB 1: Edit Profil & Foto -->
      <div v-if="activeTab === 'profile'" v-reveal class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <!-- Unggah / Hapus Foto Profil -->
        <section class="ticket-card p-5">
          <h2 class="font-display text-lg font-bold text-ink-heading">Foto Profil</h2>
          <p class="mt-1 text-xs text-ink-muted">
            Format JPG, PNG, atau WebP dengan ukuran maksimal <strong class="text-ink-heading">1 MB</strong>.
          </p>

          <div class="mt-5 flex flex-col items-center gap-4">
            <UserAvatar
              :username="user.username"
              :avatar-url="previewUrl || user.avatar_url || ''"
              :level="rankInfo.level"
              :rank-key="rankInfo.rank_key"
              :is-admin="Boolean(user.is_admin || user.role === 'admin')"
              size="xl"
            />

            <input
              ref="fileInputRef"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              class="hidden"
              @change="handleFileChange"
            />

            <p v-if="avatarError" class="text-center text-xs text-crimson">{{ avatarError }}</p>
            <p v-else-if="selectedFile" class="text-center text-xs text-emeraldok">
              Siap diunggah: {{ selectedFile.name }} ({{ (selectedFile.size / 1024).toFixed(0) }} KB)
            </p>

            <div class="flex w-full flex-col gap-2">
              <button
                type="button"
                v-tester-lock
                class="btn-secondary w-full !py-2 text-xs"
                @click="fileInputRef?.click()"
              >
                <Camera class="h-3.5 w-3.5" :stroke-width="1.75" />
                Pilih Foto dari Perangkat
              </button>

              <button
                v-if="selectedFile"
                type="button"
                v-tester-lock
                class="btn-primary w-full !py-2 text-xs"
                :disabled="uploadingAvatar"
                @click="uploadAvatar"
              >
                <Upload class="h-3.5 w-3.5" :stroke-width="1.75" />
                {{ uploadingAvatar ? 'Mengunggah...' : 'Simpan Foto Profil' }}
              </button>

              <button
                v-if="user.avatar_url"
                type="button"
                v-tester-lock
                class="btn-secondary w-full !py-2 text-xs text-crimson hover:bg-crimson-soft/40"
                :disabled="deletingAvatar"
                @click="deleteAvatar"
              >
                <Trash2 class="h-3.5 w-3.5" :stroke-width="1.75" />
                {{ deletingAvatar ? 'Menghapus...' : 'Hapus Foto Profil' }}
              </button>
            </div>
          </div>
        </section>

        <!-- Form Biodata & Ganti Username -->
        <section class="ticket-card p-5 lg:col-span-2">
          <h2 class="font-display text-lg font-bold text-ink-heading">Identitas &amp; Biodata</h2>
          <p class="mt-1 text-xs text-ink-muted">
            Username, bio, dan lokasi akan terlihat di halaman profil publik serta ulasanmu.
          </p>

          <form class="mt-5 space-y-4" @submit.prevent="saveProfile">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">Username *</label>
                <input
                  v-model="profileForm.username"
                  type="text"
                  required
                  minlength="3"
                  maxlength="30"
                  class="input-field"
                />
                <p v-if="profileErrors.username" class="mt-1 text-xs text-crimson">{{ profileErrors.username }}</p>
              </div>
              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">Email (Pribadi)</label>
                <input :value="user.email" type="email" disabled class="input-field cursor-not-allowed opacity-60" />
              </div>
            </div>

            <div>
              <div class="mb-1 flex items-center justify-between text-xs">
                <label class="font-semibold text-ink-muted">Bio Singkat</label>
                <span class="font-mono text-[11px] text-ink-muted tabular-nums">
                  {{ profileForm.bio.length }}/300
                </span>
              </div>
              <textarea
                v-model="profileForm.bio"
                rows="3"
                maxlength="300"
                placeholder="Ceritakan genre favorit, anime terbaik versimu, atau sapaan singkat..."
                class="input-field"
              />
              <p v-if="profileErrors.bio" class="mt-1 text-xs text-crimson">{{ profileErrors.bio }}</p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">Lokasi</label>
                <input
                  v-model="profileForm.location"
                  type="text"
                  maxlength="100"
                  placeholder="Contoh: Medan, Indonesia"
                  class="input-field"
                />
                <p v-if="profileErrors.location" class="mt-1 text-xs text-crimson">{{ profileErrors.location }}</p>
              </div>
              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">Gender</label>
                <select v-model="profileForm.gender" class="input-field">
                  <option value="">Tidak Ditampilkan</option>
                  <option value="Male">Laki-laki</option>
                  <option value="Female">Perempuan</option>
                  <option value="Non-Binary">Non-Binary</option>
                </select>
                <p v-if="profileErrors.gender" class="mt-1 text-xs text-crimson">{{ profileErrors.gender }}</p>
              </div>
              <div>
                <label class="mb-1 block text-xs font-semibold text-ink-muted">Tanggal Lahir (Pribadi)</label>
                <input v-model="profileForm.birth_date" type="date" class="input-field" />
                <p v-if="profileErrors.birth_date" class="mt-1 text-xs text-crimson">{{ profileErrors.birth_date }}</p>
              </div>
            </div>

            <div class="flex justify-end pt-2">
              <button type="submit" v-tester-lock class="btn-primary" :disabled="savingProfile">
                <Save class="h-4 w-4" :stroke-width="1.75" />
                {{ savingProfile ? 'Menyimpan...' : 'Simpan Perubahan Profil' }}
              </button>
            </div>
          </form>
        </section>
      </div>

      <!-- TAB 2: Keamanan & Ganti Kata Sandi (User & Admin) -->
      <div
        v-if="activeTab === 'security'"
        v-reveal
        class="grid grid-cols-1 items-end gap-8 md:grid-cols-12"
      >
        <section class="ticket-card p-6 md:col-span-7 lg:col-span-7">
          <div class="flex items-center gap-2.5">
            <Lock class="h-5 w-5 text-crimson" :stroke-width="1.75" />
            <div>
              <h2 class="font-display text-lg font-bold text-ink-heading">Ganti Kata Sandi</h2>
              <p class="text-xs text-ink-muted">
                Berlaku untuk akun member maupun administrator. Gunakan minimal 8 karakter yang kuat.
              </p>
            </div>
          </div>

          <form class="mt-5 space-y-4" @submit.prevent="savePassword">
            <div>
              <label class="mb-1 block text-xs font-semibold text-ink-muted">Kata Sandi Saat Ini *</label>
              <div class="relative">
                <input
                  v-model="passwordForm.current_password"
                  :type="showPasswordFields.current ? 'text' : 'password'"
                  required
                  autocomplete="current-password"
                  class="input-field !pr-11"
                />
                <button
                  type="button"
                  class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-stone-400 transition-colors hover:bg-white/10 hover:text-white"
                  :aria-label="showPasswordFields.current ? 'Sembunyikan kata sandi saat ini' : 'Lihat kata sandi saat ini'"
                  :title="showPasswordFields.current ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
                  @click="showPasswordFields.current = !showPasswordFields.current"
                >
                  <EyeOff v-if="showPasswordFields.current" class="h-4 w-4" :stroke-width="1.75" />
                  <Eye v-else class="h-4 w-4" :stroke-width="1.75" />
                </button>
              </div>
              <p v-if="passwordErrors.current_password" class="mt-1 text-xs text-crimson">
                {{ passwordErrors.current_password }}
              </p>
            </div>

            <div>
              <label class="mb-1 block text-xs font-semibold text-ink-muted">Kata Sandi Baru (Min. 8 Karakter) *</label>
              <div class="relative">
                <input
                  v-model="passwordForm.new_password"
                  :type="showPasswordFields.next ? 'text' : 'password'"
                  required
                  minlength="8"
                  autocomplete="new-password"
                  class="input-field !pr-11"
                />
                <button
                  type="button"
                  class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-stone-400 transition-colors hover:bg-white/10 hover:text-white"
                  :aria-label="showPasswordFields.next ? 'Sembunyikan kata sandi baru' : 'Lihat kata sandi baru'"
                  :title="showPasswordFields.next ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
                  @click="showPasswordFields.next = !showPasswordFields.next"
                >
                  <EyeOff v-if="showPasswordFields.next" class="h-4 w-4" :stroke-width="1.75" />
                  <Eye v-else class="h-4 w-4" :stroke-width="1.75" />
                </button>
              </div>
              <p v-if="passwordErrors.new_password" class="mt-1 text-xs text-crimson">
                {{ passwordErrors.new_password }}
              </p>
            </div>

            <div>
              <label class="mb-1 block text-xs font-semibold text-ink-muted">Konfirmasi Kata Sandi Baru *</label>
              <div class="relative">
                <input
                  v-model="passwordForm.new_password_confirm"
                  :type="showPasswordFields.confirm ? 'text' : 'password'"
                  required
                  minlength="8"
                  autocomplete="new-password"
                  class="input-field !pr-11"
                />
                <button
                  type="button"
                  class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-stone-400 transition-colors hover:bg-white/10 hover:text-white"
                  :aria-label="showPasswordFields.confirm ? 'Sembunyikan konfirmasi kata sandi' : 'Lihat konfirmasi kata sandi'"
                  :title="showPasswordFields.confirm ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
                  @click="showPasswordFields.confirm = !showPasswordFields.confirm"
                >
                  <EyeOff v-if="showPasswordFields.confirm" class="h-4 w-4" :stroke-width="1.75" />
                  <Eye v-else class="h-4 w-4" :stroke-width="1.75" />
                </button>
              </div>
              <p v-if="passwordErrors.new_password_confirm" class="mt-1 text-xs text-crimson">
                {{ passwordErrors.new_password_confirm }}
              </p>
            </div>

            <div class="flex justify-end pt-2">
              <button type="submit" v-tester-lock class="btn-primary" :disabled="savingPassword">
                <KeyRound class="h-4 w-4" :stroke-width="1.75" />
                {{ savingPassword ? 'Memperbarui...' : 'Perbarui Kata Sandi' }}
              </button>
            </div>
          </form>
        </section>

        <!-- Maskot AniCine Pose Rahasia di Samping Form Kata Sandi (dipisah dari mask-image agar mulus di Firefox) -->
        <div
          class="mascot-float pointer-events-none hidden select-none items-end justify-center md:col-span-5 md:flex lg:col-span-5"
          aria-hidden="true"
        >
          <picture>
            <source srcset="/images/mascot-secret.webp" type="image/webp" />
            <img
              src="/images/mascot-secret.png"
              alt=""
              width="245"
              height="640"
              loading="lazy"
              decoding="async"
              draggable="false"
              class="mascot-fade-mask h-[340px] w-auto object-contain lg:h-[385px]"
            />
          </picture>
        </div>
      </div>

      <!-- TAB 3: Panduan 6 Tingkatan Gelar & Riwayat Ulasan -->
      <div v-if="activeTab === 'ranks'" v-reveal class="space-y-6">
        <section class="ticket-card p-5 sm:p-6">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="font-display text-lg font-bold text-ink-heading">6 Tingkatan Gelar AniCine</h2>
              <p class="mt-0.5 text-xs text-ink-muted">
                Tingkatkan gelarmu secara otomatis melalui kontribusi komunitas yang aktif.
              </p>
            </div>
            <div class="flex flex-wrap gap-2 text-[11px]">
              <span class="rounded-full bg-white/5 px-2.5 py-1 text-ink-body">+15 XP / Ulasan (≥ 80 huruf)</span>
              <span class="rounded-full bg-white/5 px-2.5 py-1 text-ink-body">+5 XP / Tanda Bermanfaat</span>
              <span class="rounded-full bg-white/5 px-2.5 py-1 text-ink-body">+2 XP / Anime Selesai (maks. 40 XP)</span>
            </div>
          </div>

          <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div
              v-for="tier in RANK_TIERS"
              :key="tier.key"
              class="flex items-center justify-between rounded-xl border p-3.5 transition-colors"
              :class="
                rankInfo.level === tier.level
                  ? 'border-crimson/60 bg-crimson-soft/20'
                  : rankInfo.level > tier.level
                    ? 'border-emerald-500/25 bg-white/[0.02]'
                    : 'border-white/10 bg-charcoal/50 opacity-75'
              "
            >
              <div class="space-y-1.5">
                <RankBadge :level="tier.level" :rank-key="tier.key" :rank-title="tier.title" size="sm" />
                <p class="font-mono text-xs text-ink-muted tabular-nums">{{ tier.rangeLabel }}</p>
              </div>
              <span
                v-if="rankInfo.level === tier.level"
                class="inline-flex items-center gap-1 rounded-full bg-crimson/20 px-2 py-0.5 text-[10px] font-bold text-rose-300"
              >
                <Sparkles class="h-3 w-3" />
                Aktif
              </span>
              <CheckCircle2
                v-else-if="rankInfo.level > tier.level"
                class="h-4 w-4 text-emeraldok"
                :stroke-width="2"
              />
            </div>
          </div>
        </section>

        <!-- Riwayat Ulasan Saya -->
        <section class="ticket-card p-5 sm:p-6">
          <div class="flex items-center gap-2">
            <MessageSquare class="h-4 w-4 text-crimson" :stroke-width="1.75" />
            <h2 class="font-display text-lg font-bold text-ink-heading">Riwayat Ulasan Saya</h2>
          </div>

          <div
            v-if="myReviews.length === 0"
            class="mt-4 rounded-xl border border-dashed border-white/15 bg-subtle/40 p-8 text-center text-sm text-ink-muted"
          >
            Anda belum menulis ulasan anime. Buka halaman anime favoritmu dan bagikan pendapat untuk mulai meraih XP!
          </div>

          <div v-else class="mt-4 divide-y divide-white/10">
            <article
              v-for="rev in myReviews"
              :key="rev.review_id"
              class="flex flex-col gap-3 py-4 first:pt-2 last:pb-0 sm:flex-row"
            >
              <RouterLink :to="`/anime/${rev.anime_id}`" class="shrink-0">
                <img
                  :src="rev.anime_image_url || POSTER_FALLBACK_SVG"
                  :alt="rev.anime_title"
                  class="h-24 w-16 rounded-lg object-cover ring-1 ring-white/10"
                  @error="onPosterError"
                />
              </RouterLink>
              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <RouterLink
                    :to="`/anime/${rev.anime_id}`"
                    class="font-display text-base font-bold text-ink-heading hover:text-crimson"
                  >
                    {{ rev.anime_title }}
                  </RouterLink>
                  <div class="flex items-center gap-2 text-xs tabular-nums">
                    <span class="inline-flex items-center gap-1 rounded-md bg-ambercine-soft px-2 py-0.5 font-mono font-bold text-ambercine">
                      <Star class="h-3 w-3 fill-ambercine" />
                      {{ rev.rating }}/10
                    </span>
                    <span class="inline-flex items-center gap-1 text-ink-muted">
                      <ThumbsUp class="h-3 w-3 text-emeraldok" />
                      {{ rev.helpful_count || 0 }}
                    </span>
                  </div>
                </div>
                <p class="mt-1 text-sm font-semibold text-stone-200">{{ rev.title }}</p>
                <p class="mt-1 line-clamp-3 whitespace-pre-line text-xs leading-relaxed text-ink-body">
                  {{ rev.body }}
                </p>
                <p class="mt-1.5 text-[11px] text-ink-muted tabular-nums">
                  Diperbarui {{ formatDateTimeId(rev.updated_at || rev.created_at) }}
                </p>
              </div>
            </article>
          </div>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped>
.mascot-fade-mask {
  -webkit-mask-image: linear-gradient(to bottom, black 82%, transparent 100%);
  mask-image: linear-gradient(to bottom, black 82%, transparent 100%);
}
</style>
