<script setup lang="ts">
defineProps<{ title?: string }>()
</script>

<template>
  <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
      <h1 class="truncate text-xl font-semibold tracking-tight text-white sm:text-2xl"><slot name="title">{{ title }}</slot></h1>
      <div v-if="$slots.subtitle" class="mt-1 text-sm text-muted"><slot name="subtitle" /></div>
    </div>
    <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2"><slot name="actions" /></div>
  </div>
</template>
