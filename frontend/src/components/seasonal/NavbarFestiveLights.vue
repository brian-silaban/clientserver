<template>
  <!-- Untaian lampu hias Natal ringan di bawah navbar (tanpa box-shadow/filter berat) -->
  <div
    class="pointer-events-none absolute inset-x-0 -bottom-[5px] h-[10px] overflow-hidden"
    aria-hidden="true"
  >
    <div class="lights-wire" />
    <div class="lights-layer lights-layer-a" />
    <div class="lights-layer lights-layer-b" />
  </div>
</template>

<style scoped>
.lights-wire {
  position: absolute;
  inset-inline: 0;
  top: 2px;
  height: 1px;
  background: rgba(255, 255, 255, 0.18);
}

.lights-layer {
  position: absolute;
  inset-inline: 0;
  top: 2px;
  height: 7px;
  background-repeat: repeat-x;
  background-size: 56px 7px;
}

.lights-layer-a {
  background-image:
    radial-gradient(circle at 14px 3.5px, #f43f5e 2.4px, transparent 3px),
    radial-gradient(circle at 42px 3.5px, #f59e0b 2.4px, transparent 3px);
  animation: lights-twinkle-a 2.6s ease-in-out infinite alternate;
}

.lights-layer-b {
  background-image:
    radial-gradient(circle at 28px 3.5px, #22c55e 2.4px, transparent 3px),
    radial-gradient(circle at 56px 3.5px, #38bdf8 2.4px, transparent 3px);
  animation: lights-twinkle-b 2.6s ease-in-out infinite alternate;
}

@keyframes lights-twinkle-a {
  0% {
    opacity: 0.45;
  }
  100% {
    opacity: 1;
  }
}

@keyframes lights-twinkle-b {
  0% {
    opacity: 1;
  }
  100% {
    opacity: 0.45;
  }
}

@media (prefers-reduced-motion: reduce) {
  .lights-layer-a,
  .lights-layer-b {
    animation: none;
    opacity: 0.85;
  }
}
</style>
