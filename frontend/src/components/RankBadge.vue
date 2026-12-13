<script setup>
import { computed } from 'vue';
import { User, Feather, Shield, Swords, Sparkles, Crown } from 'lucide-vue-next';
import { getRankMeta } from '@/utils/formatters';

const props = defineProps({
  level: {
    type: Number,
    default: 1,
  },
  rankKey: {
    type: String,
    default: '',
  },
  rankTitle: {
    type: String,
    default: '',
  },
  isAdmin: {
    type: Boolean,
    default: false,
  },
  size: {
    type: String,
    default: 'sm', // 'xs' | 'sm' | 'md'
  },
  showLevel: {
    type: Boolean,
    default: true,
  },
});

const ICON_MAP = {
  mortal: User,
  apostle: Feather,
  demigod: Shield,
  monarch: Swords,
  celestial: Sparkles,
  supreme_being: Crown,
  eternal_sovereign: Crown,
};

const isSovereign = computed(
  () => Number(props.level) === 10 || props.rankKey === 'eternal_sovereign'
);

const meta = computed(() => {
  if (isSovereign.value) {
    return getRankMeta(10, 'eternal_sovereign');
  }
  const resolvedLevel = props.isAdmin ? 6 : Number(props.level || 1);
  const resolvedKey = props.isAdmin ? 'supreme_being' : props.rankKey;
  return getRankMeta(resolvedLevel, resolvedKey);
});

const iconComponent = computed(() => ICON_MAP[meta.value.key] || User);
const labelText = computed(() => props.rankTitle || meta.value.title);

const sizeClass = computed(() => {
  if (props.size === 'xs') return 'px-1.5 py-0.5 text-[10px] gap-1';
  if (props.size === 'md') return 'px-3.5 py-1 text-xs gap-1.5';
  return 'px-2 py-0.5 text-[11px] gap-1';
});

const iconSizeClass = computed(() => {
  if (props.size === 'xs') return 'h-2.5 w-2.5';
  if (props.size === 'md') return 'h-3.5 w-3.5';
  return 'h-3 w-3';
});
</script>

<template>
  <span
    class="relative inline-flex items-center overflow-hidden rounded-full border font-semibold tracking-tight whitespace-nowrap select-none"
    :class="[meta.badgeClass, sizeClass]"
    :title="`Lv. ${meta.level} | ${labelText}`"
  >
    <component
      :is="iconComponent"
      class="relative z-10 shrink-0"
      :class="[iconSizeClass, meta.iconClass]"
      :stroke-width="isSovereign ? 2.25 : 2"
    />
    <span
      v-if="showLevel"
      class="relative z-10 font-mono"
      :class="isSovereign ? 'font-bold text-amber-200' : 'opacity-85'"
    >
      Lv.{{ meta.level }}
    </span>
    <span class="relative z-10" :class="{ 'sovereign-text font-bold tracking-wide': isSovereign }">
      {{ labelText }}
    </span>
    <Sparkles
      v-if="isSovereign"
      class="relative z-10 shrink-0 text-amber-200/90"
      :class="iconSizeClass"
      :stroke-width="2"
    />
  </span>
</template>
