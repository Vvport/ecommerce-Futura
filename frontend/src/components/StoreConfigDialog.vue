<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import Modal from './Modal.vue'
import ErrorBox from './ErrorBox.vue'
import { api, type Store } from '../lib/api'

const props = defineProps<{ store: Store }>()
const emit = defineEmits<{ close: []; saved: [] }>()
const form = reactive({
  active: props.store.active,
  interval_minutes: props.store.interval_minutes,
  timeout_ms: props.store.timeout_ms,
  slow_threshold_ms: props.store.slow_threshold_ms,
  content_watch: props.store.content_watch ?? true,
})
const error = ref<Error | null>(null)
const router = useRouter()

async function submit() {
  try {
    await api.patch(`/stores/${props.store.id}`, form)
    emit('saved')
    emit('close')
  } catch (e) {
    error.value = e as Error
  }
}
async function remove() {
  if (!window.confirm(`Excluir a loja "${props.store.name}" e todo o histórico dela?`)) return
  try {
    await api.del(`/stores/${props.store.id}`)
    router.push('/lojas')
  } catch (e) {
    error.value = e as Error
  }
}
</script>

<template>
  <Modal title="Configurar monitoramento" @close="emit('close')">
    <form class="space-y-4" @submit.prevent="submit">
      <label class="flex items-center gap-3 rounded-lg border border-line bg-panel-2 px-3 py-2.5 text-sm">
        <input v-model="form.active" type="checkbox" class="h-4 w-4 accent-blue-500" /> Monitoramento ativo
      </label>
      <div>
        <label class="label">Intervalo entre verificações</label>
        <div class="grid grid-cols-4 gap-2">
          <button
            v-for="m in [1, 3, 5, 10]"
            :key="m"
            type="button"
            class="rounded-lg border px-3 py-2 text-sm"
            :class="form.interval_minutes === m ? 'border-brand bg-brand/15 text-white' : 'border-line bg-panel-2 text-muted hover:text-white'"
            @click="form.interval_minutes = m"
          >
            {{ m }} min
          </button>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="label">Lento acima de (ms)</label><input v-model.number="form.slow_threshold_ms" type="number" min="200" max="60000" class="input" /></div>
        <div><label class="label">Timeout (ms)</label><input v-model.number="form.timeout_ms" type="number" min="2000" max="60000" class="input" /></div>
      </div>
      <label class="flex items-start gap-3 rounded-lg border border-line bg-panel-2 px-3 py-2.5 text-sm">
        <input v-model="form.content_watch" type="checkbox" class="mt-0.5 h-4 w-4 accent-blue-500" />
        <span>Alertar mudança estranha na página<span class="block text-xs text-muted">Desligue só se a página inicial desta loja muda demais sozinha.</span></span>
      </label>
      <ErrorBox :error="error" />
      <div class="flex items-center justify-between gap-2">
        <button v-if="store.source === 'manual'" type="button" class="btn-danger" @click="remove">Excluir loja</button>
        <span v-else />
        <div class="flex gap-2">
          <button type="button" class="btn-ghost" @click="emit('close')">Cancelar</button>
          <button class="btn-primary">Salvar</button>
        </div>
      </div>
    </form>
  </Modal>
</template>
