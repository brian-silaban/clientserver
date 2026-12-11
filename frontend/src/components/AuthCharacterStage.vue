<script setup>
defineProps({
  /** Lebar maksimal kartu form tengah (contoh: max-w-md untuk Login, max-w-lg untuk Register) */
  cardWidthClass: {
    type: String,
    default: 'max-w-md',
  },
});
</script>

<template>
  <section class="relative flex min-h-[calc(100vh-10.5rem)] items-center justify-center overflow-hidden px-4 py-14 sm:px-6">
    <!-- Latar Belakang Atmosferik Redup Ber-Vignette Halus -->
    <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
      <img
        src="/images/hero-anime-bg.jpg"
        alt=""
        class="h-full w-full scale-105 object-cover object-center opacity-25 blur-[2px]"
      />
      <div
        class="absolute inset-0 bg-[radial-gradient(ellipse_68%_65%_at_50%_48%,rgba(18,19,22,0.55)_0%,rgba(18,19,22,0.92)_100%)]"
      />
      <div
        class="absolute inset-0 bg-gradient-to-b from-charcoal/80 via-transparent to-charcoal"
      />
      <!-- Pendar Halus Crimson di Belakang Kartu -->
      <div
        class="absolute left-1/2 top-1/2 h-[380px] w-[520px] -translate-x-1/2 -translate-y-1/2 rounded-full bg-crimson/10 blur-3xl"
      />
    </div>

    <!-- Panggung Utama: Karakter Kiri + Kartu Form Tengah + Karakter Kanan -->
    <div class="relative mx-auto w-full" :class="cardWidthClass">
      <!-- Karakter Anime Kiri (Gaya Cel-Anime Klasik, Mengapit Tepi Kiri Kartu Tanpa Terpotong) -->
      <div
        class="pointer-events-none absolute -left-[235px] bottom-0 z-0 hidden select-none lg:block xl:-left-[270px]"
        aria-hidden="true"
      >
        <img
          src="/images/auth-char-left.png"
          alt=""
          draggable="false"
          class="auth-char-mask h-[330px] w-auto object-contain drop-shadow-[0_14px_28px_rgba(0,0,0,0.75)] xl:h-[375px]"
        />
      </div>

      <!-- Karakter Anime Kanan (Gaya Cel-Anime Klasik, Mengapit Tepi Kanan Kartu Tanpa Terpotong) -->
      <div
        class="pointer-events-none absolute -right-[215px] bottom-0 z-0 hidden select-none lg:block xl:-right-[245px]"
        aria-hidden="true"
      >
        <img
          src="/images/auth-char-right.png"
          alt=""
          draggable="false"
          class="auth-char-mask h-[330px] w-auto object-contain drop-shadow-[0_14px_28px_rgba(0,0,0,0.75)] xl:h-[375px]"
        />
      </div>

      <!-- Kartu Form Tengah (Frosted Dark Glass) -->
      <div
        class="relative z-10 rounded-2xl border border-white/15 bg-charcoal-elevated/90 p-6 shadow-[0_24px_64px_rgba(0,0,0,0.72)] backdrop-blur-xl sm:p-8"
      >
        <slot />
      </div>
    </div>
  </section>
</template>

<style scoped>
.auth-char-mask {
  -webkit-mask-image: linear-gradient(to bottom, black 82%, transparent 100%);
  mask-image: linear-gradient(to bottom, black 82%, transparent 100%);
}
</style>
