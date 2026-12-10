<script setup lang="ts">
import { computed, ref } from 'vue'
import { Check, Copy } from 'lucide-vue-next'

const props = defineProps<{ token: string }>()
const origin = window.location.origin
const END = 'FIM'
const script = computed(() => [
  'sudo apt-get install -y php-cli php-curl',
  'sudo useradd -r -s /usr/sbin/nologin monitorly-probe 2>/dev/null || true',
  'sudo mkdir -p /opt/monitorly-probe && cd /opt/monitorly-probe',
  `sudo curl -fsSL ${origin}/api/probe/script -o monitorly-probe.php`,
  `sudo tee probe.ini >/dev/null <<'${END}'`,
  `url = "${origin}"`,
  `token = "${props.token}"`,
  END,
  'sudo chown -R monitorly-probe /opt/monitorly-probe && sudo chmod 600 probe.ini',
  'sudo -u monitorly-probe php monitorly-probe.php --test',
  "echo '* * * * * monitorly-probe php /opt/monitorly-probe/monitorly-probe.php >> /opt/monitorly-probe/probe.log 2>&1' | sudo tee /etc/cron.d/monitorly-probe",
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
      Guarde agora: o token aparece só esta vez. Se perder, gere outro nesta tela.
    </div>
    <div>
      <div class="label">Token da sonda</div>
      <code class="block break-all rounded-lg border border-line bg-panel-2 px-3 py-2 font-mono text-xs text-white">{{ token }}</code>
    </div>
    <div class="label mb-0">Comandos para rodar na máquina da sonda (Linux, ex.: Ubuntu/Debian)</div>
    <div class="relative">
      <pre class="max-h-64 overflow-auto rounded-lg border border-line bg-[#06080d] p-3 pr-10 font-mono text-[11px] leading-relaxed text-slate-200">{{ script }}</pre>
      <button type="button" class="absolute right-2 top-2 rounded p-1.5 text-muted hover:bg-white/5 hover:text-white" title="Copiar" @click="copy">
        <Check v-if="copied" class="h-4 w-4 text-green-300" /><Copy v-else class="h-4 w-4" />
      </button>
    </div>
    <ol class="list-decimal space-y-1 pl-5 text-xs text-muted">
      <li>Use uma máquina em <b>outra cidade ou outra internet</b> (um VPS barato serve). Na mesma rede do servidor principal não adianta.</li>
      <li>A máquina precisa conseguir abrir o endereço do Monitorly ({{ origin }}).</li>
      <li>O comando <code>--test</code> confere a ligação e testa algumas lojas, sem mandar nada.</li>
      <li>A última linha coloca a sonda no cron. Em até 1 minuto ela aparece aqui como "Funcionando".</li>
    </ol>
  </div>
</template>
