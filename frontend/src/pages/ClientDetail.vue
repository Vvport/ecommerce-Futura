<script setup lang="ts">
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { Pencil } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import ClientPanel from '../components/ClientPanel.vue'
import Empty from '../components/Empty.vue'
import IncidentBadge from '../components/IncidentBadge.vue'
import KV from '../components/KV.vue'
import PageHeader from '../components/PageHeader.vue'
import ReportButton from '../components/ReportButton.vue'
import SeverityBadge from '../components/SeverityBadge.vue'
import Spinner from '../components/Spinner.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { api, type Incident, type Store, type StoreStats } from '../lib/api'
import { useAuth } from '../lib/auth'
import { ERROR_LABELS, fmtDateTime, fmtDuration, fmtMs, fmtPct, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

interface ClientDetail {
  id: number; external_id: string; internal_code: string | null; name: string; email: string | null; phone: string | null
  status: string; notes: string | null; synced_at: string | null
  stores: Store[]; stats30d: StoreStats[]; incidents: Incident[]
}

const id = Number(useRoute().params.id)
const { isAdmin } = useAuth()
const { data, reload } = usePoll(() => api.get<ClientDetail>(`/clients/${id}`), 15000)
const { data: panel } = usePoll(() => api.get<Record<string, unknown>>(`/clients/${id}/panel`), 60000)
const editing = ref(false)
const notes = ref('')
const stat = (sid: number) => data.value?.stats30d.find((s) => s.store_id === sid)

async function save() {
  await api.patch(`/clients/${id}`, { notes: notes.value || null })
  editing.value = false
  reload()
}
</script>

<template>
  <Spinner v-if="!data" />
  <template v-else>
    <PageHeader :title="data.name">
      <template #subtitle>ID do cadastro {{ data.external_id }}<template v-if="data.internal_code"> · código {{ data.internal_code }}</template></template>
      <template #actions><ReportButton :client-id="id" label="Relatório PDF (30 dias)" /></template>
    </PageHeader>
    <div class="grid gap-6 xl:grid-cols-3">
      <Card title="Dados do cliente" body-class="divide-y divide-line px-4 py-1">
        <KV label="Empresa">{{ data.name }}</KV>
        <KV label="E-mail">{{ data.email ?? '—' }}</KV>
        <KV label="Telefone">{{ data.phone || '—' }}</KV>
        <KV label="Identificador interno">{{ data.internal_code ?? '—' }}</KV>
        <KV label="ID do cadastro">{{ data.external_id }}</KV>
        <KV label="Status"><span class="capitalize">{{ data.status }}</span></KV>
        <KV label="Sincronizado">{{ timeAgo(data.synced_at) }}</KV>
        <div class="py-3">
          <div class="mb-1 flex items-center justify-between text-sm text-muted">
            Observações internas
            <button v-if="isAdmin && !editing" class="text-blue-300 hover:text-blue-200" @click="notes = data.notes ?? ''; editing = true"><Pencil class="h-3.5 w-3.5" /></button>
          </div>
          <div v-if="editing" class="space-y-2">
            <textarea v-model="notes" class="input min-h-24" />
            <div class="flex justify-end gap-2"><button class="btn-ghost" @click="editing = false">Cancelar</button><button class="btn-primary" @click="save">Salvar</button></div>
          </div>
          <p v-else class="text-sm whitespace-pre-line text-slate-300">{{ data.notes || '—' }}</p>
        </div>
      </Card>

      <Card class="xl:col-span-2" title="Lojas e monitoramento (últimos 30 dias)" body-class="overflow-x-auto">
        <Empty v-if="!data.stores.length">Nenhuma loja vinculada.</Empty>
        <table v-else class="w-full min-w-[640px]">
          <thead class="border-b border-line"><tr><th class="th">Loja</th><th class="th">Status</th><th class="th text-right">Uptime</th><th class="th text-right">Tempo médio</th><th class="th text-right">Incidentes</th><th class="th text-right">Fora do ar</th></tr></thead>
          <tbody class="divide-y divide-line">
            <tr v-for="s in data.stores" :key="s.id" class="hover:bg-white/[0.02]">
              <td class="td"><RouterLink :to="`/lojas/${s.id}`" class="font-medium text-white hover:text-blue-300">{{ s.name }}</RouterLink><div class="text-xs text-muted">{{ s.url }}</div></td>
              <td class="td"><StatusBadge :status="s.status" /></td>
              <td class="td text-right tabular-nums">{{ fmtPct(stat(s.id)?.uptime_pct) }}</td>
              <td class="td text-right tabular-nums">{{ fmtMs(stat(s.id)?.avg_ms) }}</td>
              <td class="td text-right tabular-nums">{{ stat(s.id)?.incidents ?? 0 }}</td>
              <td class="td text-right tabular-nums">{{ fmtDuration(stat(s.id)?.downtime_seconds) }}</td>
            </tr>
          </tbody>
        </table>
      </Card>
    </div>

    <Card class="mt-6" title="Painel do cliente (como aparece no admin do e-commerce)">
      <ClientPanel v-if="panel" :data="panel" :show-client="false" />
      <Spinner v-else />
    </Card>

    <Card class="mt-6" title="Incidentes recentes" body-class="">
      <Empty v-if="!data.incidents.length">Nenhum incidente.</Empty>
      <ul v-else class="divide-y divide-line">
        <li v-for="i in data.incidents" :key="i.id">
          <RouterLink :to="`/incidentes/${i.id}`" class="flex items-center gap-3 px-4 py-3 hover:bg-white/[0.02]">
            <SeverityBadge :severity="i.severity" />
            <div class="min-w-0 flex-1">
              <div class="truncate text-sm text-white">#{{ i.id }} · {{ i.store_name }} · {{ ERROR_LABELS[i.type] ?? i.type }}</div>
              <div class="text-xs text-muted">{{ fmtDateTime(i.started_at) }} · {{ i.recovered_at ? fmtDuration(i.duration_seconds) : 'em andamento' }}</div>
            </div>
            <IncidentBadge :status="i.status" />
          </RouterLink>
        </li>
      </ul>
    </Card>
  </template>
</template>
