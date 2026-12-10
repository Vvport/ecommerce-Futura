<script setup lang="ts">
import { INCIDENT_STATUS } from '../lib/format'
defineProps<{ status: string }>()
const cls: Record<string, string> = {
  aberto: 'bg-bad/10 text-red-300 ring-bad/30',
  em_atendimento: 'bg-brand/10 text-blue-300 ring-brand/30',
  aguardando_terceiros: 'bg-warn/10 text-yellow-300 ring-warn/25',
  resolvido: 'bg-ok/10 text-green-300 ring-ok/25',
}
</script>

<template>
  <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-inset" :class="cls[status]">{{ INCIDENT_STATUS[status] }}</span>
</template>
