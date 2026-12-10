<script setup lang="ts">
import { ref } from 'vue'
import { RefreshCw, Search } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import ErrorBox from '../components/ErrorBox.vue'
import PageHeader from '../components/PageHeader.vue'
import Spinner from '../components/Spinner.vue'
import { api, qs, type Client } from '../lib/api'
import { useAuth } from '../lib/auth'
import { usePoll } from '../lib/usePoll'

const q = ref('')
const { isAdmin } = useAuth()
const { data, loading, reload } = usePoll(() => api.get<Client[]>(`/clients${qs({ q: q.value })}`), 30000, [q])
const syncing = ref(false)
const syncResult = ref<{ clients: number; stores: number; source: string } | null>(null)
const syncError = ref<Error | null>(null)

async function sync() {
  syncing.value = true
  syncError.value = null
  try {
    syncResult.value = await api.post('/clients/sync')
    reload()
  } catch (e) {
    syncError.value = e as Error
  } finally {
    syncing.value = false
  }
}
</script>

<template>
  <PageHeader title="Clientes">
    <template #subtitle>Cadastro puxado do sistema interno da empresa</template>
    <template v-if="isAdmin" #actions>
      <button class="btn-ghost" :disabled="syncing" @click="sync"><RefreshCw class="h-4 w-4" :class="syncing ? 'animate-spin' : ''" /> Sincronizar agora</button>
    </template>
  </PageHeader>
  <div v-if="syncResult" class="mb-4 rounded-lg border border-ok/30 bg-ok/10 px-3 py-2 text-sm text-green-300">
    Sincronizado: {{ syncResult.clients }} clientes e {{ syncResult.stores }} lojas ({{ syncResult.source }}).
  </div>
  <ErrorBox :error="syncError" class="mb-4" />
  <div class="relative mb-4 sm:w-80">
    <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-500" />
    <input v-model="q" class="input pl-9" placeholder="Buscar por nome, ID, código ou e-mail" />
  </div>
  <Card body-class="overflow-x-auto">
    <Spinner v-if="loading && !data" />
    <Empty v-else-if="!data?.length">Nenhum cliente encontrado.</Empty>
    <table v-else class="w-full min-w-[860px]">
      <thead class="border-b border-line"><tr><th class="th">Empresa</th><th class="th">ID cadastro</th><th class="th">Código interno</th><th class="th">Contato</th><th class="th">Status</th><th class="th">Lojas</th><th class="th text-right">Incidentes ativos</th></tr></thead>
      <tbody class="divide-y divide-line">
        <tr v-for="c in data" :key="c.id" class="hover:bg-white/[0.02]">
          <td class="td"><RouterLink :to="`/clientes/${c.id}`" class="font-medium text-white hover:text-blue-300">{{ c.name }}</RouterLink></td>
          <td class="td font-mono text-xs text-muted">{{ c.external_id }}</td>
          <td class="td font-mono text-xs text-muted">{{ c.internal_code ?? '—' }}</td>
          <td class="td text-xs"><div class="text-slate-300">{{ c.email ?? '—' }}</div><div class="text-muted">{{ c.phone }}</div></td>
          <td class="td"><span class="rounded-full px-2 py-0.5 text-xs capitalize ring-1 ring-inset" :class="c.status === 'ativo' ? 'text-green-300 ring-ok/25' : 'text-yellow-300 ring-warn/25'">{{ c.status }}</span></td>
          <td class="td">
            <div class="flex items-center gap-2 text-xs tabular-nums">
              <span class="text-slate-300">{{ c.stores }}</span>
              <span v-if="c.online" class="text-green-400">● {{ c.online }}</span>
              <span v-if="c.unstable" class="text-yellow-400">● {{ c.unstable }}</span>
              <span v-if="c.offline" class="text-red-400">● {{ c.offline }}</span>
            </div>
          </td>
          <td class="td text-right tabular-nums" :class="c.active_incidents ? 'font-semibold text-red-300' : 'text-muted'">{{ c.active_incidents }}</td>
        </tr>
      </tbody>
    </table>
  </Card>
</template>
