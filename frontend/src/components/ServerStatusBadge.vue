<script setup lang="ts">
import type { ServerStatus } from '../lib/api'

defineProps<{ status: ServerStatus }>()
const MAP: Record<ServerStatus, [string, string]> = {
  ok: ['Normal', 'text-green-300 bg-ok/10 ring-ok/25'],
  warning: ['Atenção', 'text-yellow-300 bg-warn/10 ring-warn/25'],
  attack: ['Sob ataque', 'text-red-300 bg-bad/15 ring-bad/30'],
  silent: ['Sem sinal', 'text-red-300 bg-bad/15 ring-bad/30'],
  unknown: ['Aguardando agente', 'text-slate-300 bg-white/5 ring-white/10'],
}
</script>

<template>
  <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset" :class="MAP[status][1]">
    <span class="h-1.5 w-1.5 rounded-full bg-current" :class="status === 'attack' || status === 'silent' ? 'animate-pulse' : ''" />
    {{ MAP[status][0] }}
  </span>
</template>
