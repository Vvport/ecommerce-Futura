<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { KeyRound, Pencil, Plus } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import ErrorBox from '../components/ErrorBox.vue'
import Modal from '../components/Modal.vue'
import PageHeader from '../components/PageHeader.vue'
import Spinner from '../components/Spinner.vue'
import { api, type Role } from '../lib/api'
import { fmtDateTime, ROLE_LABEL } from '../lib/format'
import { usePoll } from '../lib/usePoll'

interface TeamUser { id: number; name: string; email: string; role: Role; active: boolean; last_login_at: string | null; alerts: string[] }
interface AlertType { type: string; label: string }

const users = usePoll(() => api.get<TeamUser[]>('/admin/users'))
const settings = usePoll(() => api.get<{ alertTypes: AlertType[] }>('/admin/settings'))
const labels = computed(() => Object.fromEntries((settings.data.value?.alertTypes ?? []).map((a) => [a.type, a.label])))
const temp = ref<{ email: string; password: string } | null>(null)

const editing = ref<TeamUser | 'new' | null>(null)
const form = reactive({ name: '', email: '', role: 'support' as Role, active: true, alerts: [] as string[] })
const error = ref<Error | null>(null)

function open(u: TeamUser | 'new') {
  error.value = null
  const all = (settings.data.value?.alertTypes ?? []).map((a) => a.type)
  Object.assign(form, u === 'new' ? { name: '', email: '', role: 'support', active: true, alerts: all } : { name: u.name, email: u.email, role: u.role, active: u.active, alerts: [...u.alerts] })
  editing.value = u
}
async function submit() {
  try {
    if (editing.value === 'new') {
      const r = await api.post<{ temporaryPassword?: string }>('/admin/users', form)
      if (r.temporaryPassword) temp.value = { email: form.email, password: r.temporaryPassword }
    } else if (editing.value) {
      await api.put(`/admin/users/${editing.value.id}`, form)
    }
    editing.value = null
    users.reload()
  } catch (e) {
    error.value = e as Error
  }
}
async function reset(u: TeamUser) {
  if (!window.confirm(`Gerar nova senha provisória para ${u.name}?`)) return
  const r = await api.post<{ temporaryPassword: string }>(`/admin/users/${u.id}/reset-password`)
  temp.value = { email: u.email, password: r.temporaryPassword }
}
</script>

<template>
  <Spinner v-if="!users.data.value || !settings.data.value" />
  <template v-else>
    <PageHeader title="Funcionários">
      <template #subtitle>Acessos ao painel e quem recebe cada alerta</template>
      <template #actions><button class="btn-primary" @click="open('new')"><Plus class="h-4 w-4" /> Novo funcionário</button></template>
    </PageHeader>
    <div v-if="temp" class="mb-4 rounded-lg border border-brand/30 bg-brand/10 px-4 py-3 text-sm text-blue-100">
      Senha provisória de <b>{{ temp.email }}</b>: <code class="rounded bg-black/40 px-2 py-0.5 font-mono text-white">{{ temp.password }}</code>
      <span class="ml-2 text-xs text-blue-200/70">Anote agora, ela não aparece de novo.</span>
      <button class="ml-3 text-xs underline" @click="temp = null">ok</button>
    </div>
    <Card body-class="overflow-x-auto">
      <table class="w-full min-w-[820px]">
        <thead class="border-b border-line"><tr><th class="th">Nome</th><th class="th">Perfil</th><th class="th">Alertas por e-mail</th><th class="th">Último acesso</th><th class="th" /></tr></thead>
        <tbody class="divide-y divide-line">
          <tr v-for="u in users.data.value" :key="u.id" :class="!u.active ? 'opacity-50' : ''">
            <td class="td"><div class="font-medium text-white">{{ u.name }}</div><div class="text-xs text-muted">{{ u.email }}<template v-if="!u.active"> · desativado</template></div></td>
            <td class="td"><span class="rounded-full px-2 py-0.5 text-xs ring-1 ring-inset" :class="u.role === 'admin' ? 'text-blue-300 ring-brand/30' : 'text-slate-300 ring-white/10'">{{ ROLE_LABEL[u.role] }}</span></td>
            <td class="td max-w-[320px] text-xs text-muted">{{ u.alerts.length ? u.alerts.map((a) => labels[a]).join(', ') : 'nenhum' }}</td>
            <td class="td text-muted">{{ fmtDateTime(u.last_login_at) }}</td>
            <td class="td text-right whitespace-nowrap">
              <button class="btn-ghost px-2 py-1" title="Editar" @click="open(u)"><Pencil class="h-3.5 w-3.5" /></button>
              <button class="btn-ghost ml-1 px-2 py-1" title="Nova senha" @click="reset(u)"><KeyRound class="h-3.5 w-3.5" /></button>
            </td>
          </tr>
        </tbody>
      </table>
    </Card>

    <Modal v-if="editing" :title="editing === 'new' ? 'Novo funcionário' : 'Editar funcionário'" @close="editing = null">
      <form class="space-y-4" @submit.prevent="submit">
        <div><label class="label">Nome</label><input v-model="form.name" class="input" required /></div>
        <div><label class="label">E-mail</label><input v-model="form.email" class="input" type="email" required /></div>
        <div>
          <label class="label">Perfil</label>
          <div class="grid grid-cols-2 gap-2">
            <button
              v-for="r in (['support', 'admin'] as Role[])"
              :key="r"
              type="button"
              class="rounded-lg border px-3 py-2 text-left text-sm"
              :class="form.role === r ? 'border-brand bg-brand/15 text-white' : 'border-line bg-panel-2 text-muted'"
              @click="form.role = r"
            >
              <div class="font-medium">{{ ROLE_LABEL[r] }}</div>
              <div class="text-[11px] opacity-70">{{ r === 'admin' ? 'Acesso completo' : 'Acompanha lojas e incidentes' }}</div>
            </button>
          </div>
        </div>
        <div>
          <label class="label">Recebe por e-mail os alertas de</label>
          <div class="grid gap-1.5 sm:grid-cols-2">
            <label v-for="a in settings.data.value.alertTypes" :key="a.type" class="flex items-center gap-2 text-sm text-slate-300">
              <input v-model="form.alerts" type="checkbox" class="accent-blue-500" :value="a.type" /> {{ a.label }}
            </label>
          </div>
        </div>
        <label v-if="editing !== 'new'" class="flex items-center gap-2 text-sm"><input v-model="form.active" type="checkbox" class="accent-blue-500" /> Acesso ativo</label>
        <p v-else class="text-xs text-muted">Uma senha provisória será gerada. O funcionário troca no primeiro acesso.</p>
        <ErrorBox :error="error" />
        <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" @click="editing = null">Cancelar</button><button class="btn-primary">Salvar</button></div>
      </form>
    </Modal>
  </template>
</template>
