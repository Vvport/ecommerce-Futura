<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import { AlertTriangle, BarChart3, Building2, Server, ChevronRight, Globe, LayoutDashboard, LogOut, MapPin, Menu, ScrollText, Settings, UserCircle, Users, X } from 'lucide-vue-next'
import Logo from './Logo.vue'
import { api } from '../lib/api'
import { useAuth } from '../lib/auth'
import { ROLE_LABEL } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const { user, isAdmin, logout } = useAuth()
const open = ref(false)
const route = useRoute()
const { data: summary } = usePoll(() => api.get<{ active_incidents: number; offline: number; servers_alert: number }>('/dashboard/summary'), 15000)

const nav = computed(() => [
  { to: '/', label: 'Dashboard', icon: LayoutDashboard, exact: true },
  { to: '/lojas', label: 'Lojas', icon: Globe, badge: summary.value?.offline ? { n: summary.value.offline, c: 'bg-bad' } : null },
  { to: '/clientes', label: 'Clientes', icon: Building2 },
  { to: '/incidentes', label: 'Incidentes', icon: AlertTriangle, badge: summary.value?.active_incidents ? { n: summary.value.active_incidents, c: 'bg-brand-strong' } : null },
  { to: '/servidores', label: 'Servidores', icon: Server, badge: summary.value?.servers_alert ? { n: summary.value.servers_alert, c: 'bg-bad' } : null },
  { to: '/locais', label: 'Locais de teste', icon: MapPin },
  { to: '/relatorios', label: 'Histórico e relatórios', icon: BarChart3 },
])
const adminNav = [
  { to: '/funcionarios', label: 'Funcionários', icon: Users },
  { to: '/configuracoes', label: 'Configurações', icon: Settings },
  { to: '/auditoria', label: 'Auditoria', icon: ScrollText },
]
const isActive = (to: string, exact?: boolean) => (exact ? route.path === to : route.path.startsWith(to))
const linkCls = (active: boolean) =>
  `group flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition ${active ? 'bg-brand/12 text-white ring-1 ring-inset ring-brand/25' : 'text-slate-400 hover:bg-white/[0.03] hover:text-slate-100'}`
</script>

<template>
  <div class="flex h-full">
    <template v-for="mobile in [false, true]" :key="String(mobile)">
      <div v-if="mobile ? open : true" :class="mobile ? 'fixed inset-0 z-40 lg:hidden' : 'hidden w-64 shrink-0 border-r border-line bg-[#090c13] lg:block'">
        <div v-if="mobile" class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="open = false" />
        <aside class="flex h-full flex-col" :class="mobile ? 'absolute inset-y-0 left-0 w-72 border-r border-line bg-[#090c13]' : ''">
          <div class="flex h-16 items-center justify-between px-5">
            <Logo />
            <button v-if="mobile" class="text-muted" aria-label="Fechar menu" @click="open = false"><X class="h-5 w-5" /></button>
          </div>
          <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-2">
            <RouterLink v-for="n in nav" :key="n.to" :to="n.to" :class="linkCls(isActive(n.to, n.exact))" @click="open = false">
              <component :is="n.icon" class="h-4 w-4 shrink-0" />
              <span class="flex-1">{{ n.label }}</span>
              <span v-if="n.badge" class="rounded-full px-1.5 text-[11px] font-semibold text-white" :class="n.badge.c">{{ n.badge.n }}</span>
            </RouterLink>
            <template v-if="isAdmin">
              <div class="px-3 pt-5 pb-1 text-[10px] font-semibold tracking-[0.14em] text-slate-500 uppercase">Administração</div>
              <RouterLink v-for="n in adminNav" :key="n.to" :to="n.to" :class="linkCls(isActive(n.to))" @click="open = false">
                <component :is="n.icon" class="h-4 w-4 shrink-0" />
                <span>{{ n.label }}</span>
              </RouterLink>
            </template>
          </nav>
          <div class="border-t border-line p-3">
            <RouterLink to="/conta" :class="linkCls(isActive('/conta'))" @click="open = false">
              <UserCircle class="h-4 w-4" />
              <span class="min-w-0 flex-1">
                <span class="block truncate text-slate-200">{{ user?.name }}</span>
                <span class="block text-[11px] text-muted">{{ ROLE_LABEL[user?.role ?? 'support'] }}</span>
              </span>
              <ChevronRight class="h-4 w-4 opacity-40" />
            </RouterLink>
            <button class="mt-1 flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm text-slate-400 transition hover:bg-white/[0.03] hover:text-red-300" @click="logout">
              <LogOut class="h-4 w-4" /> Sair
            </button>
          </div>
        </aside>
      </div>
    </template>

    <div class="flex min-w-0 flex-1 flex-col">
      <header class="flex h-14 items-center gap-3 border-b border-line px-4 lg:hidden">
        <button aria-label="Abrir menu" class="text-slate-300" @click="open = true"><Menu class="h-5 w-5" /></button>
        <Logo />
      </header>
      <main class="min-w-0 flex-1 overflow-y-auto">
        <div class="mx-auto max-w-[1400px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
          <RouterView :key="route.fullPath.split('?')[0]" />
        </div>
      </main>
    </div>
  </div>
</template>
