import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from './lib/auth'
import Account from './pages/Account.vue'

const admin = { adminOnly: true }

export const router = createRouter({
  history: createWebHistory(),
  scrollBehavior: () => ({ top: 0 }),
  routes: [
    { path: '/', component: () => import('./pages/Dashboard.vue') },
    { path: '/lojas', component: () => import('./pages/Stores.vue') },
    { path: '/lojas/:id', component: () => import('./pages/StoreDetail.vue') },
    { path: '/clientes', component: () => import('./pages/Clients.vue') },
    { path: '/clientes/:id', component: () => import('./pages/ClientDetail.vue') },
    { path: '/incidentes', component: () => import('./pages/Incidents.vue') },
    { path: '/incidentes/:id', component: () => import('./pages/IncidentDetail.vue') },
    { path: '/servidores', component: () => import('./pages/Servers.vue') },
    { path: '/servidores/:id', component: () => import('./pages/ServerDetail.vue') },
    { path: '/locais', component: () => import('./pages/Probes.vue') },
    { path: '/relatorios', component: () => import('./pages/Reports.vue') },
    { path: '/conta', component: Account },
    { path: '/funcionarios', component: () => import('./pages/Team.vue'), meta: admin },
    { path: '/configuracoes', component: () => import('./pages/Settings.vue'), meta: admin },
    { path: '/auditoria', component: () => import('./pages/Audit.vue'), meta: admin },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

// Telas de administrador: quem é do suporte volta para o painel.
router.beforeEach((to) => {
  const { user } = useAuth()
  if (to.meta.adminOnly && user.value && user.value.role !== 'admin') return '/'
})
