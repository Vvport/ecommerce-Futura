<script setup lang="ts">
import { ref, watch } from 'vue'
import { Mail, MessageCircle, Save, Send } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import ErrorBox from '../components/ErrorBox.vue'
import PageHeader from '../components/PageHeader.vue'
import Spinner from '../components/Spinner.vue'
import { api } from '../lib/api'
import { fmtDateTime } from '../lib/format'
import { usePoll } from '../lib/usePoll'

interface Settings {
  retries: number; retryDelaySeconds: number; alertCooldownMinutes: number; sslWarningDays: number
  domainWarningDays: number; recurringThreshold: number; contentChangePercent: number; ddosMinRpm: number; ddosMultiplier: number; ipFloodRpm: number; loginPerIpRpm: number; scanPerIp: number; serverSilentMinutes: number; probeConfirmSeconds: number; probeRoutineMinutes: number; probeSilentMinutes: number; discordTypes: string[]
}
interface SettingsResp { settings: Settings; alertTypes: { type: string; label: string }[]; channels: { email: boolean; discord: boolean }; clientSource: string }
interface AlertRow { id: number; type: string; title: string; status: string; attempts: number; last_error: string | null; created_at: string }

const STATUS_CLASS: Record<string, string> = { sent: 'bg-ok/15 text-green-300', pending: 'bg-brand/15 text-blue-300', failed: 'bg-bad/15 text-red-300', skipped: 'bg-white/5 text-muted' }
const STATUS_TEXT: Record<string, string> = { sent: 'enviado', pending: 'na fila', failed: 'falhou', skipped: 'sem canal' }

const resp = usePoll(() => api.get<SettingsResp>('/admin/settings'))
const alerts = usePoll(() => api.get<AlertRow[]>('/admin/notifications'), 15000)
const s = ref<Settings | null>(null)
watch(resp.data, (d) => { if (d && !s.value) s.value = { ...d.settings, discordTypes: [...d.settings.discordTypes] } })

const saving = ref(false)
const saved = ref(false)
const saveError = ref<Error | null>(null)
async function save() {
  if (!s.value) return
  saving.value = true; saved.value = false; saveError.value = null
  try {
    await api.put('/admin/settings', s.value)
    saved.value = true
  } catch (e) { saveError.value = e as Error } finally { saving.value = false }
}

const testing = ref(false)
const testOk = ref(false)
const testError = ref<Error | null>(null)
async function test(channel: 'email' | 'discord') {
  testing.value = true; testOk.value = false; testError.value = null
  try {
    await api.post('/admin/settings/test', { channel })
    testOk.value = true
    alerts.reload()
  } catch (e) { testError.value = e as Error } finally { testing.value = false }
}

