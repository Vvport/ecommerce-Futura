<script setup lang="ts">
import { computed, ref } from 'vue'
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import IncidentBadge from '../components/IncidentBadge.vue'
import PageHeader from '../components/PageHeader.vue'
import ReportButton from '../components/ReportButton.vue'
import ResponseChart from '../components/ResponseChart.vue'
import Segmented from '../components/Segmented.vue'
import SeverityBadge from '../components/SeverityBadge.vue'
import Spinner from '../components/Spinner.vue'
import StatusBadge from '../components/StatusBadge.vue'
import UptimeChart from '../components/UptimeChart.vue'
import { RANGE_OPTIONS } from '../components/ranges'
import { api, qs, type Client, type Incident, type SeriesPoint, type Store, type StoreStats } from '../lib/api'
import { ERROR_LABELS, fmtDateTime, fmtDuration, fmtMs, fmtPct, num } from '../lib/format'
import { usePoll } from '../lib/usePoll'

interface Report {
  from: string; to: string; stores: StoreStats[]; incidents: Incident[]
  totals: { checks: number; uptime_pct: number | null; avg_ms: number | null; max_ms: number | null; incidents: number; downtime_seconds: number }
}

const iso = (d: Date) => d.toISOString().slice(0, 10)
const TYPES = ['offline', 'timeout', 'dns', 'connection', 'ssl', 'http_5xx', 'http_4xx', 'slow', 'intermittent', 'unexpected_redirect']

const clientId = ref('')
const storeId = ref('')
const from = ref(iso(new Date(Date.now() - 30 * 86400000)))
const to = ref(iso(new Date()))
const type = ref('')
const range = ref('30d')

const clients = usePoll(() => api.get<Client[]>('/clients'))
const stores = usePoll(() => api.get<Store[]>('/stores'))
const filteredStores = computed(() => (stores.data.value ?? []).filter((s) => !clientId.value || s.client_id === Number(clientId.value)))

const report = usePoll(() => api.get<Report>(`/reports/summary${qs({ clientId: clientId.value, storeId: storeId.value, from: from.value, to: to.value, type: type.value })}`), 0, [clientId, storeId, from, to, type])
const series = usePoll(() => api.get<SeriesPoint[]>(`/reports/series${qs({ clientId: clientId.value, storeId: storeId.value, range: range.value })}`), 0, [clientId, storeId, range])

const tiles = computed(() => {
  const t = report.data.value?.totals
  if (!t) return []
  return [
    ['Uptime', fmtPct(t.uptime_pct)],
    ['Tempo médio de resposta', fmtMs(t.avg_ms)],
    ['Maior tempo de resposta', fmtMs(t.max_ms)],
    ['Incidentes', String(t.incidents)],
    ['Indisponibilidade acumulada', fmtDuration(t.downtime_seconds)],
    ['Verificações', t.checks.toLocaleString('pt-BR')],
  ]
})
</script>

