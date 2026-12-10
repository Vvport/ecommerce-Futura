<script setup lang="ts">
defineProps<{ status: string; pulse?: boolean }>()
const dot: Record<string, string> = { online: 'bg-ok text-ok', unstable: 'bg-warn text-warn', offline: 'bg-bad text-bad', unknown: 'bg-slate-500 text-slate-500' }
</script>

<template>
  <span
    class="relative inline-block h-2.5 w-2.5 shrink-0 rounded-full"
    :class="[dot[status] ?? dot.unknown, pulse !== false && (status === 'offline' || status === 'unstable') ? 'pulse-ring' : '']"
  />
</template>
