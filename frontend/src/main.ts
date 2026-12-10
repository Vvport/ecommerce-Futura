import { createApp } from 'vue'
import './style.css'
import App from './App.vue'
import { useAuth } from './lib/auth'
import { router } from './router'

useAuth().refresh()
createApp(App).use(router).mount('#app')
