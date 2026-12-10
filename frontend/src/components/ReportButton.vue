<script setup lang="ts">
import { ref } from 'vue'
import { FileDown } from 'lucide-vue-next'
import { api, qs } from '../lib/api'

const props = withDefaults(defineProps<{ clientId: number; from?: string; to?: string; type?: string; label?: string }>(), { label: 'Relatório PDF' })
const busy = ref(false)
const error = ref('')

/** Baixa o relatório em PDF do cliente para o período escolhido. */
async function download() {
  busy.value = true
  error.value = ''
  try {
    const res = await api.blob(`/reports/client/${props.clientId}/pdf${qs({ from: props.from, to: props.to, type: props.type })}`)
    const name = String(res.headers['content-disposition'] ?? '').match(/filename="?([^";]+)"?/)?.[1] ?? 'relatorio.pdf'
    const a = document.createElement('a')
    a.href = URL.createObjectURL(res.data)
    a.download = name
    a.click()
    URL.revokeObjectURL(a.href)
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <button class="btn-primary" :disabled="busy" :title="error" @click="download">
    <FileDown class="h-4 w-4" /> {{ busy ? 'Gerando…' : error ? 'Tentar de novo' : label }}
  </button>
</template>
