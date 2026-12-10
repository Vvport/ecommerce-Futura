<script setup lang="ts">
import Layout from './components/Layout.vue'
import Spinner from './components/Spinner.vue'
import Account from './pages/Account.vue'
import Login from './pages/Login.vue'
import { useAuth } from './lib/auth'
import { router } from './router'
import { watch } from 'vue'

const { user, loading } = useAuth()

// Se alguém do suporte estiver numa tela de admin (ex.: depois de trocar de usuário), volta ao início.
watch(user, (u) => {
  if (u && u.role !== 'admin' && router.currentRoute.value.meta.adminOnly) router.replace('/')
})
</script>

<template>
  <div v-if="loading" class="flex min-h-screen items-center justify-center"><Spinner /></div>
  <Login v-else-if="!user" />
  <Account v-else-if="user.must_change_password" forced />
  <Layout v-else />
</template>
