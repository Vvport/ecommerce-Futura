import { createApp } from 'vue'
import './style.css'

// Painel de status do cliente: página pública, sem login e sem o painel interno.
if (location.pathname.startsWith('/status/')) {
  import('./pages/PublicStatus.vue').then((m) => createApp(m.default).mount('#app'))
} else {
  Promise.all([import('./App.vue'), import('./lib/auth'), import('./router')]).then(([App, auth, r]) => {
    auth.useAuth().refresh()
    createApp(App.default).use(r.router).mount('#app')
  })
}
