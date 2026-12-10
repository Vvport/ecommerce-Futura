<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Plus, Search, ShieldAlert } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import NewStoreDialog from '../components/NewStoreDialog.vue'
import PageHeader from '../components/PageHeader.vue'
import Segmented from '../components/Segmented.vue'
import Spinner from '../components/Spinner.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { api, qs, type Store } from '../lib/api'
import { useAuth } from '../lib/auth'
import { fmtMs, fmtPct, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const speedTone = (v?: number | null) => (v == null ? 'text-muted' : v >= 90 ? 'text-green-300' : v >= 50 ? 'text-yellow-300' : 'text-red-300')

const FILTERS = [
  { value: '', label: 'Todas' },
  { value: 'offline', label: 'Offline' },
  { value: 'unstable', label: 'Instáveis' },
  { value: 'online', label: 'Online' },
]
const route = useRoute()
const router = useRouter()
const { isAdmin } = useAuth()
const status = computed({
  get: () => String(route.query.status ?? ''),
  set: (v) => router.replace({ query: v ? { status: v } : {} }),
})
const q = ref('')
const creating = ref(false)
const { data, loading } = usePoll(() => api.get<Store[]>(`/stores${qs({ status: status.value, q: q.value })}`), 15000, [status, q])
</script>

<template>
  <PageHeader title="Lojas monitoradas">
    <template #subtitle>Status em tempo real de cada e-commerce</template>
    <template v-if="isAdmin" #actions><button class="btn-primary" @click="creating = true"><Plus class="h-4 w-4" /> Adicionar loja</button></template>
  </PageHeader>
  <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <Segmented v-model="status" :options="FILTERS" />
    <div class="relative sm:w-72">
      <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-500" />
      <input v-model="q" class="input pl-9" placeholder="Buscar loja, URL ou cliente" />
    </div>
  </div>
  <Card body-class="overflow-x-auto">
    <Spinner v-if="loading && !data" />
    <Empty v-else-if="!data?.length">Nenhuma loja encontrada.</Empty>
    <table v-else class="w-full min-w-[900px]">
      <thead class="border-b border-line">
        <tr><th class="th">Status</th><th class="th">Loja</th><th class="th">Cliente</th><th class="th text-right">Resposta</th><th class="th text-right">Uptime 24h</th><th class="th text-right" title="Nota do Google no celular (0 a 100)">Velocidade</th><th class="th">Última verificação</th><th class="th">Intervalo</th></tr>
      </thead>
      <tbody class="divide-y divide-line">
        <tr v-for="s in data" :key="s.id" class="transition hover:bg-white/[0.02]" :class="!s.active ? 'opacity-50' : ''">
          <td class="td"><StatusBadge :status="s.status" /></td>
          <td class="td max-w-[320px]">
            <RouterLink :to="`/lojas/${s.id}`" class="block truncate font-medium text-white hover:text-blue-300">{{ s.name }}</RouterLink>
            <div class="truncate text-xs text-muted">{{ s.url }}</div>
            <div v-if="s.content_alert" class="mt-0.5 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px]" :class="s.content_alert === 'suspicious' ? 'bg-bad/15 text-red-300' : 'bg-warn/10 text-yellow-300'">
              <ShieldAlert class="h-3 w-3" /> {{ s.content_alert === 'suspicious' ? 'Possível invasão' : 'Página mudou' }}
            </div>
            <div v-if="s.status !== 'online' && s.status_reason" class="mt-0.5 truncate text-xs text-yellow-200/70">{{ s.status_reason }}</div>
          </td>
          <td class="td"><RouterLink :to="`/clientes/${s.client_id}`" class="text-slate-300 hover:text-blue-300">{{ s.client_name }}</RouterLink></td>
          <td class="td text-right tabular-nums">{{ fmtMs(s.last_response_ms) }}</td>
          <td class="td text-right tabular-nums">{{ fmtPct(s.uptime_24h) }}</td>
          <td class="td text-right tabular-nums" title="Nota do Google no celular"><span :class="speedTone(s.pagespeed_mobile)">{{ s.pagespeed_mobile ?? '—' }}</span></td>
          <td class="td text-muted">{{ s.active ? timeAgo(s.last_check_at) : 'pausado' }}</td>
          <td class="td text-muted">{{ s.interval_minutes }} min</td>
        </tr>
      </tbody>
    </table>
  </Card>
  <NewStoreDialog v-if="creating" @close="creating = false" />
</template>
