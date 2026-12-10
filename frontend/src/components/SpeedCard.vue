<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { Line } from 'vue-chartjs'
import { ExternalLink, Gauge, Monitor, RefreshCw, Smartphone } from 'lucide-vue-next'
import Card from './Card.vue'
import Empty from './Empty.vue'
import KV from './KV.vue'
import Segmented from './Segmented.vue'
import Spinner from './Spinner.vue'
import SpeedScore from './SpeedScore.vue'
import { baseOptions, fullLabel, tickLabel } from './charts'
import { api, type SpeedInfo, type SpeedMetric } from '../lib/api'
import { fmtDateTime, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const props = defineProps<{ storeId: number; url: string }>()
const strategy = ref<'mobile' | 'desktop'>('mobile')
const info = usePoll(() => api.get<SpeedInfo>(`/stores/${props.storeId}/pagespeed`), 0)
const running = ref(false)
const runError = ref<string | null>(null)
let timers: ReturnType<typeof setTimeout>[] = []
onBeforeUnmount(() => timers.forEach(clearTimeout))

async function runNow() {
  runError.value = null
  try {
    await api.post(`/stores/${props.storeId}/pagespeed`)
    running.value = true
    // o Google leva de 20 segundos a 1 minuto por análise
    timers = [20, 40, 60, 90, 120].map((s, i, a) => setTimeout(async () => { await info.reload(); if (i === a.length - 1) running.value = false }, s * 1000))
  } catch (e) {
    runError.value = (e as Error).message
  }
}

const r = computed(() => info.data.value?.latest[strategy.value] ?? null)
const LEVEL: Record<string, string> = { good: 'Boa', average: 'Precisa melhorar', poor: 'Ruim', unknown: '—' }
const LEVEL_TONE: Record<string, string> = { good: 'text-green-300', average: 'text-yellow-300', poor: 'text-red-300', unknown: 'text-muted' }

// Nome simples de cada métrica (o que o cliente sente)
const METRICS: { key: 'lcp' | 'fcp' | 'tbt' | 'cls' | 'si'; label: string; hint: string }[] = [
  { key: 'fcp', label: 'Primeira coisa aparece', hint: 'First Contentful Paint (FCP): quando aparece o primeiro texto ou imagem' },
  { key: 'lcp', label: 'Conteúdo principal aparece', hint: 'Largest Contentful Paint (LCP): quando aparece a maior imagem ou bloco de texto. Bom: até 2,5 s' },
  { key: 'tbt', label: 'Tempo travado', hint: 'Total Blocking Time (TBT): quanto tempo a página fica sem responder a cliques enquanto carrega' },
  { key: 'cls', label: 'Página "pulando"', hint: 'Cumulative Layout Shift (CLS): quanto o conteúdo se mexe sozinho enquanto carrega. Bom: até 0,1' },
  { key: 'si', label: 'Velocidade de exibição', hint: 'Speed Index: quão rápido a página fica visível por completo' },
]
const metricTone = (m?: SpeedMetric) => (m?.score == null ? 'text-slate-100' : m.score >= 0.9 ? 'text-green-300' : m.score >= 0.5 ? 'text-yellow-300' : 'text-red-300')

const FIELD_LABEL: Record<string, string> = { FAST: 'Rápida', AVERAGE: 'Média', SLOW: 'Lenta' }
const FIELD_TONE: Record<string, string> = { FAST: 'text-green-300', AVERAGE: 'text-yellow-300', SLOW: 'text-red-300' }
const fieldValue = (k: string, v: number) => (k === 'cls' ? v.toFixed(2).replace('.', ',') : v >= 1000 ? `${(v / 1000).toFixed(1).replace('.', ',')} s` : `${v} ms`)

const savings = (ms: number | null, kb: number | null) =>
  [ms ? `economiza ~${(ms / 1000).toFixed(1).replace('.', ',')} s` : null, kb ? `${kb >= 1024 ? `${(kb / 1024).toFixed(1).replace('.', ',')} MB` : `${kb} KB`} a menos` : null].filter(Boolean).join(' · ')

const history = computed(() => (info.data.value?.history ?? []).filter((h) => h.strategy === strategy.value))
const chartData = computed(() => ({
  labels: history.value.map((h) => h.checked_at),
  datasets: [{ label: 'Nota', data: history.value.map((h) => h.score), borderColor: '#3b82f6', borderWidth: 2, tension: 0.3, pointRadius: 2, pointBackgroundColor: '#3b82f6' }],
}))
const chartOptions = {
  ...baseOptions,
  scales: {
    x: { ...baseOptions.scales.x, ticks: { ...baseOptions.scales.x.ticks, callback(this: any, v: any) { return tickLabel('30d')(this.getLabelForValue(v)) } } },
    y: { ...baseOptions.scales.y, min: 0, max: 100, ticks: { stepSize: 25 } },
  },
  plugins: { ...baseOptions.plugins, tooltip: { ...baseOptions.plugins.tooltip, callbacks: { title: (i: any[]) => fullLabel(i[0].label), label: (i: any) => ` Nota: ${i.raw}` } } },
}
const psiLink = computed(() => `https://pagespeed.web.dev/analysis?url=${encodeURIComponent(props.url)}&form_factor=${strategy.value}`)
</script>

<template>
  <Card>
    <template #title><span class="flex items-center gap-2"><Gauge class="h-4 w-4 text-blue-400" /> Velocidade da loja (nota do Google)</span></template>
    <template #actions>
      <div class="flex items-center gap-2">
        <Segmented v-model="strategy" :options="[{ value: 'mobile', label: 'Celular' }, { value: 'desktop', label: 'Computador' }]" />
        <button v-if="info.data.value?.configured" class="btn-ghost" :disabled="running" @click="runNow"><RefreshCw class="h-4 w-4" :class="running ? 'animate-spin' : ''" /> Analisar agora</button>
      </div>
    </template>

    <Spinner v-if="!info.data.value" />
    <template v-else>
      <div v-if="!info.data.value.configured" class="mb-4 rounded-lg border border-warn/30 bg-warn/10 px-3 py-2 text-sm text-yellow-200">
        A análise de velocidade está desligada. Falta colocar a chave do Google em <code>PAGESPEED_API_KEY</code> no <code>.env</code> do servidor (veja o README).
      </div>
      <div v-if="running" class="mb-4 rounded-lg border border-brand/30 bg-brand/10 px-3 py-2 text-sm text-blue-200">Análise pedida. O Google leva até 1 minuto para cada uma (celular e computador).</div>
      <div v-if="runError" class="mb-4 rounded-lg border border-bad/30 bg-bad/10 px-3 py-2 text-sm text-red-200">{{ runError }}</div>

      <Empty v-if="!r">Esta loja ainda não foi analisada. A análise roda sozinha uma vez por dia.</Empty>
      <div v-else-if="r.error" class="rounded-lg border border-bad/30 bg-bad/10 px-3 py-2 text-sm text-red-200">
        Última análise ({{ fmtDateTime(r.checked_at) }}) falhou: {{ r.error }}
      </div>
      <div v-else class="grid gap-6 lg:grid-cols-[260px_1fr]">
        <div>
          <div class="flex items-center gap-4">
            <SpeedScore :score="r.score" />
            <div>
              <div class="text-lg font-semibold" :class="LEVEL_TONE[r.level]">{{ LEVEL[r.level] }}</div>
              <div class="text-xs text-muted">{{ strategy === 'mobile' ? 'no celular' : 'no computador' }} · {{ timeAgo(r.checked_at) }}</div>
              <a :href="psiLink" target="_blank" rel="noreferrer noopener" class="mt-1 inline-flex items-center gap-1 text-xs text-blue-300 hover:underline">ver no Google <ExternalLink class="h-3 w-3" /></a>
            </div>
          </div>
          <div class="mt-4 divide-y divide-line">
            <KV v-for="m in METRICS" :key="m.key" :label="m.label">
              <span :title="m.hint" class="cursor-help tabular-nums" :class="metricTone(r.metrics?.[m.key])">{{ r.metrics?.[m.key]?.display ?? '—' }}</span>
            </KV>
          </div>
          <div v-if="r.field" class="mt-4 rounded-lg border border-line p-3">
            <div class="text-xs font-medium text-slate-200">Visitantes reais (últimos 28 dias)</div>
            <div class="mb-1 text-[11px] text-muted">{{ r.field.origin_fallback ? 'média do site inteiro' : 'desta página' }}, dados do Chrome</div>
            <template v-for="(label, k) in { lcp: 'Conteúdo principal', inp: 'Resposta ao clique', cls: 'Página pulando' }" :key="k">
              <KV v-if="r.field[k]" :label="label"><span :class="FIELD_TONE[r.field[k]!.category ?? '']">{{ fieldValue(k, r.field[k]!.value) }} · {{ FIELD_LABEL[r.field[k]!.category ?? ''] ?? '—' }}</span></KV>
            </template>
          </div>
        </div>

        <div class="min-w-0">
          <div class="mb-2 flex items-center gap-2 text-sm font-medium text-slate-100">
            <component :is="strategy === 'mobile' ? Smartphone : Monitor" class="h-4 w-4 text-muted" /> O que melhorar (do mais importante para o menos)
          </div>
          <Empty v-if="!r.suggestions?.length">Nada importante para corrigir. 🎉</Empty>
          <ol v-else class="space-y-2">
            <li v-for="(t, i) in r.suggestions" :key="t.id" class="rounded-lg border border-line px-3 py-2">
              <div class="flex items-start justify-between gap-3">
                <div class="text-sm text-white"><span class="mr-1 text-muted">{{ i + 1 }}.</span> {{ t.title }}</div>
                <span v-if="t.savings_ms || t.savings_kb" class="shrink-0 rounded-full bg-warn/10 px-2 py-0.5 text-[11px] text-yellow-300">{{ savings(t.savings_ms, t.savings_kb) }}</span>
              </div>
              <div class="mt-1 line-clamp-3 text-xs text-muted">{{ t.description }}<a v-if="t.link" :href="t.link" target="_blank" rel="noreferrer noopener" class="ml-1 text-blue-300 hover:underline">Saiba mais</a></div>
            </li>
          </ol>
        </div>
      </div>

      <div v-if="history.length > 1" class="mt-6">
        <div class="mb-2 text-xs text-muted">Nota nos últimos 90 dias</div>
        <div style="height: 160px"><Line :data="chartData" :options="chartOptions as any" /></div>
      </div>
    </template>
  </Card>
</template>
