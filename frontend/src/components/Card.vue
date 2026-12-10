<script setup lang="ts">
withDefaults(defineProps<{ title?: string; bodyClass?: string }>(), { bodyClass: 'p-4' })
</script>

<template>
  <section class="card">
    <header v-if="title || $slots.title || $slots.actions" class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
      <h2 class="text-sm font-semibold text-slate-100"><slot name="title">{{ title }}</slot></h2>
      <slot name="actions" />
    </header>
    <div :class="bodyClass"><slot /></div>
  </section>
</template>
