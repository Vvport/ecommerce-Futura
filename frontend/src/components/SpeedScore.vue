<script setup lang="ts">
import { computed } from 'vue'

// Círculo com a nota do Google (0 a 100), nas cores do PageSpeed.
const props = withDefaults(defineProps<{ score: number | null | undefined; size?: number }>(), { size: 96 })
const color = computed(() => (props.score == null ? '#64748b' : props.score >= 90 ? '#22c55e' : props.score >= 50 ? '#eab308' : '#ef4444'))
const r = 42
const dash = computed(() => `${(2 * Math.PI * r * (props.score ?? 0)) / 100} ${2 * Math.PI * r}`)
</script>

<template>
  <svg :width="size" :height="size" viewBox="0 0 100 100" role="img" :aria-label="`Nota ${score ?? 'sem nota'}`">
    <circle cx="50" cy="50" :r="r" fill="none" stroke="currentColor" class="text-white/10" stroke-width="8" />
    <circle cx="50" cy="50" :r="r" fill="none" :stroke="color" stroke-width="8" stroke-linecap="round" :stroke-dasharray="dash" transform="rotate(-90 50 50)" />
    <text x="50" y="50" text-anchor="middle" dominant-baseline="central" :fill="color" font-size="30" font-weight="700">{{ score ?? '—' }}</text>
  </svg>
</template>
