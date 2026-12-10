<script setup lang="ts">
import { computed, ref } from 'vue'
import { CheckCircle2, ShieldAlert, ShieldCheck } from 'lucide-vue-next'
import Card from './Card.vue'
import Spinner from './Spinner.vue'
import { api, type ContentChange, type ContentInfo } from '../lib/api'
import { fmtDateTime, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const props = defineProps<{ storeId: number }>()
const info = usePoll(() => api.get<ContentInfo>(`/stores/${props.storeId}/content`), 30000)
const accepting = ref(false)
const error = ref<string | null>(null)

const open = computed(() => info.data.value?.open ?? null)
const past = computed(() => (info.data.value?.history ?? []).filter((c) => c.status !== 'aberta').slice(0, 5))

async function accept(c: ContentChange) {
  const msg = c.suspicious
    ? `Confirma que o código de ${c.new_domains.join(', ')} é de vocês (não é invasão)? A página atual vira a nova base.`
    : 'Aceitar a página atual como a nova base? Os próximos alertas vão comparar com ela.'
  if (!window.confirm(msg)) return
  error.value = null
  accepting.value = true
  try {
    await api.post(`/stores/${props.storeId}/content/${c.id}/accept`)
    await info.reload()
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    accepting.value = false
  }
}

const STATUS: Record<string, string> = { aceita: 'Aceita', normalizada: 'Voltou ao normal sozinha' }
</script>

<template>
  <Card>
    <template #title><span class="flex items-center gap-2"><ShieldCheck class="h-4 w-4 text-blue-400" /> Mudança estranha na página</span></template>
    <Spinner v-if="!info.data.value" />
    <template v-else>
      <div v-if="!info.data.value.enabled" class="rounded-lg border border-line bg-white/[0.02] px-3 py-2 text-sm text-muted">
        Desligado para esta loja (em Configurar).
      </div>

      <!-- Alerta aberto -->
      <div v-else-if="open" class="rounded-lg border px-4 py-3" :class="open.suspicious ? 'border-bad/40 bg-bad/10' : 'border-warn/30 bg-warn/10'">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="flex items-start gap-2">
            <ShieldAlert class="mt-0.5 h-5 w-5 shrink-0" :class="open.suspicious ? 'text-red-300' : 'text-yellow-300'" />
            <div>
              <div class="font-semibold" :class="open.suspicious ? 'text-red-200' : 'text-yellow-200'">
                {{ open.suspicious ? 'Possível invasão: código externo novo na página' : 'A página mudou de forma estranha' }}
              </div>
              <div class="text-xs text-muted">
                Detectado {{ timeAgo(open.detected_at) }} ({{ fmtDateTime(open.detected_at) }}) · visto em {{ open.seen_count }} verificação(ões), a última {{ timeAgo(open.last_seen_at) }}
              </div>
            </div>
          </div>
          <button class="btn-primary" :disabled="accepting" @click="accept(open)"><CheckCircle2 class="h-4 w-4" /> Aceitar mudança como nova base</button>
        </div>
        <ul class="mt-3 space-y-1 text-sm text-slate-200">
          <li v-for="(r, i) in open.reasons" :key="i">• {{ r.text }}</li>
        </ul>
        <div v-if="open.new_domains.length" class="mt-3 flex flex-wrap gap-1.5">
          <span v-for="d in open.new_domains" :key="d" class="rounded bg-bad/20 px-2 py-0.5 font-mono text-xs text-red-200">{{ d }}</span>
        </div>
        <p class="mt-3 text-xs text-muted">
          {{ open.suspicious
            ? 'Confira com o time se esse código é de vocês. Se não for, pode ser invasão (ex.: script que rouba cartão). Este alerta não fecha sozinho.'
            : 'Pode ser alteração legítima ou erro de deploy. Se a página voltar ao normal, o alerta fecha sozinho.' }}
        </p>
      </div>

      <div v-else class="flex items-center gap-2 rounded-lg border border-ok/25 bg-ok/10 px-3 py-2 text-sm text-green-200">
        <ShieldCheck class="h-4 w-4" />
        {{ info.data.value.baseline ? 'Sem mudanças estranhas. A página está igual à base.' : 'A base é guardada na próxima verificação em que a loja estiver no ar.' }}
      </div>
      <div v-if="error" class="mt-3 rounded-lg border border-bad/30 bg-bad/10 px-3 py-2 text-sm text-red-200">{{ error }}</div>

      <!-- Base atual -->
      <div v-if="info.data.value.baseline" class="mt-4 grid gap-4 text-sm md:grid-cols-2">
        <div>
          <div class="text-xs text-muted">Base atual</div>
          <div class="mt-1 text-slate-200">Título: <span class="text-white">{{ info.data.value.baseline.title || '(sem título)' }}</span></div>
          <div class="text-xs text-muted">
            {{ info.data.value.baseline.word_count }} palavras · guardada em {{ fmtDateTime(info.data.value.baseline.captured_at) }}
            <template v-if="info.data.value.baseline.accepted_by_name"> · última aceita por {{ info.data.value.baseline.accepted_by_name }}</template>
          </div>
          <div class="mt-1 text-xs text-muted">Avisa quando {{ info.data.value.threshold }}% ou mais do texto muda de uma vez, o título muda, a página fica vazia ou aparece domínio externo novo. Preço, data, hora e estoque são ignorados.</div>
        </div>
        <div>
          <div class="text-xs text-muted">Domínios externos conhecidos ({{ info.data.value.baseline.domains.length }})</div>
          <div class="mt-1 flex max-h-24 flex-wrap gap-1.5 overflow-auto">
            <span v-for="d in info.data.value.baseline.domains" :key="d" class="rounded bg-white/5 px-2 py-0.5 font-mono text-xs text-slate-300">{{ d }}</span>
            <span v-if="!info.data.value.baseline.domains.length" class="text-xs text-muted">nenhum</span>
          </div>
        </div>
      </div>

      <!-- Histórico -->
      <div v-if="past.length" class="mt-4">
        <div class="mb-1 text-xs text-muted">Alertas anteriores</div>
        <ul class="divide-y divide-line text-sm">
          <li v-for="c in past" :key="c.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
            <span class="min-w-0 truncate text-slate-200">
              <span :class="c.suspicious ? 'text-red-300' : 'text-yellow-300'">{{ c.suspicious ? 'Código externo novo' : 'Página mudou' }}</span>
              · {{ c.reasons.map((r) => r.text).join(' · ') }}
            </span>
            <span class="shrink-0 text-xs text-muted">{{ fmtDateTime(c.detected_at) }} · {{ STATUS[c.status] }}<template v-if="c.resolved_by_name"> por {{ c.resolved_by_name }}</template></span>
          </li>
        </ul>
      </div>
    </template>
  </Card>
</template>
