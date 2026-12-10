<script setup lang="ts">
import { ref } from 'vue'
import { Loader2, Lock, ShieldCheck } from 'lucide-vue-next'
import Logo from '../components/Logo.vue'
import ErrorBox from '../components/ErrorBox.vue'
import { useAuth } from '../lib/auth'

const { login } = useAuth()
const email = ref('')
const password = ref('')
const error = ref<Error | null>(null)
const busy = ref(false)

async function submit() {
  busy.value = true
  error.value = null
  try {
    await login(email.value, password.value)
  } catch (e) {
    error.value = e as Error
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="relative grid min-h-full place-items-center overflow-hidden px-4 py-12">
    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top,rgba(37,99,235,0.18),transparent_60%)]" />
    <div class="pointer-events-none absolute inset-0 [background-image:linear-gradient(#94a3b8_1px,transparent_1px),linear-gradient(90deg,#94a3b8_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_center,black,transparent_70%)] [background-size:44px_44px] opacity-[0.07]" />
    <div class="relative w-full max-w-sm">
      <div class="mb-8 flex justify-center"><Logo /></div>
      <form class="card space-y-4 p-6 shadow-2xl shadow-black/50" @submit.prevent="submit">
        <div>
          <h1 class="text-lg font-semibold text-white">Entrar no painel</h1>
          <p class="mt-1 text-sm text-muted">Acesso restrito à equipe da Futura Sistemas.</p>
        </div>
        <div><label class="label" for="email">E-mail</label><input id="email" v-model="email" class="input" type="email" autocomplete="username" required /></div>
        <div><label class="label" for="password">Senha</label><input id="password" v-model="password" class="input" type="password" autocomplete="current-password" required /></div>
        <ErrorBox :error="error" />
        <button class="btn-primary w-full" :disabled="busy">
          <Loader2 v-if="busy" class="h-4 w-4 animate-spin" /><Lock v-else class="h-4 w-4" /> Entrar
        </button>
      </form>
      <p class="mt-6 flex items-center justify-center gap-1.5 text-xs text-slate-500"><ShieldCheck class="h-3.5 w-3.5" /> Conexão protegida · acessos registrados</p>
    </div>
  </div>
</template>
