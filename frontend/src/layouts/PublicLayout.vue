<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import {
  Home,
  Compass,
  Clapperboard,
  Music,
  Bookmark,
  ChevronDown,
  Search,
  User,
  Settings,
  ShieldCheck,
  LogOut,
  LogIn,
  UserPlus,
  Menu,
  X,
} from 'lucide-vue-next';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { useConfirmStore } from '@/stores/confirm';
import UserAvatar from '@/components/UserAvatar.vue';
import RankBadge from '@/components/RankBadge.vue';
import NavbarChibiChase from '@/components/NavbarChibiChase.vue';
import SantaHat from '@/components/seasonal/SantaHat.vue';
import SeasonalSnowfall from '@/components/seasonal/SeasonalSnowfall.vue';
import NavbarFestiveLights from '@/components/seasonal/NavbarFestiveLights.vue';
import { isChristmasSeason } from '@/utils/seasonal';

const auth = useAuthStore();
const toast = useToastStore();
const confirmDialog = useConfirmStore();
const route = useRoute();
const router = useRouter();
const isFestive = isChristmasSeason();

const isScrolled = ref(false);
const mobileMenuOpen = ref(false);
const accountMenuOpen = ref(false);
const searchOpen = ref(false);
const quickSearch = ref('');
const searchInputRef = ref(null);
const navHeaderRef = ref(null);

const isHomeActive = computed(() => route.name === 'home');
const isCatalogActive = computed(() => route.name === 'anime-catalog' || route.name === 'anime-detail');
const isCinemaActive = computed(() => route.name === 'cinema-schedule');
const isSoundtrackActive = computed(() => route.name === 'soundtrack-catalog');

function handleScroll() {
  isScrolled.value = window.scrollY >= 24;
}

function closeDropdowns() {
  accountMenuOpen.value = false;
}

function handleOutsideClick(event) {
  if (navHeaderRef.value && !navHeaderRef.value.contains(event.target)) {
    closeDropdowns();
  }
}

function handleKeydown(event) {
  if (event.key === 'Escape') {
    searchOpen.value = false;
    closeDropdowns();
  }
}

async function openSearchModal() {
  closeDropdowns();
  mobileMenuOpen.value = false;
  searchOpen.value = true;
  await nextTick();
  searchInputRef.value?.focus();
}

function submitQuickSearch() {
  const q = quickSearch.value.trim();
  searchOpen.value = false;
  quickSearch.value = '';
  router.push({ name: 'anime-catalog', query: q ? { q } : {} });
}

async function handleLogout() {
  closeDropdowns();
  mobileMenuOpen.value = false;

  const confirmed = await confirmDialog.ask({
    title: 'Keluar dari Akun?',
    message: 'Apakah Anda yakin ingin keluar dari akun AniCine sekarang?',
    confirmText: 'Ya, Keluar',
    cancelText: 'Batal',
    variant: 'danger',
  });

  if (!confirmed) return;

  auth.logout();
  toast.info('Anda telah keluar dari akun AniCine.');
  router.push({ name: 'home' });
}

