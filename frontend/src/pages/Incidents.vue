<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import IncidentBadge from '../components/IncidentBadge.vue'
import PageHeader from '../components/PageHeader.vue'
import Segmented from '../components/Segmented.vue'
import SeverityBadge from '../components/SeverityBadge.vue'
import Spinner from '../components/Spinner.vue'
import { api, qs, type Incident } from '../lib/api'
import { ERROR_LABELS, fmtDateTime, fmtDuration, fmtMs } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const FILTERS = [
  { value: 'ativos', label: 'Ativos' },
  { value: 'aberto', label: 'Abertos' },
  { value: 'em_atendimento', label: 'Em atendimento' },
  { value: 'aguardando_terceiros', label: 'Aguardando terceiros' },
  { value: 'resolvido', label: 'Resolvidos' },
  { value: 'todos', label: 'Todos' },
]
const route = useRoute()
const router = useRouter()
const f = computed({ get: () => String(route.query.f ?? 'ativos'), set: (v) => router.replace({ query: { f: v } }) })
const { data, loading } = usePoll(() => {
  const q = f.value === 'ativos' ? { active: 1 } : f.value === 'todos' ? {} : { status: f.value }
  return api.get<Incident[]>(`/incidents${qs(q)}`)
}, 15000, [f])
</script>

<template>
  <PageHeader title="Incidentes"><template #subtitle>Gerados automaticamente quando uma loja cai ou apresenta anomalia</template></PageHeader>
  <div class="mb-4 overflow-x-auto"><Segmented v-model="f" :options="FILTERS" /></div>
  <Card body-class="overflow-x-auto">
    <Spinner v-if="loading && !data" />
    <Empty v-else-if="!data?.length">Nenhum incidente aqui. 🎉</Empty>
    <table v-else class="w-full min-w-[960px]">
      <thead class="border-b border-line"><tr><th class="th">#</th><th class="th">Gravidade</th><th class="th">Cliente / Loja</th><th class="th">Tipo de falha</th><th class="th">Início</th><th class="th text-right">HTTP</th><th class="th text-right">Resposta</th><th class="th text-right">Duração</th><th class="th">Status</th></tr></thead>
      <tbody class="divide-y divide-line">
        <tr v-for="i in data" :key="i.id" class="hover:bg-white/[0.02]">
          <td class="td font-mono text-xs"><RouterLink :to="`/incidentes/${i.id}`" class="text-blue-300 hover:underline">#{{ i.id }}</RouterLink></td>
          <td class="td"><SeverityBadge :severity="i.severity" /></td>
          <td class="td"><RouterLink :to="`/incidentes/${i.id}`" class="font-medium text-white hover:text-blue-300">{{ i.client_name }}</RouterLink><div class="text-xs text-muted">{{ i.store_name }}</div></td>
          <td class="td">{{ ERROR_LABELS[i.type] ?? i.type }}</td>
          <td class="td whitespace-nowrap text-muted">{{ fmtDateTime(i.started_at) }}</td>
          <td class="td text-right tabular-nums">{{ i.http_code ?? '—' }}</td>
          <td class="td text-right tabular-nums">{{ fmtMs(i.response_ms) }}</td>
          <td class="td text-right whitespace-nowrap tabular-nums">
            {{ fmtDuration(i.current_duration) }}
            <div v-if="!i.recovered_at" class="text-[11px] font-semibold text-red-300">em andamento</div>
          </td>
          <td class="td"><IncidentBadge :status="i.status" /><div v-if="i.assigned_name" class="mt-1 text-[11px] text-muted">{{ i.assigned_name }}</div></td>
        </tr>
      </tbody>
    </table>
  </Card>
</template>
