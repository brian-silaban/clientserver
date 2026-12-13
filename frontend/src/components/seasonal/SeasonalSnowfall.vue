<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';

/**
 * Generator angka acak semu deterministik (LCG) agar posisi awal butiran salju
 * konsisten tanpa memicu ulang perhitungan saat komponen dirender ulang.
 */
function createSeededRandom(seed) {
  let state = seed >>> 0;
  return () => {
    state = (1664525 * state + 1013904223) >>> 0;
    return state / 4294967296;
  };
}

const nextRand = createSeededRandom(20261225);

const snowflakes = Array.from({ length: 20 }, (_, index) => {
  const sizePx = (2 + nextRand() * 3).toFixed(1);
  const durationSec = (9 + nextRand() * 9).toFixed(2);
  const delaySec = (-nextRand() * 18).toFixed(2);
  const opacity = (0.35 + nextRand() * 0.45).toFixed(2);
  const driftPx = Math.round(-20 + nextRand() * 40);
  const leftPercent = (nextRand() * 100).toFixed(2);

  return {
    id: index,
    style: {
      left: `${leftPercent}%`,
      width: `${sizePx}px`,
      height: `${sizePx}px`,
      opacity,
      animationDuration: `${durationSec}s`,
      animationDelay: `${delaySec}s`,
      '--drift': `${driftPx}px`,
    },
  };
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
  <!-- Lapisan salju tipis hanya transform GPU, otomatis berhenti saat tab disembunyikan -->
  <div
    class="seasonal-snow pointer-events-none fixed inset-0 z-30 overflow-hidden"
    :class="{ 'is-paused': isTabHidden }"
    aria-hidden="true"
  >
    <span
      v-for="flake in snowflakes"
      :key="flake.id"
      class="snowflake"
      :style="flake.style"
    />
  </div>
</template>

<style scoped>
.seasonal-snow {
  contain: strict;
}

.snowflake {
  position: absolute;
  top: -10px;
  border-radius: 9999px;
  background: #ffffff;
  will-change: transform;
  animation: snow-fall linear infinite;
}

.is-paused .snowflake {
  animation-play-state: paused;
}

@keyframes snow-fall {
  0% {
    transform: translate3d(0, -10vh, 0);
  }
  100% {
    transform: translate3d(var(--drift, 0px), 110vh, 0);
  }
}

/* Kurangi jumlah salju di layar kecil agar tetap hemat daya */
@media (max-width: 640px) {
  .snowflake:nth-child(n + 13) {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .seasonal-snow {
    display: none;
  }
}
</style>
