<script setup lang="ts">
import { X } from 'lucide-vue-next'
defineProps<{ title: string; wide?: boolean }>()
const emit = defineEmits<{ close: [] }>()
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 grid place-items-center p-4">
      <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" @click="emit('close')" />
      <div class="card relative max-h-[90vh] w-full overflow-y-auto shadow-2xl" :class="wide ? 'max-w-2xl' : 'max-w-md'">
        <header class="flex items-center justify-between border-b border-line px-5 py-3.5">
          <h2 class="font-semibold text-white">{{ title }}</h2>
          <button class="text-muted hover:text-white" aria-label="Fechar" @click="emit('close')"><X class="h-5 w-5" /></button>
        </header>
        <div class="p-5"><slot /></div>
      </div>
    </div>
  </Teleport>
</template>
