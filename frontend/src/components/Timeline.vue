<script setup lang="ts">
import { computed } from 'vue'
import { STATUS_LABEL, fmtDateTime, fmtDuration, toDate } from '../lib/format'

import type { Segment } from "./ranges"
const props = defineProps<{ segments: Segment[]; hours: number }>()
const color: Record<string, string> = { online: 'bg-ok', unstable: 'bg-warn', offline: 'bg-bad' }

// Linha do tempo visual: períodos em que a loja esteve online, instável ou offline
const view = computed(() => {
  const end = Date.now()
  const start = end - props.hours * 3600_000
  return {
    start,
    items: props.segments.map((s) => {
      const a = Math.max(toDate(s.start).getTime(), start)
      const b = Math.min(toDate(s.end).getTime(), end)
      return { ...s, left: ((a - start) / (end - start)) * 100, width: Math.max(((b - a) / (end - start)) * 100, 0.25), dur: (b - a) / 1000 }
    }),
  }
})
</script>

<template>
  <div v-if="!segments.length" class="h-9 rounded-md bg-panel-2 text-center text-xs leading-9 text-muted">Sem verificações no período</div>
  <div v-else>
    <div class="relative flex h-9 rounded-md bg-panel-2">
      <div
        v-for="(s, i) in view.items"
        :key="i"
        class="group absolute inset-y-0 opacity-80 transition first:rounded-l-md last:rounded-r-md hover:opacity-100"
        :class="color[s.status] ?? 'bg-slate-600'"
        :style="{ left: `${s.left}%`, width: `${s.width}%` }"
      >
        <div class="pointer-events-none absolute bottom-full left-1/2 z-20 mb-2 hidden w-max -translate-x-1/2 rounded-lg border border-line bg-panel px-3 py-2 text-xs shadow-xl group-hover:block">
          <div class="font-semibold text-white">{{ STATUS_LABEL[s.status] }}</div>
          <div class="text-muted">{{ fmtDateTime(s.start) }} → {{ fmtDateTime(s.end) }}</div>
          <div class="text-muted">{{ fmtDuration(s.dur) }} · {{ s.checks }} verificações</div>
        </div>
      </div>
    </div>
    <div class="mt-1.5 flex justify-between text-[11px] text-muted">
      <span>{{ fmtDateTime(new Date(view.start)) }}</span>
      <span class="flex gap-3">
        <span class="flex items-center gap-1"><i class="h-2 w-2 rounded-sm bg-ok" />Online</span>
        <span class="flex items-center gap-1"><i class="h-2 w-2 rounded-sm bg-warn" />Instável</span>
        <span class="flex items-center gap-1"><i class="h-2 w-2 rounded-sm bg-bad" />Offline</span>
      </span>
      <span>agora</span>
    </div>
  </div>
</template>
