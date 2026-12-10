<script setup lang="ts">
defineProps<{ label: string }>()
</script>

<template>
  <div class="flex items-start justify-between gap-4 py-2 text-sm">
    <span class="shrink-0 text-muted">{{ label }}</span>
    <span class="min-w-0 text-right break-words text-slate-100"><slot /></span>
  </div>
</template>