const numbers: { key: keyof Settings; label: string; hint: string; min: number; max: number; group: 'mon' | 'alert' | 'server' | 'probe' }[] = [
  { key: 'retries', label: 'Tentativas extras antes de dar offline', hint: 'Evita falso positivo: só marca offline se falhar todas.', min: 0, max: 5, group: 'mon' },
  { key: 'retryDelaySeconds', label: 'Espera entre tentativas (segundos)', hint: 'Tempo entre uma tentativa e outra.', min: 1, max: 60, group: 'mon' },
  { key: 'sslWarningDays', label: 'Avisar SSL com antecedência (dias)', hint: 'Alerta quando o certificado estiver perto de vencer.', min: 1, max: 90, group: 'mon' },
  { key: 'domainWarningDays', label: 'Avisar domínio com antecedência (dias)', hint: 'Alerta quando o domínio estiver perto de vencer.', min: 1, max: 180, group: 'mon' },
  { key: 'alertCooldownMinutes', label: 'Agrupar alertas repetidos (minutos)', hint: 'O mesmo alerta da mesma loja não é repetido dentro desse tempo.', min: 1, max: 1440, group: 'alert' },
  { key: 'recurringThreshold', label: 'Falhas recorrentes a partir de', hint: 'Quantidade de incidentes em 24h para avisar falha recorrente.', min: 2, max: 50, group: 'alert' },
  { key: 'contentChangePercent', label: 'Mudança estranha: % do texto que muda', hint: 'Avisa quando essa parte do texto da página inicial muda de uma vez. Script de domínio novo sempre avisa.', min: 10, max: 95, group: 'alert' },
  { key: 'ddosMinRpm', label: 'DDoS: a partir de (acessos/min)', hint: 'Mínimo de acessos por minuto para considerar ataque.', min: 50, max: 1000000, group: 'server' },
  { key: 'ddosMultiplier', label: 'DDoS: vezes acima do normal', hint: 'E quantas vezes acima da média das últimas 24h.', min: 2, max: 100, group: 'server' },
  { key: 'ipFloodRpm', label: 'Um IP: acessos/min exagerados', hint: 'Avisa quando um único IP passa disso.', min: 10, max: 100000, group: 'server' },
  { key: 'loginPerIpRpm', label: 'Força bruta: logins/min por IP', hint: 'Tentativas de login por minuto de um mesmo IP.', min: 2, max: 1000, group: 'server' },
  { key: 'scanPerIp', label: 'Varredura: pedidos suspeitos por IP', hint: 'Pedidos tipo .env, wp-login, SQL injection por minuto.', min: 2, max: 10000, group: 'server' },
  { key: 'serverSilentMinutes', label: 'Agente sem sinal (minutos)', hint: 'Avisa se o servidor parar de mandar dados.', min: 2, max: 120, group: 'server' },
  { key: 'probeConfirmSeconds', label: 'Esperar as sondas (segundos)', hint: 'Tempo máximo esperando as sondas confirmarem. Depois decide com quem respondeu.', min: 20, max: 300, group: 'probe' },
  { key: 'probeRoutineMinutes', label: 'Teste de rotina das sondas (minutos)', hint: 'De quanto em quanto tempo cada sonda testa cada loja (para mostrar na tela da loja).', min: 1, max: 60, group: 'probe' },
  { key: 'probeSilentMinutes', label: 'Sonda sem sinal (minutos)', hint: 'Sonda sem dar sinal por esse tempo sai da votação e a equipe é avisada.', min: 2, max: 60, group: 'probe' },
]
</script>

