<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { Activity, ArrowDownLeft, ArrowUpRight, Globe, RefreshCw, ShieldCheck } from 'lucide-vue-next'
import { fmtDate, fmtDateTime, timeAgo } from '../lib/format'

type Tone = 'ok' | 'warn' | 'bad' | 'none'
interface Expiry { state: 'ok' | 'expiring' | 'expired' | 'unknown' | 'invalid' | 'none'; expiresAt: string | null; daysLeft: number | null; checkedAt: string | null }
interface Side { status: 'ok' | 'atrasado' | 'parado' | 'desconhecido'; lastAt: string | null; pending: number | null }
interface StoreStatus { name: string; site: string; domain: Expiry & { name: string }; ssl: Expiry; replication: { send: Side; receive: Side } }
interface Data { client: string; generatedAt: string; stores: StoreStatus[] }

const token = location.pathname.split('/')[2] ?? ''
const data = ref<Data | null>(null)
const error = ref<string | null>(null)

async function load() {
  try {
    const r = await fetch(`/api/public/status/${encodeURIComponent(token)}`, { headers: { Accept: 'application/json' } })
    if (r.status === 404) throw new Error('Este link não existe ou foi desativado. Peça um link novo para o suporte da Futura Sistemas.')
    if (r.status === 429) throw new Error('Muitos acessos seguidos. Aguarde um minuto e atualize a página.')
    if (!r.ok) throw new Error('Não foi possível carregar agora. Tente de novo em alguns minutos.')
    data.value = await r.json()
    error.value = null
  } catch (e) {
    error.value = e instanceof TypeError ? 'Sem conexão. Tente de novo em alguns minutos.' : (e as Error).message
  }
}

let timer: number | undefined
onMounted(() => {
  document.title = 'Status da sua loja · Futura Sistemas'
  const robots = document.createElement('meta')
  robots.name = 'robots'
  robots.content = 'noindex, nofollow'
  document.head.appendChild(robots)
  load()
  timer = window.setInterval(load, 60000)
})
onUnmounted(() => clearInterval(timer))

const days = (n: number | null) => (n === 1 ? '1 dia' : `${n} dias`)

function domainInfo(d: StoreStatus['domain']): { tone: Tone; label: string; detail: string } {
  const date = fmtDate(d.expiresAt)
  switch (d.state) {
    case 'ok': return { tone: 'ok', label: 'Em dia', detail: `Vence em ${date} (faltam ${days(d.daysLeft)})` }
    case 'expiring': return { tone: 'warn', label: 'Vence em breve', detail: d.daysLeft! <= 0 ? `Vence hoje (${date}). Renove para a loja não sair do ar.` : `Vence em ${date} (faltam ${days(d.daysLeft)}). Renove para a loja não sair do ar.` }
    case 'expired': return { tone: 'bad', label: 'Expirado', detail: `Venceu em ${date}. Renove o domínio o quanto antes.` }
    default: return { tone: 'none', label: 'Sem informação', detail: 'Ainda não conseguimos consultar a data de vencimento.' }
  }
}

function sslInfo(s: Expiry): { tone: Tone; label: string; detail: string } {
  const date = fmtDate(s.expiresAt)
  switch (s.state) {
    case 'ok': return { tone: 'ok', label: 'Válido', detail: `Válido até ${date} (faltam ${days(s.daysLeft)})` }
    case 'expiring': return { tone: 'warn', label: 'Vence em breve', detail: `Válido até ${date} (faltam ${days(s.daysLeft)})` }
    case 'expired': return { tone: 'bad', label: 'Vencido', detail: `Venceu em ${date}. Os navegadores mostram aviso de site inseguro.` }
    case 'invalid': return { tone: 'bad', label: 'Com problema', detail: 'Os navegadores não aceitam o certificado. Fale com o suporte.' }
    case 'none': return { tone: 'bad', label: 'Sem HTTPS', detail: 'A loja não usa conexão segura (cadeado).' }
    default: return { tone: 'none', label: 'Sem informação', detail: 'Ainda não verificado.' }
  }
}

function sideInfo(r: Side): { tone: Tone; label: string; detail: string } {
  const parts: string[] = []
  if (r.lastAt) parts.push(`Última sincronização ${timeAgo(r.lastAt)}`)
  if (r.pending != null) parts.push(r.pending === 0 ? 'nada na fila' : `${r.pending} na fila`)
  const detail = parts.join(' · ')
  switch (r.status) {
    case 'ok': return { tone: 'ok', label: 'Funcionando', detail }
    case 'atrasado': return { tone: 'warn', label: 'Atrasada', detail: detail || 'Os dados estão demorando para passar.' }
    case 'parado': return { tone: 'bad', label: 'Parada', detail: detail || 'Os dados não estão passando.' }
    default: return { tone: 'none', label: 'Sem informação', detail: 'Não conseguimos consultar agora.' }
  }
}

