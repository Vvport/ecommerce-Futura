<script setup lang="ts">
import { computed, ref } from 'vue'
import { Activity, AlertTriangle, Building2, CheckCircle2, Gauge, Globe, Timer, WifiOff } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import EventFeed from '../components/EventFeed.vue'
import PageHeader from '../components/PageHeader.vue'
import ResponseChart from '../components/ResponseChart.vue'
import Segmented from '../components/Segmented.vue'
import Spinner from '../components/Spinner.vue'
import StatusBadge from '../components/StatusBadge.vue'
import UptimeChart from '../components/UptimeChart.vue'
import { RANGE_OPTIONS } from '../components/ranges'
import { api, type EventItem, type SeriesPoint, type Status } from '../lib/api'
import { fmtMs, fmtPct, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

interface Summary {
  clients: number; stores: number; online: number; offline: number; unstable: number; unknown: number
  active_incidents: number; availability_24h: number | string | null; avg_response_ms_24h: number | null
  attention: { id: number; name: string; url: string; status: Status; status_reason: string; status_changed_at: string; client_name: string }[]
}

const range = ref('24h')
const summary = usePoll(() => api.get<Summary>('/dashboard/summary'), 15000)
const series = usePoll(() => api.get<SeriesPoint[]>(`/dashboard/series?range=${range.value}`), 60000, [range])
const events = usePoll(() => api.get<EventItem[]>('/dashboard/events?limit=15'), 15000)

const tones = { default: 'text-slate-300 bg-white/5', ok: 'text-ok bg-ok/10', warn: 'text-warn bg-warn/10', bad: 'text-bad bg-bad/10', brand: 'text-blue-400 bg-brand/10' }
const stats = computed(() => {
  const s = summary.data.value
  if (!s) return []
  return [
    { label: 'Clientes', value: s.clients, icon: Building2, tone: 'default', to: '/clientes' },
    { label: 'Lojas monitoradas', value: s.stores, icon: Globe, tone: 'brand', to: '/lojas' },
    { label: 'Online', value: s.online, icon: CheckCircle2, tone: 'ok', to: '/lojas?status=online' },
    { label: 'Instáveis', value: s.unstable, icon: Activity, tone: 'warn', to: '/lojas?status=unstable' },
    { label: 'Offline', value: s.offline, icon: WifiOff, tone: 'bad', to: '/lojas?status=offline' },
    { label: 'Incidentes ativos', value: s.active_incidents, icon: AlertTriangle, tone: s.active_incidents ? 'bad' : 'default', to: '/incidentes' },
    { label: 'Disponibilidade média', value: fmtPct(s.availability_24h), icon: Gauge, tone: 'ok', hint: 'últimas 24h' },
    { label: 'Tempo médio de resposta', value: fmtMs(s.avg_response_ms_24h), icon: Timer, tone: 'brand', hint: 'últimas 24h' },
  ] as { label: string; value: string | number; icon: unknown; tone: keyof typeof tones; to?: string; hint?: string }[]
})
const rangeLabel = computed(() => RANGE_OPTIONS.find((r) => r.value === range.value)?.label)
</script>

<template>
  <Spinner v-if="!summary.data.value" />
  <template v-else>
    <PageHeader title="Visão geral">
      <template #subtitle>
        <span class="inline-flex items-center gap-1.5"><span class="pulse-ring relative h-2 w-2 rounded-full bg-ok text-ok" /> Monitoramento ativo · atualiza a cada 15s</span>
      </template>
    </PageHeader>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
      <component :is="s.to ? 'RouterLink' : 'div'" v-for="s in stats" :key="s.label" :to="s.to">
        <div class="card group h-full p-4 transition hover:border-slate-700">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted">{{ s.label }}</span>
            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg" :class="tones[s.tone]"><component :is="s.icon" class="h-4 w-4" /></span>
          </div>
          <div class="mt-3 text-2xl font-semibold tracking-tight text-white tabular-nums">{{ s.value }}</div>
          <div v-if="s.hint" class="mt-0.5 text-[11px] text-muted">{{ s.hint }}</div>
        </div>
      </component>
    </div>

    <Card v-if="summary.data.value.attention.length" class="mt-6 border-bad/30" body-class="">
      <template #title><span class="flex items-center gap-2"><AlertTriangle class="h-4 w-4 text-bad" /> Precisa de atenção ({{ summary.data.value.attention.length }})</span></template>
      <ul class="divide-y divide-line">
        <li v-for="a in summary.data.value.attention" :key="a.id">
          <RouterLink :to="`/lojas/${a.id}`" class="flex flex-col gap-1 px-4 py-3 transition hover:bg-white/[0.02] sm:flex-row sm:items-center sm:gap-4">
            <StatusBadge :status="a.status" />
            <div class="min-w-0 flex-1">
              <div class="truncate text-sm font-medium text-white">{{ a.name }} <span class="font-normal text-muted">· {{ a.client_name }}</span></div>
              <div class="truncate text-xs text-muted">{{ a.status_reason }}</div>
            </div>
            <div class="text-xs text-muted">desde {{ timeAgo(a.status_changed_at).replace('há ', '') }}</div>
          </RouterLink>
        </li>
      </ul>
    </Card>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
      <div class="space-y-6 xl:col-span-2">
        <Card title="Disponibilidade">
          <template #actions><Segmented v-model="range" :options="RANGE_OPTIONS" /></template>
          <UptimeChart v-if="series.data.value" :data="series.data.value" :range="range" />
          <Spinner v-else />
        </Card>
        <Card title="Desempenho (tempo de resposta)">
          <template #actions><span class="text-xs text-muted">média e pico · {{ rangeLabel }}</span></template>
          <ResponseChart v-if="series.data.value" :data="series.data.value" :range="range" />
          <Spinner v-else />
        </Card>
      </div>
      <Card title="Atividades recentes" body-class="max-h-[560px] overflow-y-auto">
        <EventFeed v-if="events.data.value" :events="events.data.value" />
        <Empty v-else-if="events.error.value">Erro ao carregar</Empty>
        <Spinner v-else />
      </Card>
    </div>
  </template>
</template>