<template>
  <PageHeader title="Configurações">
    <template #subtitle>Regras de monitoramento e alertas</template>
    <template #actions>
      <button class="btn-primary" :disabled="saving || !s" @click="save"><Save class="h-4 w-4" /> Salvar</button>
    </template>
  </PageHeader>

  <Spinner v-if="!resp.data.value || !s" />
  <template v-else>
    <ErrorBox :error="saveError" class="mb-4" />
    <div v-if="saved" class="mb-4 rounded-lg border border-ok/30 bg-ok/10 px-3 py-2 text-sm text-green-300">Configurações salvas.</div>

    <div class="grid gap-6 xl:grid-cols-2">
      <Card title="Monitoramento">
        <div class="grid gap-4 sm:grid-cols-2">
          <div v-for="n in numbers.filter((x) => x.group === 'mon')" :key="n.key">
            <label class="label">{{ n.label }}</label>
            <input v-model.number="(s[n.key] as number)" type="number" class="input" :min="n.min" :max="n.max" />
            <p class="mt-1 text-[11px] text-muted">{{ n.hint }}</p>
          </div>
        </div>
        <p class="mt-4 text-xs text-muted">Intervalo de verificação, limite de lentidão e timeout são ajustados em cada loja (botão “Configurar”).</p>
      </Card>

      <Card title="Alertas">
        <div class="grid gap-4 sm:grid-cols-2">
          <div v-for="n in numbers.filter((x) => x.group === 'alert')" :key="n.key">
            <label class="label">{{ n.label }}</label>
            <input v-model.number="(s[n.key] as number)" type="number" class="input" :min="n.min" :max="n.max" />
            <p class="mt-1 text-[11px] text-muted">{{ n.hint }}</p>
          </div>
        </div>
        <div class="mt-5">
          <div class="label">Enviar no Discord (servidor do suporte)</div>
          <div class="grid gap-1.5 sm:grid-cols-2">
            <label v-for="a in resp.data.value.alertTypes" :key="a.type" class="flex items-center gap-2 text-sm text-slate-300">
              <input v-model="s.discordTypes" type="checkbox" class="accent-blue-500" :value="a.type" />
              {{ a.label }}
            </label>
          </div>
          <p class="mt-2 text-xs text-muted">Quem recebe cada alerta por e-mail é definido em Funcionários.</p>
        </div>
      </Card>

      <Card title="Servidor principal (agente)">
        <div class="grid gap-4 sm:grid-cols-2">
          <div v-for="n in numbers.filter((x) => x.group === 'server')" :key="n.key">
            <label class="label">{{ n.label }}</label>
            <input v-model.number="(s[n.key] as number)" type="number" class="input" :min="n.min" :max="n.max" />
            <p class="mt-1 text-[11px] text-muted">{{ n.hint }}</p>
          </div>
        </div>
      </Card>

      <Card title="Teste de outros lugares (sondas)">
        <div class="grid gap-4 sm:grid-cols-2">
          <div v-for="n in numbers.filter((x) => x.group === 'probe')" :key="n.key">
            <label class="label">{{ n.label }}</label>
            <input v-model.number="(s[n.key] as number)" type="number" class="input" :min="n.min" :max="n.max" />
            <p class="mt-1 text-[11px] text-muted">{{ n.hint }}</p>
          </div>
        </div>
        <p class="mt-4 text-xs text-muted">As sondas são instaladas no menu Locais de teste.</p>
      </Card>

      <Card title="Canais de notificação">
        <div class="space-y-3">
          <div class="flex items-center justify-between gap-3 rounded-lg border border-line bg-panel-2 px-3 py-3">
            <div class="flex items-center gap-3">
              <Mail class="h-5 w-5 text-blue-400" />
              <div><div class="text-sm font-medium text-white">E-mail (SMTP)</div><div class="text-xs text-muted">Variáveis MAIL_* no arquivo .env do servidor</div></div>
            </div>
            <div class="flex items-center gap-2">
              <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="resp.data.value.channels.email ? 'bg-ok/15 text-green-300' : 'bg-white/5 text-muted'">{{ resp.data.value.channels.email ? 'configurado' : 'não configurado' }}</span>
              <button class="btn-ghost px-2.5 py-1 text-xs" :disabled="!resp.data.value.channels.email || testing" @click="test('email')"><Send class="h-3 w-3" /> Testar</button>
            </div>
          </div>
          <div class="flex items-center justify-between gap-3 rounded-lg border border-line bg-panel-2 px-3 py-3">
            <div class="flex items-center gap-3">
              <MessageCircle class="h-5 w-5 text-indigo-400" />
              <div><div class="text-sm font-medium text-white">Discord (webhook)</div><div class="text-xs text-muted">Variável DISCORD_WEBHOOK_URL no .env</div></div>
            </div>
            <div class="flex items-center gap-2">
              <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="resp.data.value.channels.discord ? 'bg-ok/15 text-green-300' : 'bg-white/5 text-muted'">{{ resp.data.value.channels.discord ? 'configurado' : 'não configurado' }}</span>
              <button class="btn-ghost px-2.5 py-1 text-xs" :disabled="!resp.data.value.channels.discord || testing" @click="test('discord')"><Send class="h-3 w-3" /> Testar</button>
            </div>
          </div>
          <div v-if="testOk" class="text-sm text-green-300">Mensagem de teste enviada.</div>
          <ErrorBox :error="testError" />
          <p class="text-xs text-muted">Fonte dos clientes: <b class="text-slate-300">{{ resp.data.value.clientSource === 'mock' ? 'dados fictícios (teste)' : 'sistema interno' }}</b></p>
        </div>
      </Card>

      <Card title="Últimos alertas disparados" body-class="max-h-80 overflow-y-auto">
        <div v-if="!alerts.data.value?.length" class="p-4 text-sm text-muted">Nenhum alerta ainda.</div>
        <ul v-else class="divide-y divide-line">
          <li v-for="n in alerts.data.value" :key="n.id" class="flex items-start justify-between gap-3 px-4 py-2.5 text-sm">
            <div class="min-w-0">
              <div class="truncate text-slate-200">{{ n.title }}</div>
              <div class="text-xs text-muted">{{ fmtDateTime(n.created_at) }}{{ n.last_error ? ` · ${n.last_error}` : '' }}</div>
            </div>
            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px]" :class="STATUS_CLASS[n.status]">{{ STATUS_TEXT[n.status] ?? n.status }}</span>
          </li>
        </ul>
      </Card>
    </div>
  </template>
</template>