const rows = computed(() => (data.value?.stores ?? []).map((s) => {
  const items = [
    { key: 'domain', icon: Globe, title: 'Domínio', sub: s.domain.name, ...domainInfo(s.domain) },
    { key: 'ssl', icon: ShieldCheck, title: 'Certificado SSL (cadeado)', sub: s.site, ...sslInfo(s.ssl) },
    { key: 'send', icon: ArrowUpRight, title: 'Replicação · Envio', sub: 'Da loja para o ERP (pedidos e cadastros)', ...sideInfo(s.replication.send) },
    { key: 'receive', icon: ArrowDownLeft, title: 'Replicação · Recebimento', sub: 'Do ERP para a loja', ...sideInfo(s.replication.receive) },
  ]
  return { ...s, items }
}))

const problems = computed(() => rows.value.flatMap((s) => s.items).filter((i) => i.tone === 'bad' || i.tone === 'warn'))
const worst = computed<Tone>(() => (problems.value.some((i) => i.tone === 'bad') ? 'bad' : problems.value.length ? 'warn' : 'ok'))

const TONE = {
  ok: { dot: 'bg-ok', text: 'text-green-300', chip: 'bg-ok/10 text-green-300 ring-ok/25' },
  warn: { dot: 'bg-warn', text: 'text-yellow-300', chip: 'bg-warn/10 text-yellow-300 ring-warn/25' },
  bad: { dot: 'bg-bad', text: 'text-red-300', chip: 'bg-bad/10 text-red-300 ring-bad/25' },
  none: { dot: 'bg-slate-500', text: 'text-slate-400', chip: 'bg-white/5 text-slate-400 ring-white/10' },
} as const
</script>

<template>
  <div class="min-h-screen">
    <header class="border-b border-line bg-panel/60">
      <div class="mx-auto flex max-w-4xl items-center justify-between gap-4 px-5 py-4">
        <div class="flex items-center gap-2.5">
          <div class="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-blue-500 to-blue-700 shadow-lg shadow-blue-900/40">
            <Activity class="h-4.5 w-4.5 text-white" :stroke-width="2.5" />
          </div>
          <div class="leading-tight">
            <div class="text-[15px] font-semibold tracking-tight text-white">Futura Sistemas</div>
            <div class="text-[10px] tracking-[0.14em] text-muted uppercase">Status da sua loja</div>
          </div>
        </div>
        <button class="btn-ghost" title="Atualizar" @click="load"><RefreshCw class="h-4 w-4" /><span class="hidden sm:inline">Atualizar</span></button>
      </div>
    </header>

    <main class="mx-auto max-w-4xl px-5 py-8">
      <div v-if="error && !data" class="card p-8 text-center text-slate-300">{{ error }}</div>
      <div v-else-if="!data" class="py-20 text-center text-muted">Carregando…</div>
      <template v-else>
        <h1 class="text-2xl font-semibold tracking-tight text-white">{{ data.client }}</h1>

        <div class="card mt-5 flex items-center gap-3 px-5 py-4" :class="worst === 'ok' ? 'border-ok/30' : worst === 'warn' ? 'border-warn/30' : 'border-bad/30'">
          <span class="relative inline-flex h-3 w-3 shrink-0 rounded-full" :class="[TONE[worst].dot, worst === 'ok' ? '' : 'pulse-ring', TONE[worst].text]" />
          <div>
            <div class="font-medium" :class="TONE[worst].text">
              {{ worst === 'ok' ? 'Tudo funcionando' : problems.length === 1 ? '1 item precisa de atenção' : `${problems.length} itens precisam de atenção` }}
            </div>
            <div class="text-xs text-muted">Atualiza sozinho a cada minuto · última atualização {{ fmtDateTime(data.generatedAt) }}</div>
          </div>
        </div>
        <p v-if="error" class="mt-3 text-sm text-yellow-300">{{ error }}</p>

        <div v-if="!rows.length" class="card mt-6 p-8 text-center text-muted">Nenhuma loja cadastrada ainda.</div>

        <section v-for="s in rows" :key="s.name + s.site" class="card mt-6">
          <header class="border-b border-line px-5 py-3.5">
            <h2 class="font-semibold text-white">{{ s.name }}</h2>
            <div class="text-xs text-muted">{{ s.site }}</div>
          </header>
          <ul class="grid sm:grid-cols-2">
            <li v-for="(i, n) in s.items" :key="i.key" class="flex gap-3 border-line px-5 py-4" :class="[n > 0 ? 'border-t' : '', n === 1 ? 'sm:border-t-0' : '', n % 2 === 0 ? 'sm:border-r' : '']">
              <component :is="i.icon" class="mt-0.5 h-5 w-5 shrink-0 text-blue-400" />
              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <span class="text-sm font-medium text-slate-100">{{ i.title }}</span>
                  <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium ring-1" :class="TONE[i.tone].chip">
                    <span class="h-1.5 w-1.5 rounded-full" :class="TONE[i.tone].dot" />{{ i.label }}
                  </span>
                </div>
                <div class="truncate text-xs text-muted">{{ i.sub }}</div>
                <div v-if="i.detail" class="mt-1.5 text-sm text-slate-300">{{ i.detail }}</div>
              </div>
            </li>
          </ul>
        </section>

        <p class="mt-8 text-center text-xs text-muted">Dúvidas? Fale com o suporte da Futura Sistemas.</p>
      </template>
    </main>
  </div>
</template>
