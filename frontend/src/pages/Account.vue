<script setup lang="ts">
import { ref } from 'vue'
import { KeyRound } from 'lucide-vue-next'
import Card from '../components/Card.vue'
import ErrorBox from '../components/ErrorBox.vue'
import Logo from '../components/Logo.vue'
import PageHeader from '../components/PageHeader.vue'
import { api } from '../lib/api'
import { useAuth } from '../lib/auth'
import { ROLE_LABEL } from '../lib/format'

defineProps<{ forced?: boolean }>()
const { user, refresh, logout } = useAuth()
const current = ref('')
const next = ref('')
const confirm = ref('')
const error = ref<Error | null>(null)
const ok = ref(false)

async function submit() {
  error.value = null
  ok.value = false
  if (next.value !== confirm.value) return (error.value = new Error('As senhas não conferem'))
  try {
    await api.post('/auth/password', { current: current.value, next: next.value })
    ok.value = true
    current.value = next.value = confirm.value = ''
    await refresh()
  } catch (e) {
    error.value = e as Error
  }
}
</script>

<template>
  <div v-if="forced" class="grid min-h-full place-items-center px-4">
    <div class="w-full max-w-sm">
      <div class="mb-6 flex justify-center"><Logo /></div>
      <div class="card p-6">
        <h1 class="text-lg font-semibold text-white">Crie uma nova senha</h1>
        <p class="mt-1 mb-4 text-sm text-muted">Por segurança, troque a senha provisória antes de continuar.</p>
        <form class="space-y-4" @submit.prevent="submit">
          <div><label class="label">Senha atual</label><input v-model="current" class="input" type="password" required autocomplete="current-password" /></div>
          <div><label class="label">Nova senha (mínimo 8 caracteres)</label><input v-model="next" class="input" type="password" required minlength="8" autocomplete="new-password" /></div>
          <div><label class="label">Repita a nova senha</label><input v-model="confirm" class="input" type="password" required autocomplete="new-password" /></div>
          <ErrorBox :error="error" />
          <button class="btn-primary"><KeyRound class="h-4 w-4" /> Salvar nova senha</button>
        </form>
        <button class="mt-3 text-xs text-muted hover:text-slate-200" @click="logout">Sair</button>
      </div>
    </div>
  </div>
  <template v-else>
    <PageHeader title="Minha conta"><template #subtitle>{{ user?.name }} · {{ user?.email }} · {{ ROLE_LABEL[user?.role ?? 'support'] }}</template></PageHeader>
    <Card title="Trocar senha" class="max-w-md">
      <form class="space-y-4" @submit.prevent="submit">
        <div><label class="label">Senha atual</label><input v-model="current" class="input" type="password" required autocomplete="current-password" /></div>
        <div><label class="label">Nova senha (mínimo 8 caracteres)</label><input v-model="next" class="input" type="password" required minlength="8" autocomplete="new-password" /></div>
        <div><label class="label">Repita a nova senha</label><input v-model="confirm" class="input" type="password" required autocomplete="new-password" /></div>
        <ErrorBox :error="error" />
        <div v-if="ok" class="rounded-lg border border-ok/30 bg-ok/10 px-3 py-2 text-sm text-green-300">Senha alterada.</div>
        <button class="btn-primary"><KeyRound class="h-4 w-4" /> Salvar nova senha</button>
      </form>
    </Card>
  </template>
</template>
