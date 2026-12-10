<script setup lang="ts">
import { Activity } from 'lucide-vue-next'
</script>

<template>
  <div class="flex items-center gap-2.5">
    <div class="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-blue-500 to-blue-700 shadow-lg shadow-blue-900/40">
      <Activity class="h-4.5 w-4.5 text-white" :stroke-width="2.5" />
    </div>
    <div class="leading-tight">
      <div class="text-[15px] font-semibold tracking-tight text-white">Monitorly</div>
      <div class="text-[10px] tracking-[0.14em] text-muted uppercase">Futura Sistemas</div>
    </div>
  </div>
</template>
