<script setup lang="ts">
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { Bot, MessageSquare, Send, UserCog } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import ErrorBox from '../components/ErrorBox.vue'
import IncidentBadge from '../components/IncidentBadge.vue'
import KV from '../components/KV.vue'
import PageHeader from '../components/PageHeader.vue'
import SeverityBadge from '../components/SeverityBadge.vue'
import Spinner from '../components/Spinner.vue'
import StatusBadge from '../components/StatusBadge.vue'
import StatusDot from '../components/StatusDot.vue'
import { api, type Check, type Incident } from '../lib/api'
import { ERROR_LABELS, fmtDateTime, fmtDuration, fmtMs, INCIDENT_STATUS } from '../lib/format'
import { usePoll } from '../lib/usePoll'

interface Update { id: number; kind: 'system' | 'comment' | 'status'; message: string; created_at: string; user_name: string | null }
type Detail = Incident & { updates: Update[]; checks: Check[]; store_status: string }

const id = Number(useRoute().params.id)
const { data, reload } = usePoll(() => api.get<Detail>(`/incidents/${id}`), 15000)
const team = usePoll(() => api.get<{ id: number; name: string }[]>('/team'))
const comment = ref('')
const error = ref<Error | null>(null)
const busy = ref(false)
const icons = { system: Bot, status: UserCog, comment: MessageSquare }
const iconColor = { system: 'text-blue-300', status: 'text-yellow-300', comment: 'text-slate-300' }

async function update(body: object) {
  error.value = null
  try {
    await api.patch(`/incidents/${id}`, body)
    reload()
  } catch (e) {
    error.value = e as Error
  }
}
async function addComment() {
  if (!comment.value.trim()) return
  busy.value = true
  try {
    await api.post(`/incidents/${id}/comments`, { message: comment.value })
    comment.value = ''
    reload()
  } catch (e) {
    error.value = e as Error
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Spinner v-if="!data" />
  <template v-else>
    <PageHeader>
      <template #title><span class="flex items-center gap-3">Incidente #{{ data.id }} <SeverityBadge :severity="data.severity" /></span></template>
      <template #subtitle>{{ data.title }} · <RouterLink :to="`/clientes/${data.client_id}`" class="text-blue-300 hover:underline">{{ data.client_name }}</RouterLink></template>
      <template #actions><IncidentBadge :status="data.status" /></template>
    </PageHeader>

    <div class="grid gap-6 xl:grid-cols-3">
      <div class="space-y-6">
        <Card title="Detalhes" body-class="divide-y divide-line px-4 py-1">
          <KV label="Cliente afetado">{{ data.client_name }}</KV>
          <KV label="Loja"><RouterLink :to="`/lojas/${data.store_id}`" class="text-blue-300 hover:underline">{{ data.store_name }}</RouterLink></KV>
          <KV label="Status da loja agora"><StatusBadge :status="data.store_status" /></KV>
          <KV label="Tipo de falha">{{ ERROR_LABELS[data.type] ?? data.type }}</KV>
          <KV label="Início">{{ fmtDateTime(data.started_at) }}</KV>
          <KV label="Recuperação"><template v-if="data.recovered_at">{{ fmtDateTime(data.recovered_at) }}</template><span v-else class="font-semibold text-red-300">ainda com problema</span></KV>
          <KV label="Duração">{{ fmtDuration(data.current_duration) }}</KV>
          <KV label="Código HTTP">{{ data.http_code ?? '—' }}</KV>
          <KV label="Tempo de resposta">{{ fmtMs(data.response_ms) }}</KV>
          <KV label="Falhas registradas">{{ data.failure_count }}</KV>
        </Card>
        <Card title="Atendimento">
          <div class="space-y-3">
            <div>
              <label class="label">Status do incidente</label>
              <select class="input" :value="data.status" @change="update({ status: ($event.target as HTMLSelectElement).value })">
                <option v-for="(l, v) in INCIDENT_STATUS" :key="v" :value="v">{{ l }}</option>
              </select>
            </div>
            <div>
              <label class="label">Responsável</label>
              <select class="input" :value="data.assigned_to ?? ''" @change="update({ assigned_to: ($event.target as HTMLSelectElement).value ? Number(($event.target as HTMLSelectElement).value) : null })">
                <option value="">Ninguém</option>
                <option v-for="u in team.data.value ?? []" :key="u.id" :value="u.id">{{ u.name }}</option>
              </select>
            </div>
            <ErrorBox :error="error" />
          </div>
        </Card>
      </div>

      <Card class="xl:col-span-2" title="Histórico de atualizações" body-class="p-0">
        <ol class="relative px-4 py-4">
          <li v-for="(u, idx) in data.updates" :key="u.id" class="relative flex gap-3 pb-5 last:pb-0">
            <div v-if="idx < data.updates.length - 1" class="absolute top-7 bottom-0 left-[13px] w-px bg-line" />
            <div class="z-10 grid h-7 w-7 shrink-0 place-items-center rounded-full border border-line bg-panel-2"><component :is="icons[u.kind]" class="h-3.5 w-3.5" :class="iconColor[u.kind]" /></div>
            <div class="min-w-0 flex-1 pt-0.5">
              <div class="text-xs text-muted"><span class="font-medium text-slate-300">{{ u.kind === 'system' ? 'Monitorly' : (u.user_name ?? 'Usuário removido') }}</span> · {{ fmtDateTime(u.created_at) }}</div>
              <div class="mt-1 text-sm whitespace-pre-line" :class="u.kind === 'comment' ? 'rounded-lg border border-line bg-panel-2 px-3 py-2 text-slate-200' : 'text-slate-300'">{{ u.message }}</div>
            </div>
          </li>
        </ol>
        <form class="border-t border-line p-4" @submit.prevent="addComment">
          <label class="label">Comentário interno</label>
          <textarea v-model="comment" class="input min-h-20" placeholder="Ex.: Liguei para o cliente, servidor reiniciado…" />
          <div class="mt-2 flex justify-end"><button class="btn-primary" :disabled="!comment.trim() || busy"><Send class="h-4 w-4" /> Adicionar</button></div>
        </form>
      </Card>
    </div>

    <Card class="mt-6" title="Verificações durante o incidente" body-class="max-h-80 overflow-auto">
      <table class="w-full min-w-[600px] font-mono text-xs">
        <tbody class="divide-y divide-line">
          <tr v-for="c in data.checks" :key="c.id">
            <td class="px-4 py-2 whitespace-nowrap text-muted">{{ fmtDateTime(c.checked_at) }}</td>
            <td class="px-4 py-2"><StatusDot :status="c.status" :pulse="false" /></td>
            <td class="px-4 py-2">{{ c.http_code ?? '—' }}</td>
            <td class="px-4 py-2 text-right">{{ fmtMs(c.response_ms) }}</td>
            <td class="px-4 py-2 font-sans text-muted">{{ c.error_message ?? 'OK' }}</td>
          </tr>
        </tbody>
      </table>
    </Card>
  </template>
</template>
