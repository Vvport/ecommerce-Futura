<script setup lang="ts">
import { ref } from 'vue'
import { KeyRound, MapPin, Plus, Power, Trash2 } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import Empty from '../components/Empty.vue'
import ErrorBox from '../components/ErrorBox.vue'
import Modal from '../components/Modal.vue'
import PageHeader from '../components/PageHeader.vue'
import ProbeInstall from '../components/ProbeInstall.vue'
import Spinner from '../components/Spinner.vue'
import { api, type ProbeItem } from '../lib/api'
import { useAuth } from '../lib/auth'
import { fmtDateTime, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const { isAdmin } = useAuth()
const list = usePoll(() => api.get<ProbeItem[]>('/probes'), 15000)

const adding = ref(false)
const form = ref({ name: '', city: '' })
const token = ref<string | null>(null)
const error = ref<Error | null>(null)
async function create() {
  error.value = null
  try {
    token.value = (await api.post<{ id: number; token: string }>('/probes', { name: form.value.name, city: form.value.city || null })).token
    list.reload()
  } catch (e) {
    error.value = e as Error
  }
}
function closeAdd() {
  adding.value = false
  token.value = null
  form.value = { name: '', city: '' }
}
async function toggle(p: ProbeItem) {
  await api.patch(`/probes/${p.id}`, { active: !p.active })
  list.reload()
}
async function newToken(p: ProbeItem) {
  if (!confirm(`Gerar um token novo para "${p.name}"? O token antigo para de funcionar na hora.`)) return
  token.value = (await api.post<{ token: string }>(`/probes/${p.id}/token`)).token
  adding.value = true
}
async function remove(p: ProbeItem) {
  if (!confirm(`Excluir a sonda "${p.name}"?`)) return
  await api.del(`/probes/${p.id}`)
  list.reload()
}
const badge = (p: ProbeItem) =>
  !p.active ? ['Desligada', 'bg-white/5 text-slate-400 ring-white/10']
  : p.status === 'ok' ? ['Funcionando', 'bg-ok/10 text-green-300 ring-ok/25']
  : p.status === 'silent' ? ['Sem sinal', 'bg-bad/10 text-red-300 ring-bad/30']
  : ['Esperando instalar', 'bg-white/5 text-slate-300 ring-white/10']
</script>

<template>
  <PageHeader title="Locais de teste">
    <template #subtitle>Sondas em outras cidades que testam as lojas para evitar alarme falso por causa da internet do servidor</template>
    <template #actions>
      <button v-if="isAdmin" class="btn-primary" @click="adding = true"><Plus class="h-4 w-4" /> Adicionar sonda</button>
    </template>
  </PageHeader>

  <Card class="mb-6" title="Como funciona">
    <ol class="list-decimal space-y-1.5 pl-5 text-sm text-slate-300">
      <li>O <b>servidor principal</b> testa as lojas como sempre.</li>
      <li>Se ele <b>não consegue acessar</b> uma loja, ele não marca Offline na hora: pede para as <b>sondas</b> testarem a mesma loja.</li>
      <li>A loja só fica <b>Offline</b> (e manda alerta) se <b>mais da metade</b> dos locais também não conseguir acessar.</li>
      <li>Se a maioria acessou, a loja continua Online e fica registrado de qual local falhou. Se isso acontecer com várias lojas, avisa que o problema é a internet do servidor principal.</li>
      <li>Se uma sonda parar de dar sinal, ela sai da votação e a equipe é avisada. Sem nenhuma sonda, tudo funciona só com o servidor principal, como antes.</li>
    </ol>
    <p class="mt-3 text-xs text-muted">Dica: use pelo menos 2 sondas em lugares diferentes. Com 1 sonda, se ela acessar e o servidor principal não, a loja não é marcada Offline (empate não derruba).</p>
  </Card>

  <Card body-class="overflow-x-auto">
    <Spinner v-if="!list.data.value" />
    <Empty v-else-if="!list.data.value.length">
      <MapPin class="mx-auto mb-2 h-6 w-6 text-muted" />
      Nenhuma sonda ainda. {{ isAdmin ? 'Clique em "Adicionar sonda" e instale numa máquina em outra cidade.' : 'Peça a um administrador para adicionar.' }}
    </Empty>
    <table v-else class="w-full min-w-[820px]">
      <thead>
        <tr class="border-b border-line">
          <th class="th">Situação</th><th class="th">Sonda</th><th class="th text-right">Testes (1h)</th><th class="th text-right">Falhas (1h)</th>
          <th class="th text-right">Confirmações (24h)</th><th class="th">Último sinal</th><th v-if="isAdmin" class="th"></th>
        </tr>
      </thead>
      <tbody class="divide-y divide-line">
        <tr v-for="p in list.data.value" :key="p.id" class="hover:bg-white/[0.02]" :class="!p.active ? 'opacity-50' : ''">
          <td class="td"><span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset" :class="badge(p)[1]">{{ badge(p)[0] }}</span></td>
          <td class="td">
            <div class="font-medium text-white">{{ p.name }}</div>
            <div class="text-xs text-muted">{{ p.city ?? 'cidade não informada' }}<template v-if="p.last_ip"> · IP {{ p.last_ip }}</template><template v-if="p.version"> · v{{ p.version }}</template></div>
          </td>
          <td class="td text-right tabular-nums">{{ p.checks_1h }}</td>
          <td class="td text-right tabular-nums" :class="p.offline_1h ? 'text-yellow-300' : ''">{{ p.offline_1h }}</td>
          <td class="td text-right tabular-nums">{{ p.confirms_24h }}</td>
          <td class="td text-muted" :title="fmtDateTime(p.last_seen_at)">{{ p.last_seen_at ? timeAgo(p.last_seen_at) : 'nunca' }}</td>
          <td v-if="isAdmin" class="td">
            <div class="flex justify-end gap-1">
              <button class="rounded p-1.5 text-muted hover:bg-white/5 hover:text-white" :title="p.active ? 'Desligar' : 'Ligar'" @click="toggle(p)"><Power class="h-4 w-4" /></button>
              <button class="rounded p-1.5 text-muted hover:bg-white/5 hover:text-white" title="Gerar token novo" @click="newToken(p)"><KeyRound class="h-4 w-4" /></button>
              <button class="rounded p-1.5 text-muted hover:bg-white/5 hover:text-red-300" title="Excluir" @click="remove(p)"><Trash2 class="h-4 w-4" /></button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </Card>

  <Modal v-if="adding" :title="token ? 'Instalar a sonda' : 'Adicionar sonda'" wide @close="closeAdd">
    <ProbeInstall v-if="token" :token="token" />
    <form v-else class="space-y-4" @submit.prevent="create">
      <div><label class="label">Nome</label><input v-model="form.name" class="input" required maxlength="100" placeholder="Ex.: VPS São Paulo" /></div>
      <div><label class="label">Cidade / local</label><input v-model="form.city" class="input" maxlength="100" placeholder="Ex.: São Paulo - SP" /></div>
      <p class="text-xs text-muted">Depois de salvar aparece o token e os comandos para instalar a sonda.</p>
      <ErrorBox :error="error" />
      <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" @click="closeAdd">Cancelar</button><button class="btn-primary">Salvar</button></div>
    </form>
    <div v-if="token" class="mt-4 flex justify-end"><button class="btn-primary" @click="closeAdd">Pronto</button></div>
  </Modal>
</template>
