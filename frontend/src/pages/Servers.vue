<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { Plus, Server } from 'lucide-vue-next'
import AgentInstall from '../components/AgentInstall.vue'
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import ErrorBox from '../components/ErrorBox.vue'
import Modal from '../components/Modal.vue'
import PageHeader from '../components/PageHeader.vue'
import ServerStatusBadge from '../components/ServerStatusBadge.vue'
import Spinner from '../components/Spinner.vue'
import { api, type ServerItem } from '../lib/api'
import { useAuth } from '../lib/auth'
import { timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const { isAdmin } = useAuth()
const router = useRouter()
const list = usePoll(() => api.get<ServerItem[]>('/servers'), 15000)

const adding = ref(false)
const name = ref('Servidor principal do e-commerce')
const created = ref<{ id: number; token: string } | null>(null)
const error = ref<Error | null>(null)
async function create() {
  try {
    created.value = await api.post<{ id: number; token: string }>('/servers', { name: name.value })
    list.reload()
  } catch (e) {
    error.value = e as Error
  }
}
function closeAdd() {
  const id = created.value?.id
  adding.value = false
  created.value = null
  if (id) router.push(`/servidores/${id}`)
}
const pct = (v: number | null | undefined) => (v == null ? '—' : `${Math.round(v)}%`)
</script>

<template>
  <PageHeader title="Servidores">
    <template #subtitle>Ataques e saúde do servidor principal do e-commerce (DDoS, força bruta, varredura, CPU, disco)</template>
    <template #actions>
      <button v-if="isAdmin" class="btn-primary" @click="adding = true"><Plus class="h-4 w-4" /> Adicionar servidor</button>
    </template>
  </PageHeader>

  <Card body-class="overflow-x-auto">
    <Spinner v-if="!list.data.value" />
    <Empty v-else-if="!list.data.value.length">
      <Server class="mx-auto mb-2 h-6 w-6 text-muted" />
      Nenhum servidor ainda. {{ isAdmin ? 'Clique em "Adicionar servidor" e instale o agente no servidor do e-commerce.' : 'Peça a um administrador para adicionar.' }}
    </Empty>
    <table v-else class="w-full min-w-[820px]">
      <thead>
        <tr class="border-b border-line">
          <th class="th">Situação</th><th class="th">Servidor</th><th class="th text-right">Acessos/min</th><th class="th text-right">IPs</th>
          <th class="th text-right">CPU</th><th class="th text-right">Memória</th><th class="th text-right">Disco</th><th class="th">Último sinal</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-line">
        <tr v-for="s in list.data.value" :key="s.id" class="hover:bg-white/[0.02]" :class="!s.active ? 'opacity-50' : ''">
          <td class="td"><ServerStatusBadge :status="s.status" /></td>
          <td class="td">
            <RouterLink :to="`/servidores/${s.id}`" class="font-medium text-white hover:text-blue-300">{{ s.name }}</RouterLink>
            <div class="text-xs text-muted">{{ s.hostname ?? 'agente ainda não conectou' }}</div>
            <div v-if="s.status_reason" class="mt-0.5 text-xs" :class="s.status === 'warning' ? 'text-yellow-300' : 'text-red-300'">{{ s.status_reason }}<template v-if="s.open_findings > 1"> e mais {{ s.open_findings - 1 }}</template></div>
          </td>
          <td class="td text-right tabular-nums">{{ s.last?.rpm ?? '—' }}</td>
          <td class="td text-right tabular-nums">{{ s.last?.unique_ips ?? '—' }}</td>
          <td class="td text-right tabular-nums">{{ s.last?.load1 != null && s.last?.cpus ? pct((100 * s.last.load1) / s.last.cpus) : '—' }}</td>
          <td class="td text-right tabular-nums">{{ pct(s.last?.mem_used_pct) }}</td>
          <td class="td text-right tabular-nums">{{ pct(s.last?.disk_used_pct) }}</td>
          <td class="td text-muted">{{ timeAgo(s.last_report_at) }}</td>
        </tr>
      </tbody>
    </table>
  </Card>

  <Modal v-if="adding" :title="created ? 'Instalar o agente' : 'Adicionar servidor'" wide @close="closeAdd">
    <AgentInstall v-if="created" :token="created.token" />
    <form v-else class="space-y-4" @submit.prevent="create">
      <div><label class="label">Nome</label><input v-model="name" class="input" required maxlength="200" /></div>
      <p class="text-xs text-muted">Depois de salvar aparece o token e os comandos para instalar o agente no servidor.</p>
      <ErrorBox :error="error" />
      <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" @click="closeAdd">Cancelar</button><button class="btn-primary">Salvar</button></div>
    </form>
    <div v-if="created" class="mt-4 flex justify-end"><button class="btn-primary" @click="closeAdd">Pronto</button></div>
  </Modal>
</template>
