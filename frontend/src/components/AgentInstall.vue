<script setup lang="ts">
import { computed, ref } from 'vue'
import { Check, Copy } from 'lucide-vue-next'

const props = defineProps<{ token: string }>()
const web = ref<'nginx' | 'apache'>('nginx')
const origin = window.location.origin
const log = computed(() => (web.value === 'nginx' ? '/var/log/nginx/access.log' : '/var/log/apache2/access.log'))
const END = 'FIM'
const script = computed(() => [
  'sudo mkdir -p /opt/monitorly-agent && cd /opt/monitorly-agent',
  `sudo curl -fsSL ${origin}/api/agent/script -o monitorly-agent.php`,
  `sudo tee agent.ini >/dev/null <<'${END}'`,
  `url = "${origin}"`,
  `token = "${props.token}"`,
  `access_logs = "${log.value}"`,
  END,
  'sudo chmod 600 agent.ini',
  'sudo php monitorly-agent.php --dry-run',
  "echo '* * * * * root php /opt/monitorly-agent/monitorly-agent.php >> /var/log/monitorly-agent.log 2>&1' | sudo tee /etc/cron.d/monitorly-agent",
].join('\n'))
const copied = ref(false)
async function copy() {
  await navigator.clipboard.writeText(script.value)
  copied.value = true
  setTimeout(() => (copied.value = false), 2000)
}
</script>

<template>
  <div class="space-y-3 text-sm">
    <div class="rounded-lg border border-warn/30 bg-warn/10 px-3 py-2 text-yellow-200">
      Guarde agora: o token aparece só esta vez. Se perder, gere outro na página do servidor.
    </div>
    <div>
      <div class="label">Token do agente</div>
      <code class="block break-all rounded-lg border border-line bg-panel-2 px-3 py-2 font-mono text-xs text-white">{{ token }}</code>
    </div>
    <div class="flex items-center justify-between gap-2">
      <div class="label mb-0">Comandos para rodar no servidor do e-commerce (Linux)</div>
      <div class="flex gap-1 text-xs">
        <button v-for="w in (['nginx', 'apache'] as const)" :key="w" type="button" class="rounded px-2 py-0.5" :class="web === w ? 'bg-brand/20 text-white' : 'text-muted hover:text-white'" @click="web = w">{{ w === 'nginx' ? 'Nginx' : 'Apache' }}</button>
      </div>
    </div>
    <div class="relative">
      <pre class="max-h-64 overflow-auto rounded-lg border border-line bg-[#06080d] p-3 pr-10 font-mono text-[11px] leading-relaxed text-slate-200">{{ script }}</pre>
      <button type="button" class="absolute right-2 top-2 rounded p-1.5 text-muted hover:bg-white/5 hover:text-white" title="Copiar" @click="copy">
        <Check v-if="copied" class="h-4 w-4 text-green-300" /><Copy v-else class="h-4 w-4" />
      </button>
    </div>
    <ol class="list-decimal space-y-1 pl-5 text-xs text-muted">
      <li>O servidor precisa ter PHP 7.4 ou mais novo (o e-commerce já usa PHP).</li>
      <li>O comando <code>--dry-run</code> mostra o que seria enviado, sem enviar. Serve de teste.</li>
      <li>A última linha coloca o agente no cron, rodando a cada minuto. Em até 2 minutos o servidor aparece aqui.</li>
      <li>O agente manda só contagens e os IPs que mais acessam. Não manda dados de clientes nem o log inteiro.</li>
    </ol>
  </div>
</template>
