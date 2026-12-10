<script setup lang="ts">
defineProps<{ options: { value: string; label: string }[] }>()
const model = defineModel<string>({ required: true })
</script>

<template>
  <div class="inline-flex rounded-lg border border-line bg-panel-2 p-0.5">
    <button
      v-for="o in options"
      :key="o.value"
      type="button"
      class="rounded-md px-3 py-1 text-xs font-medium whitespace-nowrap transition"
      :class="model === o.value ? 'bg-brand-strong text-white shadow' : 'text-muted hover:text-slate-200'"
      @click="model = o.value"
    >
      {{ o.label }}
    </button>
  </div>
</template>
