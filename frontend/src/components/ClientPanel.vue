<!--
  Painel do cliente: domínio, certificado SSL e replicação (envio e recebimento).

  Este arquivo é feito para ser COPIADO para o admin do e-commerce:
  - não depende de nada do Monitorly (sem Tailwind, sem bibliotecas, ícones em SVG);
  - funciona em Vue 2.7 e Vue 3 (Options API);
  - recebe pronto o JSON de GET /api/integration/client-panel na propriedade "data".
  Veja integracao-ecommerce/README.md.
-->
<script>
const TZ = 'America/Sao_Paulo'

function toDate(d) {
  return d ? new Date(d) : null
}
function fmtDate(d) {
  return d ? toDate(d).toLocaleDateString('pt-BR', { timeZone: TZ }) : '—'
}
function fmtDateTime(d) {
  return d ? toDate(d).toLocaleString('pt-BR', { timeZone: TZ, day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—'
}
function ago(d) {
  const s = Math.round((Date.now() - toDate(d).getTime()) / 1000)
  if (s < 60) return 'agora há pouco'
  if (s < 3600) return `há ${Math.floor(s / 60)} min`
  if (s < 86400) return `há ${Math.floor(s / 3600)} h`
  return `há ${Math.floor(s / 86400)} dias`
}
function days(n) {
  return n === 1 ? '1 dia' : `${n} dias`
}

function domainInfo(d) {
  const date = fmtDate(d.expiresAt)
  switch (d.state) {
    case 'ok': return { tone: 'ok', label: 'Em dia', detail: `Vence em ${date} (faltam ${days(d.daysLeft)})` }
    case 'expiring': return { tone: 'warn', label: 'Vence em breve', detail: d.daysLeft <= 0 ? `Vence hoje (${date}). Renove para a loja não sair do ar.` : `Vence em ${date} (faltam ${days(d.daysLeft)}). Renove para a loja não sair do ar.` }
    case 'expired': return { tone: 'bad', label: 'Expirado', detail: `Venceu em ${date}. Renove o domínio o quanto antes.` }
    default: return { tone: 'none', label: 'Sem informação', detail: 'Ainda não conseguimos consultar a data de vencimento.' }
  }
}
function sslInfo(s) {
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
function sideInfo(r) {
  const parts = []
  if (r.lastAt) parts.push(`Última sincronização ${ago(r.lastAt)}`)
  if (r.pending != null) parts.push(r.pending === 0 ? 'nada na fila' : `${r.pending} na fila`)
  const detail = parts.join(' · ')
  switch (r.status) {
    case 'ok': return { tone: 'ok', label: 'Funcionando', detail }
    case 'atrasado': return { tone: 'warn', label: 'Atrasada', detail: detail || 'Os dados estão demorando para passar.' }
    case 'parado': return { tone: 'bad', label: 'Parada', detail: detail || 'Os dados não estão passando.' }
    default: return { tone: 'none', label: 'Sem informação', detail: 'Não conseguimos consultar agora.' }
  }
}

const ICONS = {
  domain: '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
  ssl: '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
  send: '<path d="M7 7h10v10"/><path d="M7 17 17 7"/>',
  receive: '<path d="M17 7 7 17"/><path d="M17 17H7V7"/>',
}

export default {
  name: 'ClientPanel',
  props: {
    data: { type: Object, required: true },
    showClient: { type: Boolean, default: true },
  },
  computed: {
    rows() {
      return (this.data.stores || []).map((s) => ({
        ...s,
        items: [
          { key: 'domain', title: 'Domínio', sub: s.domain.name, ...domainInfo(s.domain) },
          { key: 'ssl', title: 'Certificado SSL (cadeado)', sub: s.site, ...sslInfo(s.ssl) },
          { key: 'send', title: 'Replicação · Envio', sub: 'Da loja para o ERP (pedidos e cadastros)', ...sideInfo(s.replication.send) },
          { key: 'receive', title: 'Replicação · Recebimento', sub: 'Do ERP para a loja', ...sideInfo(s.replication.receive) },
        ],
      }))
    },
    problems() {
      return this.rows.reduce((all, s) => all.concat(s.items.filter((i) => i.tone === 'bad' || i.tone === 'warn')), [])
    },
    worst() {
      return this.problems.some((i) => i.tone === 'bad') ? 'bad' : this.problems.length ? 'warn' : 'ok'
    },
    summary() {
      if (this.worst === 'ok') return 'Tudo funcionando'
      return this.problems.length === 1 ? '1 item precisa de atenção' : `${this.problems.length} itens precisam de atenção`
    },
    updated() {
      return fmtDateTime(this.data.generatedAt)
    },
  },
  methods: {
    icon(key) {
      return ICONS[key]
    },
  },
}
</script>

<template>
  <div class="mcp">
    <h2 v-if="showClient" class="mcp-title">{{ data.client }}</h2>

    <div class="mcp-summary" :class="'mcp-border-' + worst">
      <span class="mcp-dot mcp-dot-lg" :class="'mcp-bg-' + worst" />
      <div>
        <div class="mcp-summary-text" :class="'mcp-text-' + worst">{{ summary }}</div>
        <div class="mcp-muted mcp-small">Última atualização {{ updated }}</div>
      </div>
    </div>

    <div v-if="!rows.length" class="mcp-card mcp-empty">Nenhuma loja cadastrada ainda.</div>

    <section v-for="s in rows" :key="s.externalId || s.name" class="mcp-card">
      <header class="mcp-card-head">
        <div class="mcp-store">{{ s.name }}</div>
        <div class="mcp-muted mcp-small">{{ s.site }}</div>
      </header>
      <ul class="mcp-grid">
        <li v-for="i in s.items" :key="i.key" class="mcp-item">
          <svg class="mcp-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" v-html="icon(i.key)" />
          <div class="mcp-body">
            <div class="mcp-row">
              <span class="mcp-item-title">{{ i.title }}</span>
              <span class="mcp-chip" :class="'mcp-chip-' + i.tone"><span class="mcp-dot" :class="'mcp-bg-' + i.tone" />{{ i.label }}</span>
            </div>
            <div class="mcp-muted mcp-small mcp-ellipsis">{{ i.sub }}</div>
            <div v-if="i.detail" class="mcp-detail">{{ i.detail }}</div>
          </div>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.mcp {
  --mcp-bg: #0d1119; --mcp-line: #1e2636; --mcp-muted: #8b95a7; --mcp-text: #e2e8f0; --mcp-blue: #60a5fa;
  --mcp-ok: #22c55e; --mcp-warn: #eab308; --mcp-bad: #ef4444;
  color: var(--mcp-text); font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; font-size: 14px; line-height: 1.45;
}
.mcp *, .mcp *::before, .mcp *::after { box-sizing: border-box; }
.mcp-title { margin: 0 0 16px; font-size: 22px; font-weight: 600; color: #fff; letter-spacing: -0.01em; }
.mcp-card, .mcp-summary { background: var(--mcp-bg); border: 1px solid var(--mcp-line); border-radius: 12px; }
.mcp-summary { display: flex; align-items: center; gap: 12px; padding: 14px 18px; }
.mcp-summary-text { font-weight: 500; }
.mcp-border-ok { border-color: rgb(34 197 94 / 0.3); }
.mcp-border-warn { border-color: rgb(234 179 8 / 0.3); }
.mcp-border-bad { border-color: rgb(239 68 68 / 0.3); }
.mcp-card { margin-top: 20px; overflow: hidden; }
.mcp-empty { padding: 28px; text-align: center; color: var(--mcp-muted); }
.mcp-card-head { padding: 12px 18px; border-bottom: 1px solid var(--mcp-line); }
.mcp-store { font-weight: 600; color: #fff; }
.mcp-grid { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: 1fr; }
.mcp-item { display: flex; gap: 12px; padding: 14px 18px; border-top: 1px solid var(--mcp-line); }
.mcp-item:first-child { border-top: 0; }
@media (min-width: 640px) {
  .mcp-grid { grid-template-columns: 1fr 1fr; }
  .mcp-item:nth-child(2) { border-top: 0; }
  .mcp-item:nth-child(odd) { border-right: 1px solid var(--mcp-line); }
}
.mcp-icon { width: 20px; height: 20px; flex-shrink: 0; margin-top: 2px; color: var(--mcp-blue); }
.mcp-body { min-width: 0; flex: 1; }
.mcp-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
.mcp-item-title { font-weight: 500; color: #f1f5f9; }
.mcp-detail { margin-top: 6px; color: #cbd5e1; }
.mcp-muted { color: var(--mcp-muted); }
.mcp-small { font-size: 12px; }
.mcp-ellipsis { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mcp-dot { display: inline-block; width: 6px; height: 6px; border-radius: 9999px; }
.mcp-dot-lg { width: 12px; height: 12px; flex-shrink: 0; }
.mcp-chip { display: inline-flex; align-items: center; gap: 6px; padding: 2px 8px; border-radius: 9999px; font-size: 12px; font-weight: 500; }
.mcp-bg-ok { background: var(--mcp-ok); } .mcp-bg-warn { background: var(--mcp-warn); } .mcp-bg-bad { background: var(--mcp-bad); } .mcp-bg-none { background: #64748b; }
.mcp-text-ok { color: #86efac; } .mcp-text-warn { color: #fde047; } .mcp-text-bad { color: #fca5a5; }
.mcp-chip-ok { background: rgb(34 197 94 / 0.1); color: #86efac; box-shadow: inset 0 0 0 1px rgb(34 197 94 / 0.25); }
.mcp-chip-warn { background: rgb(234 179 8 / 0.1); color: #fde047; box-shadow: inset 0 0 0 1px rgb(234 179 8 / 0.25); }
.mcp-chip-bad { background: rgb(239 68 68 / 0.1); color: #fca5a5; box-shadow: inset 0 0 0 1px rgb(239 68 68 / 0.25); }
.mcp-chip-none { background: rgb(255 255 255 / 0.05); color: #94a3b8; box-shadow: inset 0 0 0 1px rgb(255 255 255 / 0.1); }
</style>
