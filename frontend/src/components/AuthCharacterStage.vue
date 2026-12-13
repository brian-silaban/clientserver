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
      <picture>
        <source srcset="/images/hero-anime-bg.webp" type="image/webp" />
        <img
          src="/images/hero-anime-bg.jpg"
          alt=""
          width="1344"
          height="756"
          decoding="async"
          class="h-full w-full scale-105 object-cover object-center opacity-25 blur-[2px]"
        />
      </picture>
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

    <!-- Panggung Utama: Maskot AniCine Kiri + Kartu Form Tengah -->
    <div class="relative mx-auto w-full" :class="cardWidthClass">
      <!-- Maskot Resmi AniCine di Sisi Kiri (Animasi dipisah dari mask-image agar 60fps mulus di Firefox) -->
      <div
        class="mascot-float pointer-events-none absolute -left-[250px] bottom-0 z-0 hidden select-none lg:block xl:-left-[290px]"
        aria-hidden="true"
      >
        <picture>
          <source srcset="/images/auth-mascot.webp" type="image/webp" />
          <img
            src="/images/auth-mascot.png"
            alt=""
            width="418"
            height="640"
            decoding="async"
            draggable="false"
            class="auth-char-mask h-[360px] w-auto object-contain xl:h-[410px]"
          />
        </picture>
      </div>

      <!-- Kartu Form Tengah -->
      <div
        class="snow-cap-card relative z-10 rounded-2xl border border-white/15 bg-charcoal-elevated/95 p-6 shadow-[0_24px_64px_rgba(0,0,0,0.68)] backdrop-blur-sm sm:p-8"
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
