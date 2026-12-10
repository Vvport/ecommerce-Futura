<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import Modal from './Modal.vue'
import ErrorBox from './ErrorBox.vue'
import { api, type Client, type Store } from '../lib/api'
import { usePoll } from '../lib/usePoll'

const emit = defineEmits<{ close: [] }>()
const { data: clients } = usePoll(() => api.get<Client[]>('/clients'))
const form = reactive({ client_id: 0, name: '', url: 'https://', interval_minutes: 5, slow_threshold_ms: 3000 })
const error = ref<Error | null>(null)
const router = useRouter()

async function submit() {
  error.value = null
  try {
    const s = await api.post<Store>('/stores', form)
    router.push(`/lojas/${s.id}`)
  } catch (e) {
    error.value = e as Error
  }
}
</script>

<template>
  <Modal title="Adicionar loja manualmente" @close="emit('close')">
    <form class="space-y-4" @submit.prevent="submit">
      <p class="text-xs text-muted">Normalmente as lojas vêm do sistema interno. Use isto para lojas que ainda não estão lá.</p>
      <div>
        <label class="label">Cliente</label>
        <select v-model.number="form.client_id" class="input" required>
          <option :value="0" disabled>Selecione…</option>
          <option v-for="c in clients ?? []" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
      </div>
      <div><label class="label">Nome da loja</label><input v-model="form.name" class="input" required /></div>
      <div><label class="label">URL</label><input v-model="form.url" class="input" type="url" required /></div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="label">Verificar a cada</label>
          <select v-model.number="form.interval_minutes" class="input">
            <option v-for="m in [1, 3, 5, 10]" :key="m" :value="m">{{ m }} min</option>
          </select>
        </div>
        <div><label class="label">Lento acima de (ms)</label><input v-model.number="form.slow_threshold_ms" class="input" type="number" min="200" /></div>
      </div>
      <ErrorBox :error="error" />
      <div class="flex justify-end gap-2">
        <button type="button" class="btn-ghost" @click="emit('close')">Cancelar</button>
        <button class="btn-primary">Adicionar</button>
      </div>
    </form>
  </Modal>
</template>
