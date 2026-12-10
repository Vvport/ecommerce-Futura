<script setup lang="ts">
import { MapPin, Server } from 'lucide-vue-next'
import Card from './Card.vue'
import Spinner from './Spinner.vue'
import StatusBadge from './StatusBadge.vue'
import { api, type StoreLocations } from '../lib/api'
import { fmtDateTime, fmtMs, timeAgo } from '../lib/format'
import { usePoll } from '../lib/usePoll'

const props = defineProps<{ storeId: number }>()
const loc = usePoll(() => api.get<StoreLocations>(`/stores/${props.storeId}/locations`), 10000)
</script>

<template>
  <Card>
    <template #title><span class="flex items-center gap-2"><MapPin class="h-4 w-4 text-blue-400" /> Teste de outros lugares</span></template>
    <template #actions>
      <RouterLink to="/locais" class="text-xs text-blue-300 hover:underline">Locais de teste</RouterLink>
    </template>
    <Spinner v-if="!loc.data.value" />
    <template v-else>
      <div v-if="!loc.data.value.enabled" class="text-sm text-muted">
        Só o servidor principal testa esta loja. Instale uma sonda em outra cidade (menu <RouterLink to="/locais" class="text-blue-300 hover:underline">Locais de teste</RouterLink>)
        para só marcar Offline quando a maioria dos lugares concordar.
      </div>
      <template v-else>
        <div v-if="loc.data.value.waiting" class="mb-3 rounded-lg border border-brand/30 bg-brand/10 px-3 py-2 text-sm text-blue-200">
          O servidor principal não conseguiu acessar. Esperando os outros locais confirmarem…
        </div>
        <div v-else-if="loc.data.value.last_vote" class="mb-3 rounded-lg border px-3 py-2 text-sm"
          :class="loc.data.value.last_vote.final === 'offline' ? 'border-bad/30 bg-bad/10 text-red-200' : 'border-ok/30 bg-ok/10 text-green-200'">
          Última votação ({{ timeAgo(loc.data.value.last_vote.checked_at) }}): {{ loc.data.value.last_vote.offline }} de {{ loc.data.value.last_vote.total }} locais não acessaram.
          <b>{{ loc.data.value.last_vote.final === 'offline' ? 'Marcada como Offline.' : 'Não foi marcada como Offline (a maioria acessou).' }}</b>
        </div>
        <table class="w-full text-sm">
          <thead><tr class="border-b border-line"><th class="th">Local</th><th class="th">Resultado</th><th class="th text-right">Tempo</th><th class="th">Quando</th></tr></thead>
          <tbody class="divide-y divide-line">
            <tr v-for="l in loc.data.value.locations" :key="l.name">
              <td class="px-4 py-2">
                <span class="flex items-center gap-2 text-white">
                  <Server v-if="l.main" class="h-3.5 w-3.5 text-muted" /><MapPin v-else class="h-3.5 w-3.5 text-muted" />{{ l.name }}
                  <span v-if="l.probe_status === 'silent'" class="rounded bg-bad/15 px-1.5 text-[10px] text-red-300">sem sinal</span>
                </span>
                <div v-if="l.error && l.status !== 'online'" class="mt-0.5 max-w-[340px] truncate text-xs text-muted" :title="l.error">{{ l.error }}</div>
              </td>
              <td class="px-4 py-2"><StatusBadge v-if="l.status" :status="l.status" /><span v-else class="text-xs text-muted">ainda não testou</span></td>
              <td class="px-4 py-2 text-right tabular-nums">{{ fmtMs(l.response_ms) }}</td>
              <td class="px-4 py-2 text-xs text-muted" :title="fmtDateTime(l.checked_at)">{{ timeAgo(l.checked_at) }}</td>
            </tr>
          </tbody>
        </table>
        <p class="mt-3 text-xs text-muted">
          Quando o servidor principal não consegue acessar, os outros locais testam na hora. A loja só fica Offline se mais da metade dos locais também não conseguir.
          Sondas votando agora: {{ loc.data.value.live }}.
        </p>
      </template>
    </template>
  </Card>
</template>
