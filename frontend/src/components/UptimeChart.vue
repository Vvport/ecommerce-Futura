<script setup lang="ts">
import { computed } from 'vue'
import { Bar } from 'vue-chartjs'
import type { SeriesPoint } from '../lib/api'
import { fmtPct, num } from '../lib/format'
import { baseOptions, fullLabel, tickLabel } from './charts'

const props = withDefaults(defineProps<{ data: SeriesPoint[]; range: string; height?: number }>(), { height: 200 })
// verde = 100%, amarelo = queda leve, vermelho = queda forte
const color = (v: number | null) => (v == null ? '#1e2636' : v >= 99.5 ? '#22c55e' : v >= 95 ? '#eab308' : '#ef4444')

const chartData = computed(() => {
  const values = props.data.map((d) => num(d.uptime))
  return {
    labels: props.data.map((d) => d.time),
    datasets: [{ data: values.map((v) => v ?? 0), backgroundColor: values.map((v) => color(v) + 'd9'), borderRadius: 3, barPercentage: 0.9, categoryPercentage: 0.95 }],
  }
})
const options = computed(() => ({
  ...baseOptions,
  scales: {
    x: { ...baseOptions.scales.x, ticks: { ...baseOptions.scales.x.ticks, callback(this: any, v: any) { return tickLabel(props.range)(this.getLabelForValue(v)) } } },
    y: { ...baseOptions.scales.y, min: 0, max: 100, ticks: { callback: (v: any) => `${v}%` } },
  },
  plugins: {
    ...baseOptions.plugins,
    tooltip: {
      ...baseOptions.plugins.tooltip,
      callbacks: {
        title: (items: any[]) => fullLabel(items[0].label),
        label: (item: any) => {
          const v = num(props.data[item.dataIndex].uptime)
          return ` Disponibilidade: ${v == null ? 'sem dados' : fmtPct(v)}`
        },
      },
    },
  },
}))
</script>

<template>
  <div :style="{ height: `${height}px` }"><Bar :data="chartData" :options="options as any" /></div>
</template>
