<script setup lang="ts">
import { AlertOctagon, AlertTriangle, CheckCircle2, Info } from 'lucide-vue-next'
import type { EventItem } from '../lib/api'
import { fmtDateTime, timeAgo } from '../lib/format'
import Empty from './Empty.vue'

defineProps<{ events: EventItem[] }>()
const icons = { success: CheckCircle2, warning: AlertTriangle, critical: AlertOctagon, info: Info }
const colors = { success: 'text-ok', warning: 'text-warn', critical: 'text-bad', info: 'text-brand' }
</script>

<template>
  <Empty v-if="!events.length">Nenhuma atividade registrada ainda.</Empty>
  <ol v-else class="divide-y divide-line">
    <li v-for="e in events" :key="e.id" class="flex gap-3 px-4 py-3">
      <component :is="icons[e.level]" class="mt-0.5 h-4 w-4 shrink-0" :class="colors[e.level]" />
      <div class="min-w-0 flex-1">
        <div class="text-sm text-slate-200">
          <RouterLink v-if="e.store_id" :to="`/lojas/${e.store_id}`" class="hover:text-blue-300">{{ e.message }}</RouterLink>
          <template v-else>{{ e.message }}</template>
        </div>
        <div class="mt-0.5 text-xs text-muted" :title="fmtDateTime(e.created_at)">{{ timeAgo(e.created_at) }}</div>
      </div>
    </li>
  </ol>
</template>
