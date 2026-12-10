<script setup lang="ts">
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import PageHeader from '../components/PageHeader.vue'
import Spinner from '../components/Spinner.vue'
import { api } from '../lib/api'
import { fmtDateTime } from '../lib/format'
import { usePoll } from '../lib/usePoll'

interface Row { id: number; action: string; entity: string | null; entity_id: string | null; details: unknown; ip: string | null; created_at: string; user_name: string | null }

const ACTIONS: Record<string, string> = {
  login: 'Entrou no sistema', login_falhou: 'Tentativa de login falhou', trocou_senha: 'Trocou a senha', editou_cliente: 'Editou cliente',
  sincronizou_clientes: 'Sincronizou clientes', configurou_loja: 'Configurou loja', cadastrou_loja: 'Cadastrou loja', excluiu_loja: 'Excluiu loja',
  atualizou_incidente: 'Atualizou incidente', gerou_relatorio_pdf: 'Gerou relatório PDF', cadastrou_funcionario: 'Cadastrou funcionário',
  editou_funcionario: 'Editou funcionário', resetou_senha: 'Gerou nova senha', alterou_configuracoes: 'Alterou configurações',
}

const rows = usePoll(() => api.get<Row[]>('/admin/audit?limit=300'), 30000)
const details = (r: Row) => (r.details ? JSON.stringify(r.details) : '')
</script>

<template>
  <PageHeader title="Auditoria"><template #subtitle>Registro das ações administrativas e acessos</template></PageHeader>
  <Card body-class="overflow-x-auto">
    <Spinner v-if="!rows.data.value" />
    <Empty v-else-if="!rows.data.value.length">Nada registrado.</Empty>
    <table v-else class="w-full min-w-[820px]">
      <thead class="border-b border-line">
        <tr><th class="th">Quando</th><th class="th">Quem</th><th class="th">Ação</th><th class="th">Item</th><th class="th">Detalhes</th><th class="th">IP</th></tr>
      </thead>
      <tbody class="divide-y divide-line">
        <tr v-for="r in rows.data.value" :key="r.id">
          <td class="td whitespace-nowrap text-muted">{{ fmtDateTime(r.created_at) }}</td>
          <td class="td">{{ r.user_name ?? '—' }}</td>
          <td class="td" :class="r.action === 'login_falhou' ? 'text-red-300' : 'text-white'">{{ ACTIONS[r.action] ?? r.action }}</td>
          <td class="td text-muted">{{ r.entity ? `${r.entity}${r.entity_id ? ` #${r.entity_id}` : ''}` : '—' }}</td>
          <td class="td max-w-[320px] truncate font-mono text-[11px] text-muted" :title="details(r)">{{ details(r) || '—' }}</td>
          <td class="td font-mono text-xs text-muted">{{ r.ip ?? '—' }}</td>
        </tr>
      </tbody>
    </table>
  </Card>
</template>
