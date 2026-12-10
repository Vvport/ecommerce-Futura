<script setup lang="ts">
import StatusDot from './StatusDot.vue'
import { STATUS_LABEL } from '../lib/format'
defineProps<{ status: string }>()
const pill: Record<string, string> = {
  online: 'bg-ok/10 text-green-300 ring-ok/25',
  unstable: 'bg-warn/10 text-yellow-300 ring-warn/25',
  offline: 'bg-bad/10 text-red-300 ring-bad/30',
  unknown: 'bg-slate-500/10 text-slate-300 ring-slate-500/25',
}
</script>

<template>
  <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset" :class="pill[status] ?? pill.unknown">
    <StatusDot :status="status" :pulse="false" />
    {{ STATUS_LABEL[status] ?? status }}
  </span>
</template>
