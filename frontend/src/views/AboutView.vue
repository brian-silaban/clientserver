<script setup>
import {
  MapPin,
  GraduationCap,
  Mail,
  ExternalLink,
} from 'lucide-vue-next';

const highlights = [
  {
    no: '01',
    title: 'Daftar Anime Lengkap & Indeks A–Z',
    desc: 'Telusuri ribuan judul anime berdasarkan abjad A–Z, genre, tipe penayangan, tahun rilis, dan peringkat lengkap dengan sinopsis Bahasa Indonesia, karakter, dan trailer resmi.',
  },
  {
    no: '02',
    title: 'Soundtrack & Lagu Tema Anime (OST)',
    desc: 'Temukan daftar lagu pembuka (Opening), penutup (Ending), insert song, hingga BGM anime lengkap dengan kredit artis, komposer, dan kemunculan adegannya.',
  },
  {
    no: '03',
    title: 'Ulasan Komunitas, Watchlist & Sistem Gelar',
    desc: 'Catat progres tontonan pribadi, tulis ulasan skala 1–10 lengkap dengan penanda spoiler, dan kumpulkan XP dari aktivitas Anda untuk naik gelar.',
  },
  {
    no: '04',
    title: 'Panduan Tonton Legal',
    desc: 'Temukan tautan langsung menuju platform streaming anime resmi seperti Crunchyroll, Netflix, Muse Indonesia, Bstation, dan iQIYI.',
  },
  {
    no: '05',
    title: 'Jadwal Bioskop Medan',
    desc: 'Pantau khusus film anime yang sedang atau akan tayang di bioskop Kota Medan lengkap dengan lokasi, studio, dan jam tayangnya.',
  },
];

const developer = {
  initials: 'BS',
  name: 'Brian Decon Christoffel Silaban',
  role: 'Pengembang AniCine',
  institution: 'D-4 Teknologi Rekayasa Perangkat Lunak · Politeknik Negeri Medan',
  location: 'Medan, Sumatera Utara',
  bio: 'Mahasiswa rekayasa perangkat lunak yang berfokus pada pengembangan aplikasi web yang rapi, cepat, dan mudah digunakan. AniCine dibangun sebagai wadah informasi anime yang terintegrasi dengan jadwal penayangan layar lebar di Kota Medan.',
  email: 'christoffelsilaban2386@gmail.com',
  githubUrl: 'https://github.com/brian-silaban',
  githubHandle: 'github.com/brian-silaban',
};
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
    <!-- Pengantar Editorial + Maskot Menyambut -->
    <header class="relative grid grid-cols-1 items-end gap-6 border-b border-white/10 pb-8 md:grid-cols-12 md:gap-8">
      <div class="md:col-span-8">
        <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
          Tentang AniCine
        </p>
        <h1 class="mt-2 font-display text-3xl font-bold leading-tight text-ink-heading sm:text-4xl">
          Daftar Anime, Soundtrack, Ulasan Komunitas, dan Panduan Layar Lebar Medan.
        </h1>
        <p class="mt-4 max-w-2xl text-sm leading-relaxed text-ink-body sm:text-base">
          <strong>AniCine</strong> hadir untuk memudahkan penikmat anime menemukan informasi judul favorit, menelusuri daftar soundtrack (OST), mencatat progres tontonan pribadi, membaca ulasan dari sesama penonton, serta mengetahui tempat menonton secara legal – baik di platform streaming resmi maupun di bioskop Kota Medan.
        </p>
      </div>

      <!-- Maskot Resmi AniCine Pose Menyambut (animasi terpisah dari mask-image agar mulus di Firefox & Chrome) -->
      <div
        class="pointer-events-none relative flex select-none items-end justify-center md:col-span-4 md:justify-end"
        aria-hidden="true"
      >
        <div class="absolute bottom-4 h-36 w-36 rounded-full bg-crimson/15 blur-2xl" />
        <div class="mascot-float relative">
          <picture>
            <source srcset="/images/mascot-welcome.webp" type="image/webp" />
            <img
              src="/images/mascot-welcome.png"
              alt=""
              width="354"
              height="640"
              decoding="async"
              draggable="false"
              class="about-mascot-mask h-56 w-auto object-contain sm:h-64 md:h-[285px]"
            />
          </picture>
        </div>
      </div>
    </header>

    <!-- Daftar Fitur Ringkas (Editorial List) -->
    <section v-reveal="80" class="py-10">
      <h2 class="font-display text-xl font-bold text-ink-heading">
        Yang Tersedia di AniCine
      </h2>
      <ol class="mt-5 divide-y divide-white/10 border-y border-white/10">
        <li
          v-for="item in highlights"
          :key="item.no"
          class="flex flex-col gap-1.5 py-4 sm:flex-row sm:items-baseline sm:gap-6"
        >
          <span class="font-mono text-xs font-semibold text-crimson tabular-nums sm:w-8 sm:shrink-0">
            {{ item.no }}
          </span>
          <div class="min-w-0 flex-1">
            <h3 class="text-sm font-bold text-ink-heading">{{ item.title }}</h3>
            <p class="mt-1 text-sm leading-relaxed text-ink-muted">{{ item.desc }}</p>
          </div>
        </li>
      </ol>
    </section>

    <!-- Profil Developer -->
    <section v-reveal="120" class="pb-10">
      <p class="font-mono text-xs font-semibold uppercase tracking-wider text-crimson">
        Profil Pengembang
      </p>
      <div class="ticket-card mt-3 p-6 sm:p-7">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
          <div
            class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-charcoal font-display text-xl font-bold text-white shadow-sm"
            aria-hidden="true"
          >
            {{ developer.initials }}
          </div>

          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <h2 class="font-display text-xl font-bold text-ink-heading">
                {{ developer.name }}
              </h2>
              <span class="rounded-md bg-crimson-soft px-2.5 py-0.5 text-xs font-semibold text-crimson">
                {{ developer.role }}
              </span>
            </div>

            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-muted">
              <span class="inline-flex items-center gap-1.5">
                <GraduationCap class="h-3.5 w-3.5 text-ink-slate" :stroke-width="1.75" />
                {{ developer.institution }}
              </span>
              <span class="inline-flex items-center gap-1.5">
                <MapPin class="h-3.5 w-3.5 text-crimson" :stroke-width="1.75" />
                {{ developer.location }}
              </span>
            </div>

            <p class="mt-3.5 text-sm leading-relaxed text-ink-body">
              {{ developer.bio }}
            </p>

            <div class="mt-4 flex flex-wrap items-center gap-3 pt-1">
              <a
                :href="`mailto:${developer.email}`"
                class="btn-secondary !px-3.5 !py-2 text-xs"
              >
                <Mail class="h-3.5 w-3.5 text-crimson" :stroke-width="1.75" />
                {{ developer.email }}
              </a>
              <a
                :href="developer.githubUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="btn-secondary !px-3.5 !py-2 text-xs"
              >
                {{ developer.githubHandle }}
                <ExternalLink class="h-3.5 w-3.5 text-ink-muted" :stroke-width="1.75" />
              </a>
            </div>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.about-mascot-mask {
  -webkit-mask-image: linear-gradient(to bottom, black 82%, transparent 100%);
  mask-image: linear-gradient(to bottom, black 82%, transparent 100%);
}
</style>
