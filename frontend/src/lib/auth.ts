import { computed, ref } from 'vue'
import { api, type User } from './api'

const user = ref<User | null>(null)
const loading = ref(true)

window.addEventListener('monitorly:logout', () => (user.value = null))

export function useAuth() {
  return {
    user,
    loading,
    isAdmin: computed(() => user.value?.role === 'admin'),
    async refresh() {
      try {
        user.value = await api.get<User>('/auth/me')
      } catch {
        user.value = null
      } finally {
        loading.value = false
      }
    },
    async login(email: string, password: string) {
      user.value = await api.post<User>('/auth/login', { email, password })
    },
    async logout() {
      await api.post('/auth/logout').catch(() => {})
      user.value = null
    },
  }
}
