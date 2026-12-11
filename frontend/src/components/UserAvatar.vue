<script setup>
import { ref, computed, watch } from 'vue';
import { getRankMeta, resolveMediaUrl } from '@/utils/formatters';

const props = defineProps({
  username: {
    type: String,
    default: 'U',
  },
  avatarUrl: {
    type: String,
    default: '',
  },
  level: {
    type: Number,
    default: 1,
  },
  rankKey: {
    type: String,
    default: '',
  },
  isAdmin: {
    type: Boolean,
    default: false,
  },
  size: {
    type: String,
    default: 'sm', // 'xs' | 'sm' | 'md' | 'lg' | 'xl'
  },
});

const imageFailed = ref(false);

watch(
  () => props.avatarUrl,
  () => {
    imageFailed.value = false;
  }
);

const resolvedSrc = computed(() => resolveMediaUrl(props.avatarUrl));

const meta = computed(() => {
  const resolvedLevel = props.isAdmin ? 6 : Number(props.level || 1);
  const resolvedKey = props.isAdmin ? 'supreme_being' : props.rankKey;
  return getRankMeta(resolvedLevel, resolvedKey);
});

const initials = computed(() => {
  const clean = String(props.username || 'U').trim();
  return clean.slice(0, 2).toUpperCase();
});

const sizeClass = computed(() => {
  switch (props.size) {
    case 'xs':
      return 'h-6 w-6 text-[10px]';
    case 'sm':
      return 'h-9 w-9 text-xs';
    case 'md':
      return 'h-12 w-12 text-sm';
    case 'lg':
      return 'h-16 w-16 text-lg';
    case 'xl':
      return 'h-24 w-24 text-2xl';
    default:
      return 'h-9 w-9 text-xs';
  }
});
</script>

<template>
  <span
    class="relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-charcoal-elevated font-mono font-bold text-white ring-offset-2 ring-offset-charcoal transition-transform duration-200"
    :class="[sizeClass, meta.ringClass]"
  >
    <img
      v-if="resolvedSrc && !imageFailed"
      :src="resolvedSrc"
      :alt="username"
      class="h-full w-full object-cover"
      loading="lazy"
      @error="imageFailed = true"
    />
    <span v-else class="select-none tracking-tight">{{ initials }}</span>
  </span>
</template>
