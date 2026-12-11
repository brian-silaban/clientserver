<script setup>
defineProps({
  /** Menyesuaikan tinggi karakter saat navbar berubah menjadi kapsul mengambang */
  isScrolled: {
    type: Boolean,
    default: false,
  },
});
</script>

<template>
  <div
    class="chibi-track pointer-events-none relative mx-3 hidden h-full flex-1 select-none items-end overflow-hidden lg:flex"
    aria-hidden="true"
  >
    <!-- Pasangan Karakter Chibi yang Berlari Kejar-kejaran -->
    <div class="chibi-parade absolute bottom-1 left-0 flex items-end gap-5">
      <!-- Pengejar: Chibi Titan Mungil -->
      <div class="relative flex items-end">
        <!-- Kepulan Debu Kaki Kecil -->
        <span class="dust-puff dust-puff-1" />
        <span class="dust-puff dust-puff-2" />
        <img
          src="/images/chibi-titan.png"
          alt=""
          draggable="false"
          class="titan-bob w-auto object-contain drop-shadow-[0_3px_6px_rgba(0,0,0,0.65)] transition-all duration-300"
          :class="isScrolled ? 'h-9' : 'h-11'"
        />
      </div>

      <!-- Pelari: Chibi Penggemar Anime Membawa Popcorn -->
      <div class="relative flex items-end">
        <span class="dust-puff dust-puff-3" />
        <img
          src="/images/chibi-runner.png"
          alt=""
          draggable="false"
          class="runner-bob w-auto object-contain drop-shadow-[0_3px_6px_rgba(0,0,0,0.65)] transition-all duration-300"
          :class="isScrolled ? 'h-9' : 'h-11'"
        />
      </div>
    </div>
  </div>
</template>

<style scoped>
.chibi-track {
  container-type: inline-size;
  -webkit-mask-image: linear-gradient(
    to right,
    transparent 0%,
    black 10%,
    black 90%,
    transparent 100%
  );
  mask-image: linear-gradient(
    to right,
    transparent 0%,
    black 10%,
    black 90%,
    transparent 100%
  );
}

.chibi-parade {
  will-change: transform;
  animation: chibi-chase-across 11s linear infinite;
}

.runner-bob {
  transform-origin: bottom center;
  animation: runner-stride 0.42s ease-in-out infinite;
}

.titan-bob {
  transform-origin: bottom center;
  animation: titan-stomp 0.52s ease-in-out infinite;
}

.dust-puff {
  position: absolute;
  bottom: 2px;
  border-radius: 9999px;
  background: rgba(255, 255, 255, 0.28);
  pointer-events: none;
}

.dust-puff-1 {
  left: -6px;
  width: 5px;
  height: 5px;
  animation: dust-fade 0.52s ease-out infinite;
}

.dust-puff-2 {
  left: -12px;
  bottom: 5px;
  width: 4px;
  height: 4px;
  animation: dust-fade 0.52s ease-out 0.18s infinite;
}

.dust-puff-3 {
  left: -5px;
  width: 4px;
  height: 4px;
  animation: dust-fade 0.42s ease-out 0.1s infinite;
}

@keyframes chibi-chase-across {
  0% {
    transform: translateX(-140px);
  }
  100% {
    transform: translateX(calc(100cqw + 40px));
  }
}

@keyframes runner-stride {
  0%,
  100% {
    transform: translateY(0) rotate(2deg);
  }
  50% {
    transform: translateY(-4px) rotate(6deg);
  }
}

@keyframes titan-stomp {
  0%,
  100% {
    transform: translateY(0) rotate(1deg) scaleY(0.97);
  }
  50% {
    transform: translateY(-3px) rotate(5deg) scaleY(1.03);
  }
}

@keyframes dust-fade {
  0% {
    opacity: 0.75;
    transform: translate(0, 0) scale(0.7);
  }
  100% {
    opacity: 0;
    transform: translate(-10px, -6px) scale(1.4);
  }
}

@media (prefers-reduced-motion: reduce) {
  .chibi-parade,
  .runner-bob,
  .titan-bob,
  .dust-puff {
    animation: none !important;
  }

  .chibi-parade {
    left: 50%;
    transform: translateX(-50%);
  }
}
</style>
