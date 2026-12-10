<script setup lang="ts">
defineProps<{ severity: string }>()
</script>

<template>
  <span v-if="severity === 'critical'" class="rounded bg-bad/15 px-1.5 py-0.5 text-[10px] font-bold tracking-wide text-red-300 uppercase">Crítico</span>
  <span v-else class="rounded bg-warn/15 px-1.5 py-0.5 text-[10px] font-bold tracking-wide text-yellow-300 uppercase">Alerta</span>
</template>
