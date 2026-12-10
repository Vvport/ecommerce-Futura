<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { ExternalLink, Globe2, Lock, RefreshCw, Settings2 } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import ContentCard from '../components/ContentCard.vue'
import Empty from '../components/Empty.vue'
import IncidentBadge from '../components/IncidentBadge.vue'
import KV from '../components/KV.vue'
import LocationsCard from '../components/LocationsCard.vue'
import PageHeader from '../components/PageHeader.vue'
import ResponseChart from '../components/ResponseChart.vue'
import Segmented from '../components/Segmented.vue'
import SeverityBadge from '../components/SeverityBadge.vue'
import SpeedCard from '../components/SpeedCard.vue'
import Spinner from '../components/Spinner.vue'
import StatusBadge from '../components/StatusBadge.vue'
import StatusDot from '../components/StatusDot.vue'
import StoreConfigDialog from '../components/StoreConfigDialog.vue'
import Timeline from '../components/Timeline.vue'
import { RANGE_HOURS, RANGE_OPTIONS, type Segment } from '../components/ranges'
import { api, type Check, type Incident, type SeriesPoint, type Store, type VoteSummary } from '../lib/api'
import { useAuth } from '../lib/auth'
import { daysUntil, ERROR_LABELS, fmtDate, fmtDateTime, fmtDuration, fmtMs, fmtPct, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

interface DomainInfo { domain: string | null; resolves: boolean; expires_at: string | null; registrar: string | null; status: string; error: string | null }

const id = Number(useRoute().params.id)
const range = ref('24h')
const problemsOnly = ref(false)
const editing = ref(false)
const checkRequested = ref(false)
const { isAdmin } = useAuth()

const store = usePoll(() => api.get<Store & { incidents: Incident[] }>(`/stores/${id}`), 10000)
const series = usePoll(() => api.get<SeriesPoint[]>(`/stores/${id}/series?range=${range.value}`), 60000, [range])
const timeline = usePoll(() => api.get<Segment[]>(`/stores/${id}/timeline?range=${range.value}`), 30000, [range])
const checks = usePoll(() => api.get<Check[]>(`/stores/${id}/checks?limit=100${problemsOnly.value ? '&problems=1' : ''}`), 15000, [problemsOnly])
// verificação do domínio em tempo real ao abrir a página
const domain = usePoll(() => api.get<DomainInfo>(`/stores/${id}/domain`))

async function checkNow() {
  await api.post(`/stores/${id}/check-now`)
  checkRequested.value = true
  setTimeout(() => store.reload(), 6000)
  setTimeout(() => { store.reload(); checks.reload(); checkRequested.value = false }, 20000)
}

const s = computed(() => store.data.value)
// votação entre locais gravada na verificação (quando havia sondas)
function voteText(c: Check) {
  if (!c.votes) return ''
  const v = (typeof c.votes === 'string' ? JSON.parse(c.votes) : c.votes) as VoteSummary
  return v.total > 1 ? ` · ${v.offline}/${v.total} locais fora` : ''
}
const sslDays = computed(() => daysUntil(s.value?.ssl_valid_to))
const domainView = computed(() => {
  const st = domain.data.value?.status ?? s.value?.domain_status ?? 'unknown'
  const tone =
    st === 'ok' ? 'text-green-300 bg-ok/10 ring-ok/25' : st === 'expiring' ? 'text-yellow-300 bg-warn/10 ring-warn/25' : st === 'unknown' ? 'text-slate-300 bg-white/5 ring-white/10' : 'text-red-300 bg-bad/10 ring-bad/30'
  const label = ({ ok: 'Domínio válido', expiring: 'Domínio perto de vencer', expired: 'Domínio vencido', unresolved: 'Domínio não resolve', unknown: 'Não verificado' } as Record<string, string>)[st] ?? st
  const days = daysUntil(domain.data.value?.expires_at ?? s.value?.domain_expires_at)
  return { st, tone, label, days }
})
</script>

<template>
  <Spinner v-if="!s" />
  <template v-else>
    <PageHeader>
      <template #title><span class="flex items-center gap-3"><StatusDot :status="s.status" /> {{ s.name }}</span></template>
      <template #subtitle>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
          <a :href="s.url" target="_blank" rel="noreferrer noopener" class="inline-flex items-center gap-1 text-blue-300 hover:underline">{{ s.url }} <ExternalLink class="h-3 w-3" /></a>
          <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset" :class="domainView.tone">
            <Globe2 class="h-3.5 w-3.5" />
            {{ domain.loading.value ? 'Verificando domínio…' : domainView.label }}
            <span v-if="domainView.days != null && domainView.st !== 'unresolved'" class="opacity-70">· vence em {{ domainView.days }} dias</span>
            <button title="Verificar de novo" class="ml-0.5 opacity-60 hover:opacity-100" @click="domain.reload()"><RefreshCw class="h-3 w-3" :class="domain.loading.value ? 'animate-spin' : ''" /></button>
          </span>
        </div>
      </template>
      <template #actions>
        <button class="btn-ghost" :disabled="checkRequested" @click="checkNow"><RefreshCw class="h-4 w-4" :class="checkRequested ? 'animate-spin' : ''" /> Verificar agora</button>
        <button v-if="isAdmin" class="btn-ghost" @click="editing = true"><Settings2 class="h-4 w-4" /> Configurar</button>
      </template>
    </PageHeader>
    <div v-if="checkRequested" class="mb-4 rounded-lg border border-brand/30 bg-brand/10 px-3 py-2 text-sm text-blue-200">Verificação pedida. O resultado aparece em alguns segundos.</div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
      <div class="card p-4"><div class="text-xs text-muted">Status</div><div class="mt-2"><StatusBadge :status="s.status" /></div><div class="mt-2 line-clamp-2 text-xs text-muted">{{ s.status_reason }}</div></div>
      <div class="card p-4"><div class="text-xs text-muted">Tempo de resposta atual</div><div class="mt-2 text-2xl font-semibold text-white tabular-nums">{{ fmtMs(s.last_response_ms) }}</div><div class="text-xs text-muted">limite {{ fmtMs(s.slow_threshold_ms) }}</div></div>
      <div class="card p-4"><div class="text-xs text-muted">Disponibilidade 24h</div><div class="mt-2 text-2xl font-semibold text-white tabular-nums">{{ fmtPct(s.uptime_24h) }}</div></div>
      <div class="card p-4"><div class="text-xs text-muted">Código HTTP</div><div class="mt-2 text-2xl font-semibold text-white tabular-nums">{{ s.last_http_code ?? '—' }}</div></div>
      <div class="card col-span-2 p-4 lg:col-span-1"><div class="text-xs text-muted">Última verificação</div><div class="mt-2 text-lg font-semibold text-white">{{ timeAgo(s.last_check_at) }}</div><div class="text-xs text-muted">{{ fmtDateTime(s.last_check_at) }} · a cada {{ s.interval_minutes }} min<template v-if="!s.active"> · PAUSADO</template></div></div>
    </div>

    <LocationsCard class="mt-6" :store-id="id" />

    <Card class="mt-6" title="Linha do tempo">
      <template #actions><Segmented v-model="range" :options="RANGE_OPTIONS" /></template>
      <Timeline v-if="timeline.data.value" :segments="timeline.data.value" :hours="RANGE_HOURS[range]" />
      <Spinner v-else />
    </Card>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
      <Card class="xl:col-span-2" title="Gráfico de desempenho">
        <template #actions><span class="text-xs text-muted">tempo médio e pico</span></template>
        <ResponseChart v-if="series.data.value" :data="series.data.value" :range="range" :height="300" />
        <Spinner v-else />
      </Card>
      <div class="space-y-6">
        <Card body-class="divide-y divide-line px-4 py-1">
          <template #title><span class="flex items-center gap-2"><Lock class="h-4 w-4 text-blue-400" /> Certificado SSL</span></template>
          <KV label="Situação">
            <span v-if="s.ssl_error" class="text-red-300">{{ s.ssl_error }}</span>
            <template v-else-if="sslDays == null">—</template>
            <span v-else-if="sslDays < 0" class="text-red-300">Vencido</span>
            <span v-else-if="sslDays <= 15" class="text-yellow-300">Vence em {{ sslDays }} dias</span>
            <span v-else class="text-green-300">Válido ({{ sslDays }} dias)</span>
          </KV>
          <KV label="Válido até">{{ fmtDate(s.ssl_valid_to) }}</KV>
          <KV label="Emitido por">{{ s.ssl_issuer ?? '—' }}</KV>
          <KV label="Domínio do certificado">{{ s.ssl_subject ?? '—' }}</KV>
          <KV label="Verificado">{{ timeAgo(s.ssl_checked_at) }}</KV>
        </Card>
        <Card title="Informações" body-class="divide-y divide-line px-4 py-1">
          <KV label="Cliente"><RouterLink :to="`/clientes/${s.client_id}`" class="text-blue-300 hover:underline">{{ s.client_name }}</RouterLink></KV>
          <KV label="Domínio">{{ s.domain_name ?? '—' }}</KV>
          <KV label="Domínio expira">{{ fmtDate(s.domain_expires_at) }}</KV>
          <KV label="Registrador">{{ s.domain_registrar ?? '—' }}</KV>
          <KV label="Origem do cadastro">{{ s.source === 'sync' ? 'Sistema interno' : 'Manual' }}</KV>
        </Card>
      </div>
    </div>

    <ContentCard class="mt-6" :store-id="id" />

    <SpeedCard class="mt-6" :store-id="id" :url="s.url" />

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
      <Card title="Incidentes relacionados" body-class="">
        <Empty v-if="!s.incidents.length">Nenhum incidente registrado.</Empty>
        <ul v-else class="divide-y divide-line">
          <li v-for="i in s.incidents" :key="i.id">
            <RouterLink :to="`/incidentes/${i.id}`" class="flex items-center gap-3 px-4 py-3 hover:bg-white/[0.02]">
              <SeverityBadge :severity="i.severity" />
              <div class="min-w-0 flex-1">
                <div class="truncate text-sm text-white">#{{ i.id }} · {{ ERROR_LABELS[i.type] ?? i.type }}</div>
                <div class="text-xs text-muted">{{ fmtDateTime(i.started_at) }} · {{ i.recovered_at ? fmtDuration(i.duration_seconds) : 'em andamento' }}</div>
              </div>
              <IncidentBadge :status="i.status" />
            </RouterLink>
          </li>
        </ul>
      </Card>
      <Card title="Histórico de verificações (logs)" body-class="max-h-[460px] overflow-auto">
        <template #actions><label class="flex items-center gap-2 text-xs text-muted"><input v-model="problemsOnly" type="checkbox" class="accent-blue-500" /> só erros</label></template>
        <Spinner v-if="!checks.data.value" />
        <Empty v-else-if="!checks.data.value.length">Nenhuma verificação.</Empty>
        <table v-else class="w-full min-w-[520px]">
          <thead class="sticky top-0 bg-panel"><tr class="border-b border-line"><th class="th">Horário</th><th class="th">Status</th><th class="th">HTTP</th><th class="th text-right">Tempo</th><th class="th">Detalhe</th></tr></thead>
          <tbody class="divide-y divide-line font-mono text-xs">
            <tr v-for="c in checks.data.value" :key="c.id">
              <td class="px-4 py-2 whitespace-nowrap text-muted">{{ fmtDateTime(c.checked_at) }}</td>
              <td class="px-4 py-2"><StatusDot :status="c.status" :pulse="false" /></td>
              <td class="px-4 py-2">{{ c.http_code ?? '—' }}</td>
              <td class="whitespace-nowrap px-4 py-2 text-right">{{ fmtMs(c.response_ms) }}</td>
              <td class="max-w-[260px] truncate px-4 py-2 font-sans text-muted" :title="c.error_message ?? ''">{{ c.error_message ?? 'OK' }}{{ c.attempts > 1 ? ` · ${c.attempts} tentativas` : '' }}{{ voteText(c) }}</td>
            </tr>
          </tbody>
        </table>
      </Card>
    </div>
    <StoreConfigDialog v-if="editing" :store="s" @close="editing = false" @saved="store.reload()" />
  </template>
</template>