onMounted(() => {
  handleScroll();
  window.addEventListener('scroll', handleScroll, { passive: true });
  document.addEventListener('mousedown', handleOutsideClick);
  document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', handleScroll);
  document.removeEventListener('mousedown', handleOutsideClick);
  document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <div class="flex min-h-screen flex-col bg-charcoal text-ink-body">
    <SeasonalSnowfall v-if="isFestive" />

    <!-- Navigasi Mengambang Ringan (Tanpa backdrop-blur-xl berat agar scroll 60fps halus) -->
    <header
      ref="navHeaderRef"
      class="sticky top-0 z-40 transition-[padding] duration-200"
      :class="isScrolled ? 'px-3 pt-2.5 sm:px-6' : 'px-0 pt-0'"
    >
      <div
        class="relative mx-auto transition-[max-width,border-radius,box-shadow,background-color] duration-200"
        :class="
          isScrolled
            ? 'max-w-6xl rounded-full border border-white/15 bg-charcoal/95 px-4 shadow-xl shadow-black/40 backdrop-blur-sm sm:px-6'
            : 'max-w-full border-b border-white/10 bg-charcoal/95 px-4 sm:px-6 lg:px-8'
        "
      >
        <NavbarFestiveLights v-if="isFestive && !isScrolled" />
        <div
          class="mx-auto flex items-center justify-between gap-4 transition-[height] duration-200"
          :class="isScrolled ? 'h-14' : 'h-16 max-w-7xl'"
        >
          <!-- Kiri: Brand + Menu Utama Langsung (Tanpa Dropdown Lainnya) -->
          <div class="flex items-center gap-5 lg:gap-7">
            <RouterLink
              to="/"
              class="flex items-baseline gap-1 focus-visible:outline-none"
              @click="closeDropdowns"
            >
              <span class="font-display text-2xl font-bold tracking-tight leading-none">
                <span class="relative inline-block text-crimson"
                  >A<SantaHat
                    v-if="isFestive"
                    class="pointer-events-none absolute -left-1.5 -top-3 h-4 w-5 -rotate-[18deg]"
                  />ni</span
                ><span class="text-white">Cine</span>
              </span>
            </RouterLink>

            <!-- Navigasi Desktop -->
            <nav class="hidden items-center gap-1 md:flex" aria-label="Navigasi utama">
              <RouterLink
                to="/"
                class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition-colors"
                :class="
                  isHomeActive
                    ? 'bg-crimson/20 text-rose-400 font-semibold'
                    : 'text-stone-200 hover:bg-white/10 hover:text-white'
                "
                @click="closeDropdowns"
              >
                <Home class="h-4 w-4" :stroke-width="1.75" />
                Beranda
              </RouterLink>

              <RouterLink
                to="/anime"
                class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition-colors"
                :class="
                  isCatalogActive
                    ? 'bg-crimson/20 text-rose-400 font-semibold'
                    : 'text-stone-200 hover:bg-white/10 hover:text-white'
                "
                @click="closeDropdowns"
              >
                <Compass class="h-4 w-4" :stroke-width="1.75" />
                Anime
              </RouterLink>

              <RouterLink
                to="/bioskop"
                class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition-colors"
                :class="
                  isCinemaActive
                    ? 'bg-crimson/20 text-rose-400 font-semibold'
                    : 'text-stone-200 hover:bg-white/10 hover:text-white'
                "
                @click="closeDropdowns"
              >
                <Clapperboard class="h-4 w-4" :stroke-width="1.75" />
                Bioskop
              </RouterLink>

              <RouterLink
                to="/soundtrack"
                class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition-colors"
                :class="
                  isSoundtrackActive
                    ? 'bg-crimson/20 text-rose-400 font-semibold'
                    : 'text-stone-200 hover:bg-white/10 hover:text-white'
                "
                @click="closeDropdowns"
              >
                <Music class="h-4 w-4" :stroke-width="1.75" />
                Soundtrack
              </RouterLink>
            </nav>
          </div>

          <!-- Tengah: Animasi Karakter Chibi Lari Kejar-kejaran di Ruang Kosong Navbar -->
          <NavbarChibiChase :is-scrolled="isScrolled" :festive="isFestive" />

          <!-- Kanan: Ikon Pencarian + Kapsul Dropdown Akun -->
          <div class="hidden items-center gap-2.5 md:flex">
            <button
              type="button"
              class="inline-flex h-9 w-9 items-center justify-center rounded-full text-stone-200 transition-colors hover:bg-white/10 hover:text-white"
              aria-label="Cari anime"
              title="Cari anime"
              @click="openSearchModal"
            >
              <Search class="h-4 w-4" :stroke-width="1.85" />
            </button>

            <div class="relative">
              <button
                type="button"
                class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 py-1.5 pl-2 pr-3 text-sm font-medium text-stone-100 transition-colors hover:border-white/25 hover:bg-white/10"
                @click="accountMenuOpen = !accountMenuOpen"
              >
                <UserAvatar
                  v-if="auth.isAuthenticated"
                  :username="auth.displayName"
                  :avatar-url="auth.user?.avatar_url || ''"
                  :level="auth.user?.level || 1"
                  :rank-key="auth.user?.rank_key || ''"
                  :is-admin="auth.isAdmin"
                  size="xs"
                />
                <span v-else class="flex h-6 w-6 items-center justify-center rounded-full bg-white/10 text-stone-200">
                  <User class="h-3.5 w-3.5" :stroke-width="1.85" />
                </span>
                <span class="max-w-[120px] truncate">
                  {{ auth.isAuthenticated ? auth.displayName : 'Akun' }}
                </span>
                <ChevronDown
                  class="h-3.5 w-3.5 text-stone-400 transition-transform"
                  :class="{ 'rotate-180': accountMenuOpen }"
                  :stroke-width="1.75"
                />
              </button>

              <!-- Menu Akun -->
              <Transition name="dropdown-fade">
                <div
                  v-if="accountMenuOpen"
                  class="absolute right-0 mt-2.5 w-60 overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated p-1.5 text-sm text-stone-200 shadow-2xl"
                >
                  <template v-if="auth.isAuthenticated">
                    <div class="border-b border-white/10 px-3 py-2.5 text-xs">
                      <div class="flex items-center justify-between gap-2">
                        <p class="truncate font-semibold text-white">{{ auth.displayName }}</p>
                      </div>
                      <p class="mt-0.5 truncate text-[11px] text-stone-400">{{ auth.user?.email }}</p>
                      <div class="mt-2">
                        <RankBadge
                          :level="auth.user?.level || 1"
                          :rank-key="auth.user?.rank_key || ''"
                          :rank-title="auth.user?.rank_title || ''"
                          :is-admin="auth.isAdmin"
                          size="xs"
                        />
                      </div>
                    </div>
                    <RouterLink
                      to="/profil"
                      class="mt-1 flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-white/10 hover:text-white"
                      @click="closeDropdowns"
                    >
                      <Settings class="h-4 w-4 text-sky-400" :stroke-width="1.75" />
                      Profil &amp; Pengaturan
                    </RouterLink>
                    <RouterLink
                      to="/watchlist"
                      class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-white/10 hover:text-white"
                      @click="closeDropdowns"
                    >
                      <Bookmark class="h-4 w-4 text-amber-400" :stroke-width="1.75" />
                      Watchlist Saya
                    </RouterLink>
                    <RouterLink
                      v-if="auth.isAdmin"
                      to="/admin"
                      class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-rose-300 hover:bg-white/10 hover:text-rose-200"
                      @click="closeDropdowns"
                    >
                      <ShieldCheck class="h-4 w-4 text-crimson" :stroke-width="1.75" />
                      Panel Admin
                    </RouterLink>
                    <button
                      type="button"
                      class="mt-1 flex w-full items-center gap-2.5 rounded-xl border-t border-white/10 px-3 py-2 text-left text-rose-300 hover:bg-white/10"
                      @click="handleLogout"
                    >
                      <LogOut class="h-4 w-4" :stroke-width="1.75" />
                      Keluar
                    </button>
                  </template>
                  <template v-else>
                    <RouterLink
                      to="/login"
                      class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-white/10 hover:text-white"
                      @click="closeDropdowns"
                    >
                      <LogIn class="h-4 w-4 text-crimson" :stroke-width="1.75" />
                      Masuk Akun
                    </RouterLink>
                    <RouterLink
                      to="/register"
                      class="flex items-center gap-2.5 rounded-xl px-3 py-2 hover:bg-white/10 hover:text-white"
                      @click="closeDropdowns"
                    >
                      <UserPlus class="h-4 w-4 text-amber-400" :stroke-width="1.75" />
                      Daftar Akun Baru
                    </RouterLink>
                  </template>
                </div>
              </Transition>
            </div>
          </div>

          <!-- Aksi Mobile -->
          <div class="flex items-center gap-1.5 md:hidden">
            <button
              type="button"
              class="inline-flex h-9 w-9 items-center justify-center rounded-full text-stone-200 hover:bg-white/10"
              aria-label="Cari anime"
              @click="openSearchModal"
            >
              <Search class="h-4 w-4" :stroke-width="1.85" />
            </button>
            <button
              type="button"
              class="inline-flex items-center justify-center rounded-full border border-white/15 p-2 text-stone-100 hover:bg-white/10"
              :aria-label="mobileMenuOpen ? 'Tutup menu' : 'Buka menu'"
              @click="mobileMenuOpen = !mobileMenuOpen"
            >
              <X v-if="mobileMenuOpen" class="h-4 w-4" :stroke-width="1.75" />
              <Menu v-else class="h-4 w-4" :stroke-width="1.75" />
            </button>
          </div>
        </div>
      </div>

      <!-- Drawer Mobile -->
      <div
        v-if="mobileMenuOpen"
        class="mx-auto mt-2 max-w-6xl overflow-hidden rounded-2xl border border-white/10 bg-charcoal-elevated p-3 text-stone-200 shadow-2xl md:hidden"
      >
        <div class="flex flex-col gap-1">
          <RouterLink
            to="/"
            class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-white/10"
            @click="mobileMenuOpen = false"
          >
            <Home class="h-4 w-4 text-crimson" :stroke-width="1.75" />
            Beranda
          </RouterLink>
          <RouterLink
            to="/anime"
            class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-white/10"
            @click="mobileMenuOpen = false"
          >
            <Compass class="h-4 w-4 text-stone-400" :stroke-width="1.75" />
            Daftar Anime
          </RouterLink>
          <RouterLink
            to="/bioskop"
            class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-white/10"
            @click="mobileMenuOpen = false"
          >
            <Clapperboard class="h-4 w-4 text-stone-400" :stroke-width="1.75" />
            Bioskop Medan
          </RouterLink>
          <RouterLink
            to="/soundtrack"
            class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-white/10"
            @click="mobileMenuOpen = false"
          >
            <Music class="h-4 w-4 text-stone-400" :stroke-width="1.75" />
            Soundtrack Anime
          </RouterLink>

          <div class="mt-2 border-t border-white/10 pt-2">
            <template v-if="auth.isAuthenticated">
              <RouterLink
                to="/profil"
                class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-medium text-stone-200 hover:bg-white/10"
                @click="mobileMenuOpen = false"
              >
                <Settings class="h-4 w-4 text-sky-400" :stroke-width="1.75" />
                Profil &amp; Pengaturan
              </RouterLink>
              <RouterLink
                to="/watchlist"
                class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-medium text-stone-200 hover:bg-white/10"
                @click="mobileMenuOpen = false"
              >
                <Bookmark class="h-4 w-4 text-amber-400" :stroke-width="1.75" />
                Watchlist Saya
              </RouterLink>
              <RouterLink
                v-if="auth.isAdmin"
                to="/admin"
                class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-semibold text-rose-300 hover:bg-white/10"
                @click="mobileMenuOpen = false"
              >
                <ShieldCheck class="h-4 w-4 text-crimson" :stroke-width="1.75" />
                Panel Admin
              </RouterLink>
              <button
                type="button"
                class="mt-1 flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-sm font-semibold text-rose-300 hover:bg-white/10"
                @click="handleLogout"
              >
                <LogOut class="h-4 w-4" :stroke-width="1.75" />
                Keluar ({{ auth.displayName }})
              </button>
            </template>
            <div v-else class="grid grid-cols-2 gap-2 pt-1">
              <RouterLink
                to="/login"
                class="btn-ghost-dark text-center text-xs"
                @click="mobileMenuOpen = false"
              >
                Masuk
              </RouterLink>
              <RouterLink
                to="/register"
                class="btn-primary text-center text-xs"
                @click="mobileMenuOpen = false"
              >
                Daftar Akun
              </RouterLink>
            </div>
          </div>
        </div>
      </div>
    </header>

    <!-- Modal Pencarian Cepat dari Navbar -->
    <Transition name="modal-fade">
      <div
        v-if="searchOpen"
        class="fixed inset-0 z-50 flex items-start justify-center bg-black/70 px-4 pt-24 backdrop-blur-sm"
        @click.self="searchOpen = false"
      >
        <div class="w-full max-w-xl overflow-hidden rounded-2xl border border-white/15 bg-charcoal-elevated p-4 shadow-2xl">
          <form class="flex items-center gap-2.5" @submit.prevent="submitQuickSearch">
            <Search class="h-5 w-5 shrink-0 text-stone-400" :stroke-width="1.75" />
            <input
              ref="searchInputRef"
              v-model="quickSearch"
              type="text"
              placeholder="Cari judul anime (contoh: Kimi no Na wa, Naruto, Fullmetal)..."
              class="w-full bg-transparent py-2 text-sm text-white placeholder:text-stone-400 focus:outline-none"
            />
            <button type="submit" class="btn-primary shrink-0 !px-4 !py-2 text-xs">
              Cari
            </button>
            <button
              type="button"
              class="rounded-lg p-1.5 text-stone-400 hover:bg-white/10 hover:text-white"
              aria-label="Tutup pencarian"
              @click="searchOpen = false"
            >
              <X class="h-4 w-4" :stroke-width="1.75" />
            </button>
          </form>
        </div>
      </div>
    </Transition>

    <!-- Konten Utama dengan Transisi Halaman Halus -->
    <main class="flex-1 bg-charcoal">
      <RouterView v-slot="{ Component, route: currentRoute }">
        <Transition name="page-fade" mode="out-in">
          <component :is="Component" :key="currentRoute.path" />
        </Transition>
      </RouterView>
    </main>

    <!-- Footer Editorial Gelap -->
    <footer class="border-t border-white/10 bg-charcoal">
      <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 text-xs text-ink-muted sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
        <div>
          <span class="font-display text-sm font-bold text-white">
            <span class="text-crimson">Ani</span>Cine
          </span>
          <span class="ml-2">Daftar Anime, Ulasan Komunitas &amp; Panduan Bioskop Medan.</span>
        </div>
        <div class="flex flex-wrap items-center gap-4">
          <RouterLink to="/anime" class="hover:text-rose-400">Daftar Anime</RouterLink>
          <RouterLink to="/bioskop" class="hover:text-rose-400">Tayang di Medan</RouterLink>
          <RouterLink to="/soundtrack" class="hover:text-rose-400">Soundtrack Anime</RouterLink>
          <RouterLink to="/about" class="hover:text-rose-400">Tentang</RouterLink>
          <span class="text-[11px] text-stone-500">&copy; 2026 AniCine &middot; Medan</span>
        </div>
      </div>
    </footer>
  </div>
</template>
