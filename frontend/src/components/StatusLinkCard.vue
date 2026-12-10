<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { Check, Copy, ExternalLink, Link2, Power, RotateCw } from 'lucide-vue-next'
import Card from './Card.vue'
import { api } from '../lib/api'
import { useAuth } from '../lib/auth'
import { timeAgo } from '../lib/format'

const props = defineProps<{ clientId: number; url: string | null; viewedAt: string | null }>()
const emit = defineEmits<{ changed: [] }>()
const { isAdmin } = useAuth()

const link = ref(props.url)
watch(() => props.url, (u) => (link.value = u))
const input = ref<HTMLInputElement | null>(null)
const copied = ref(false)
const busy = ref(false)
const err = ref<string | null>(null)

async function copy() {
  if (!link.value) return
  try {
    await navigator.clipboard.writeText(link.value)
  } catch {
    // navigator.clipboard só funciona em HTTPS; em http:// usa o jeito antigo
    input.value?.select()
    document.execCommand('copy')
  }
  copied.value = true
  setTimeout(() => (copied.value = false), 2000)
}

async function generate() {
  if (link.value && !window.confirm('Gerar um link novo? O link antigo para de funcionar na hora e o cliente vai precisar do novo.')) return
  if (await run(() => api.post<{ url: string }>(`/clients/${props.clientId}/status-link`))) {
    await nextTick()
    await copy()
  }
}

async function disable() {
  if (!window.confirm('Desligar o painel do cliente? O link para de funcionar.')) return
  await run(() => api.del<{ url: null }>(`/clients/${props.clientId}/status-link`))
}

async function run(fn: () => Promise<{ url: string | null }>) {
  busy.value = true
  err.value = null
  try {
    link.value = (await fn()).url
    emit('changed')
    return true
  } catch (e) {
    err.value = (e as Error).message
    return false
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Card title="Painel do cliente">
    <p class="text-sm text-muted">Link para o cliente ver, sem login, o vencimento do domínio, o certificado SSL e a replicação com o ERP. Não mostra IPs nem incidentes.</p>
    <template v-if="link">
      <div class="mt-3 flex gap-2">
        <input ref="input" :value="link" readonly class="input font-mono text-xs" @focus="($event.target as HTMLInputElement).select()" />
        <button class="btn-primary shrink-0" @click="copy"><component :is="copied ? Check : Copy" class="h-4 w-4" />{{ copied ? 'Copiado' : 'Copiar' }}</button>
      </div>
      <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
        <span>Último acesso do cliente: {{ viewedAt ? timeAgo(viewedAt) : 'ainda não abriu' }}</span>
        <a :href="link" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-blue-300 hover:text-blue-200"><ExternalLink class="h-3.5 w-3.5" />Abrir</a>
      </div>
      <div v-if="isAdmin" class="mt-3 flex flex-wrap gap-2">
        <button class="btn-ghost" :disabled="busy" @click="generate"><RotateCw class="h-4 w-4" />Gerar link novo</button>
        <button class="btn-danger" :disabled="busy" @click="disable"><Power class="h-4 w-4" />Desligar</button>
      </div>
    </template>
    <template v-else>
      <button v-if="isAdmin" class="btn-primary mt-3" :disabled="busy" @click="generate"><Link2 class="h-4 w-4" />Gerar link do cliente</button>
      <p v-else class="mt-3 text-sm text-slate-300">Ainda sem link. Peça a um administrador para gerar.</p>
    </template>
    <p v-if="err" class="mt-2 text-sm text-red-300">{{ err }}</p>
  </Card>
</template>