<template>
  <PageHeader title="Histórico e relatórios">
    <template #subtitle>Consulte o histórico completo e gere relatórios por cliente</template>
    <template #actions>
      <ReportButton v-if="clientId" :client-id="Number(clientId)" :from="from" :to="to" :type="type" />
      <span v-else class="text-xs text-muted">Escolha um cliente para gerar o PDF</span>
    </template>
  </PageHeader>

  <Card class="mb-6">
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
      <div>
        <label class="label">Cliente</label>
        <select v-model="clientId" class="input" @change="storeId = ''">
          <option value="">Todos</option>
          <option v-for="c in clients.data.value ?? []" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
        </select>
      </div>
      <div>
        <label class="label">Loja</label>
        <select v-model="storeId" class="input">
          <option value="">Todas</option>
          <option v-for="s in filteredStores" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
        </select>
      </div>
      <div><label class="label">De</label><input v-model="from" type="date" class="input [color-scheme:dark]" :max="to" /></div>
      <div><label class="label">Até</label><input v-model="to" type="date" class="input [color-scheme:dark]" :min="from" /></div>
      <div>
        <label class="label">Tipo de ocorrência</label>
        <select v-model="type" class="input">
          <option value="">Todas</option>
          <option v-for="x in TYPES" :key="x" :value="x">{{ x === 'offline' ? 'Indisponibilidade (críticos)' : ERROR_LABELS[x] }}</option>
        </select>
      </div>
    </div>
  </Card>

  <Spinner v-if="!report.data.value" />
  <div v-else class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
    <div v-for="[l, v] in tiles" :key="l" class="card p-4"><div class="text-xs text-muted">{{ l }}</div><div class="mt-2 text-xl font-semibold text-white tabular-nums">{{ v }}</div></div>
  </div>

  <div class="mt-6 grid gap-6 xl:grid-cols-2">
    <Card title="Histórico de disponibilidade">
      <template #actions><Segmented v-model="range" :options="RANGE_OPTIONS" /></template>
      <UptimeChart v-if="series.data.value" :data="series.data.value" :range="range" />
      <Spinner v-else />
    </Card>
    <Card title="Histórico de tempo de resposta">
      <ResponseChart v-if="series.data.value" :data="series.data.value" :range="range" />
      <Spinner v-else />
    </Card>
  </div>

  <Card class="mt-6" title="Por loja" body-class="overflow-x-auto">
    <Spinner v-if="!report.data.value" />
    <Empty v-else-if="!report.data.value.stores.length">Sem dados.</Empty>
    <table v-else class="w-full min-w-[900px]">
      <thead class="border-b border-line"><tr><th class="th">Loja</th><th class="th">Cliente</th><th class="th">Agora</th><th class="th text-right">Uptime</th><th class="th text-right">Médio</th><th class="th text-right">Maior</th><th class="th text-right">Incidentes</th><th class="th text-right">Fora do ar</th></tr></thead>
      <tbody class="divide-y divide-line">
        <tr v-for="s in report.data.value.stores" :key="s.store_id" class="hover:bg-white/[0.02]">
          <td class="td"><RouterLink :to="`/lojas/${s.store_id}`" class="text-white hover:text-blue-300">{{ s.store_name }}</RouterLink></td>
          <td class="td text-muted">{{ s.client_name }}</td>
          <td class="td"><StatusBadge :status="s.status" /></td>
          <td class="td text-right tabular-nums" :class="num(s.uptime_pct) != null && num(s.uptime_pct)! < 99 ? 'text-yellow-300' : ''">{{ fmtPct(s.uptime_pct) }}</td>
          <td class="td text-right tabular-nums">{{ fmtMs(s.avg_ms) }}</td>
          <td class="td text-right tabular-nums">{{ fmtMs(s.max_ms) }}</td>
          <td class="td text-right tabular-nums">{{ s.incidents }}</td>
          <td class="td text-right tabular-nums">{{ fmtDuration(s.downtime_seconds) }}</td>
        </tr>
      </tbody>
    </table>
  </Card>

  <Card class="mt-6" :title="`Ocorrências no período${report.data.value ? ` (${report.data.value.incidents.length})` : ''}`" body-class="max-h-[520px] overflow-auto">
    <Spinner v-if="!report.data.value" />
    <Empty v-else-if="!report.data.value.incidents.length">Nenhuma ocorrência.</Empty>
    <table v-else class="w-full min-w-[820px]">
      <thead class="sticky top-0 border-b border-line bg-panel"><tr><th class="th">#</th><th class="th">Gravidade</th><th class="th">Loja</th><th class="th">Tipo</th><th class="th">Início</th><th class="th text-right">Duração</th><th class="th">Status</th></tr></thead>
      <tbody class="divide-y divide-line">
        <tr v-for="i in report.data.value.incidents" :key="i.id" class="hover:bg-white/[0.02]">
          <td class="td font-mono text-xs"><RouterLink class="text-blue-300 hover:underline" :to="`/incidentes/${i.id}`">#{{ i.id }}</RouterLink></td>
          <td class="td"><SeverityBadge :severity="i.severity" /></td>
          <td class="td">{{ i.store_name }}<div class="text-xs text-muted">{{ i.client_name }}</div></td>
          <td class="td">{{ ERROR_LABELS[i.type] ?? i.type }}</td>
          <td class="td whitespace-nowrap text-muted">{{ fmtDateTime(i.started_at) }}</td>
          <td class="td text-right tabular-nums">{{ fmtDuration(i.current_duration) }}</td>
          <td class="td"><IncidentBadge :status="i.status" /></td>
        </tr>
      </tbody>
    </table>
  </Card>
</template>
