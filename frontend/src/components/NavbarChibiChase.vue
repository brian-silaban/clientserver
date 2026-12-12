<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';
import SantaHat from '@/components/seasonal/SantaHat.vue';

defineProps({
  /** Menyesuaikan tinggi karakter saat navbar berubah menjadi kapsul mengambang */
  isScrolled: {
    type: Boolean,
    default: false,
  },
  /** Menampilkan topi Santa pada kedua karakter chibi saat musim Natal */
  festive: {
    type: Boolean,
    default: false,
  },
});

const isTabHidden = ref(false);

function handleVisibilityChange() {
  isTabHidden.value = document.hidden;
}

onMounted(() => {
  handleVisibilityChange();
  document.addEventListener('visibilitychange', handleVisibilityChange);
});

onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', handleVisibilityChange);
});
</script>

<template>
  <div
    class="chibi-track pointer-events-none relative mx-3 hidden h-full flex-1 select-none items-end overflow-hidden lg:flex"
    :class="{ 'is-paused': isTabHidden }"
    aria-hidden="true"
  >
    <!-- Pasangan Karakter Chibi yang Berlari Kejar-kejaran (GPU transform-only, ringan) -->
    <div class="chibi-parade absolute bottom-1 left-0 flex items-end gap-5">
      <!-- Pengejar: Chibi Titan Mungil -->
      <div class="relative flex items-end">
        <span class="dust-puff dust-puff-1" />
        <span class="dust-puff dust-puff-2" />
        <span class="titan-bob relative inline-block">
          <SantaHat
            v-if="festive"
            class="absolute -top-2 left-1/2 z-10 h-3.5 w-4 -translate-x-1/2 -rotate-12"
          />
          <picture>
            <source srcset="/images/chibi-titan.webp" type="image/webp" />
            <img
              src="/images/chibi-titan.png"
              alt=""
              width="137"
              height="200"
              decoding="async"
              draggable="false"
              class="w-auto object-contain transition-[height] duration-200"
              :class="isScrolled ? 'h-9' : 'h-11'"
            />
          </picture>
        </span>
      </div>

      <!-- Pelari: Chibi Maskot AniCine Membawa Popcorn -->
      <div class="relative flex items-end">
        <span class="dust-puff dust-puff-3" />
        <span class="runner-bob relative inline-block">
          <SantaHat
            v-if="festive"
            class="absolute -top-2 left-[60%] z-10 h-3.5 w-4 -translate-x-1/2 -rotate-12"
          />
          <picture>
            <source srcset="/images/chibi-runner.webp" type="image/webp" />
            <img
              src="/images/chibi-runner.png"
              alt=""
              width="145"
              height="200"
              decoding="async"
              draggable="false"
              class="w-auto object-contain transition-[height] duration-200"
              :class="isScrolled ? 'h-9' : 'h-11'"
            />
          </picture>
        </span>
      </div>
    </div>
  </div>
</template>

<style scoped>
.chibi-track {
  container-type: inline-size;
  contain: layout style paint;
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

/* Hentikan animasi otomatis saat tab browser sedang tidak aktif */
.is-paused .chibi-parade,
.is-paused .runner-bob,
.is-paused .titan-bob,
.is-paused .dust-puff {
  animation-play-state: paused;
}

@keyframes chibi-chase-across {
  0% {
    transform: translate3d(-140px, 0, 0);
  }
  100% {
    transform: translate3d(calc(100cqw + 40px), 0, 0);
  }
}

@keyframes runner-stride {
  0%,
  100% {
    transform: translate3d(0, 0, 0) rotate(2deg);
  }
  50% {
    transform: translate3d(0, -4px, 0) rotate(6deg);
  }
}

@keyframes titan-stomp {
  0%,
  100% {
    transform: translate3d(0, 0, 0) rotate(1deg) scaleY(0.97);
  }
  50% {
    transform: translate3d(0, -3px, 0) rotate(5deg) scaleY(1.03);
  }
}

@keyframes dust-fade {
  0% {
    opacity: 0.75;
    transform: translate3d(0, 0, 0) scale(0.7);
  }
  100% {
    opacity: 0;
    transform: translate3d(-10px, -6px, 0) scale(1.4);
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
