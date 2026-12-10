<script setup lang="ts">
defineProps<{ error?: Error | null | string }>()
</script>

<template>
  <div v-if="error" class="rounded-lg border border-bad/30 bg-bad/10 px-3 py-2 text-sm text-red-300">{{ typeof error === 'string' ? error : error.message }}</div>
</template>
