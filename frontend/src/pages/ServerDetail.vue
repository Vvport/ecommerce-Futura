<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Line } from 'vue-chartjs'
import { KeyRound, ShieldAlert, Trash2 } from 'lucide-vue-next'
import AgentInstall from '../components/AgentInstall.vue'
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import Modal from '../components/Modal.vue'
import PageHeader from '../components/PageHeader.vue'
import Segmented from '../components/Segmented.vue'
import ServerStatusBadge from '../components/ServerStatusBadge.vue'
import Spinner from '../components/Spinner.vue'
import { baseOptions, fullLabel, tickLabel } from '../components/charts'
import { api, type IpCount, type ServerDetail, type ServerPoint } from '../lib/api'
import { useAuth } from '../lib/auth'
import { fmtDateTime, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const id = Number(useRoute().params.id)
const router = useRouter()
const { isAdmin } = useAuth()
const hours = ref('24')
const srv = usePoll(() => api.get<ServerDetail>(`/servers/${id}`), 15000)
const series = usePoll(() => api.get<ServerPoint[]>(`/servers/${id}/series?hours=${hours.value}`), 60000, [hours])

const s = computed(() => srv.data.value)
const last = computed(() => s.value?.last ?? null)
const open = computed(() => (s.value?.findings ?? []).filter((f) => !f.ended_at))
const past = computed(() => (s.value?.findings ?? []).filter((f) => f.ended_at).slice(0, 15))
const cpu = computed(() => (last.value?.load1 != null && last.value?.cpus ? Math.round((100 * last.value.load1) / last.value.cpus) : null))
const tone = (v: number | null | undefined, warn: number, bad: number) => (v == null ? 'text-white' : v >= bad ? 'text-red-300' : v >= warn ? 'text-yellow-300' : 'text-white')

const chartData = computed(() => {
  const d = series.data.value ?? []
  return {
    labels: d.map((p) => p.time),
    datasets: [
      { label: 'Acessos/min', data: d.map((p) => p.rpm), borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,0.12)', fill: true, borderWidth: 2, tension: 0.25, pointRadius: 0 },
      { label: 'Pico', data: d.map((p) => p.max_rpm), borderColor: 'rgba(148,163,184,0.5)', borderDash: [4, 4], borderWidth: 1, tension: 0.25, pointRadius: 0 },
    ],
  }
})
const chartOptions = computed(() => ({
  ...baseOptions,
  scales: { ...baseOptions.scales, x: { ...baseOptions.scales.x, ticks: { ...baseOptions.scales.x.ticks, callback(this: any, v: any) { return tickLabel(Number(hours.value) <= 24 ? '24h' : '7d')(this.getLabelForValue(v)) } } }, y: { ...baseOptions.scales.y, beginAtZero: true } },
  plugins: { ...baseOptions.plugins, tooltip: { ...baseOptions.plugins.tooltip, callbacks: { title: (i: any[]) => fullLabel(i[0].label) } } },
}))

const newToken = ref<string | null>(null)
async function regenerate() {
  if (!window.confirm('Gerar um token novo? O agente instalado para de funcionar até você trocar o token no agent.ini.')) return
  newToken.value = (await api.post<{ token: string }>(`/servers/${id}/token`)).token
}
async function remove() {
  if (!window.confirm(`Excluir "${s.value?.name}" e todo o histórico?`)) return
  await api.del(`/servers/${id}`)
  router.push('/servidores')
}
const ipLine = (l?: IpCount[]) => l ?? []
</script>

<template>
  <Spinner v-if="!s" />
  <template v-else>
    <PageHeader>
      <template #title><span class="flex items-center gap-3">{{ s.name }} <ServerStatusBadge :status="s.status" /></span></template>
      <template #subtitle>{{ s.hostname ?? 'Agente ainda não conectou' }}<template v-if="s.last_report_at"> · último sinal {{ timeAgo(s.last_report_at) }}</template><template v-if="s.agent_version"> · agente v{{ s.agent_version }}</template></template>
      <template #actions>
        <template v-if="isAdmin">
          <button class="btn-ghost" @click="regenerate"><KeyRound class="h-4 w-4" /> Novo token</button>
          <button class="btn-ghost" @click="remove"><Trash2 class="h-4 w-4" /> Excluir</button>
        </template>
      </template>
    </PageHeader>

    <div v-if="!s.last_report_at" class="mb-6 rounded-lg border border-brand/30 bg-brand/10 px-4 py-3 text-sm text-blue-200">
      Esperando o agente mandar o primeiro sinal. Se já passou mais de 2 minutos, confira no servidor o arquivo <code>/var/log/monitorly-agent.log</code>.
      <template v-if="isAdmin"> Perdeu o token? Clique em "Novo token".</template>
    </div>

    <!-- Problemas abertos -->
    <div v-if="open.length" class="mb-6 space-y-3">
      <div v-for="f in open" :key="f.id" class="rounded-lg border px-4 py-3" :class="f.level === 'critical' ? 'border-bad/40 bg-bad/10' : 'border-warn/30 bg-warn/10'">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div class="flex items-center gap-2 font-semibold" :class="f.level === 'critical' ? 'text-red-200' : 'text-yellow-200'"><ShieldAlert class="h-5 w-5" /> {{ f.label }}</div>
          <div class="text-xs text-muted">começou {{ timeAgo(f.started_at) }} ({{ fmtDateTime(f.started_at) }}) · visto {{ f.seen_count }}x</div>
        </div>
        <p class="mt-1 text-sm text-slate-200">{{ f.message }}</p>
      </div>
      <p class="text-xs text-muted">Cada problema fecha sozinho depois de 5 minutos sem aparecer. Para bloquear um IP, use o firewall do servidor ou o Cloudflare.</p>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-6">
      <div class="card p-4"><div class="text-xs text-muted">Acessos por minuto</div><div class="mt-2 text-2xl font-semibold text-white tabular-nums">{{ last?.rpm ?? '—' }}</div></div>
      <div class="card p-4"><div class="text-xs text-muted">IPs diferentes</div><div class="mt-2 text-2xl font-semibold text-white tabular-nums">{{ last?.unique_ips ?? '—' }}</div></div>
      <div class="card p-4"><div class="text-xs text-muted">Erros do servidor (5xx)</div><div class="mt-2 text-2xl font-semibold tabular-nums" :class="last?.s5xx ? 'text-yellow-300' : 'text-white'">{{ last?.s5xx ?? '—' }}</div></div>
      <div class="card p-4"><div class="text-xs text-muted">Uso de CPU</div><div class="mt-2 text-2xl font-semibold tabular-nums" :class="tone(cpu, 100, 200)">{{ cpu != null ? `${cpu}%` : '—' }}</div><div class="text-xs text-muted">{{ last?.cpus ? `${last.cpus} CPU(s)` : '' }}</div></div>
      <div class="card p-4"><div class="text-xs text-muted">Memória</div><div class="mt-2 text-2xl font-semibold tabular-nums" :class="tone(last?.mem_used_pct, 85, 95)">{{ last?.mem_used_pct != null ? `${Math.round(last.mem_used_pct)}%` : '—' }}</div></div>
      <div class="card p-4"><div class="text-xs text-muted">Disco</div><div class="mt-2 text-2xl font-semibold tabular-nums" :class="tone(last?.disk_used_pct, 80, 90)">{{ last?.disk_used_pct != null ? `${Math.round(last.disk_used_pct)}%` : '—' }}</div></div>
    </div>

    <Card class="mt-6" title="Acessos por minuto">
      <template #actions><Segmented v-model="hours" :options="[{ value: '6', label: '6 horas' }, { value: '24', label: '24 horas' }, { value: '168', label: '7 dias' }]" /></template>
      <Spinner v-if="!series.data.value" />
      <Empty v-else-if="!series.data.value.length">Sem dados ainda.</Empty>
      <div v-else style="height: 260px"><Line :data="chartData" :options="chartOptions as any" /></div>
    </Card>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
      <Card title="IPs que mais acessaram (último minuto)" body-class="">
        <Empty v-if="!ipLine(last?.top_ips).length">Nada ainda.</Empty>
        <ul v-else class="divide-y divide-line font-mono text-xs">
          <li v-for="x in ipLine(last?.top_ips)" :key="x.ip" class="flex justify-between px-4 py-2"><span class="text-slate-200">{{ x.ip }}</span><span class="text-muted">{{ x.count }}</span></li>
        </ul>
      </Card>
      <Card title="Tentativas de login" body-class="">
        <template #actions><span class="text-xs text-muted">{{ last?.login_posts ?? 0 }} no último minuto</span></template>
        <Empty v-if="!ipLine(last?.login_top).length">Nenhuma.</Empty>
        <ul v-else class="divide-y divide-line font-mono text-xs">
          <li v-for="x in ipLine(last?.login_top)" :key="x.ip" class="flex justify-between px-4 py-2"><span class="text-slate-200">{{ x.ip }}</span><span class="text-muted">{{ x.count }}</span></li>
        </ul>
      </Card>
      <Card title="Varredura / tentativas de ataque" body-class="">
        <template #actions><span class="text-xs text-muted">{{ last?.scans ?? 0 }} no último minuto</span></template>
        <Empty v-if="!ipLine(last?.scan_top).length">Nenhuma.</Empty>
        <template v-else>
          <ul class="divide-y divide-line font-mono text-xs">
            <li v-for="x in ipLine(last?.scan_top)" :key="x.ip" class="flex justify-between px-4 py-2"><span class="text-slate-200">{{ x.ip }}</span><span class="text-muted">{{ x.count }}</span></li>
          </ul>
          <div class="border-t border-line px-4 py-2 font-mono text-[11px] text-muted">
            <div v-for="(e, i) in last?.scan_examples ?? []" :key="i" class="truncate">{{ e }}</div>
          </div>
        </template>
      </Card>
    </div>

    <Card class="mt-6" title="Histórico de problemas" body-class="">
      <Empty v-if="!past.length">Nenhum problema anterior.</Empty>
      <ul v-else class="divide-y divide-line">
        <li v-for="f in past" :key="f.id" class="px-4 py-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-sm font-medium" :class="f.level === 'critical' ? 'text-red-300' : 'text-yellow-300'">{{ f.label }}</span>
            <span class="text-xs text-muted">{{ fmtDateTime(f.started_at) }} até {{ fmtDateTime(f.ended_at) }}</span>
          </div>
          <div class="mt-0.5 line-clamp-2 text-xs text-muted">{{ f.message }}</div>
        </li>
      </ul>
    </Card>

    <Modal v-if="newToken" title="Novo token do agente" wide @close="newToken = null">
      <AgentInstall :token="newToken" />
    </Modal>
  </template>
</template>
