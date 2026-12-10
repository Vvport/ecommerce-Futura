<script setup lang="ts">
import { computed } from 'vue'
import { Line } from 'vue-chartjs'
import type { SeriesPoint } from '../lib/api'
import { fmtMs } from '../lib/format'
import { baseOptions, fullLabel, tickLabel } from './charts'

const props = withDefaults(defineProps<{ data: SeriesPoint[]; range: string; height?: number }>(), { height: 200 })

const chartData = computed(() => ({
  labels: props.data.map((d) => d.time),
  datasets: [
    {
      label: 'Tempo médio', data: props.data.map((d) => d.avg_ms), borderColor: '#3b82f6', borderWidth: 2, tension: 0.35, pointRadius: 0, spanGaps: true, fill: true,
      backgroundColor: (ctx: any) => {
        const { chart } = ctx
        if (!chart.chartArea) return 'transparent'
        const g = chart.ctx.createLinearGradient(0, chart.chartArea.top, 0, chart.chartArea.bottom)
        g.addColorStop(0, 'rgba(59,130,246,0.40)')
        g.addColorStop(1, 'rgba(59,130,246,0)')
        return g
      },
    },
    { label: 'Maior tempo', data: props.data.map((d) => d.max_ms), borderColor: '#64748b', borderWidth: 1, borderDash: [4, 4], tension: 0.35, pointRadius: 0, spanGaps: true },
  ],
}))
const options = computed(() => ({
  ...baseOptions,
  scales: {
    x: { ...baseOptions.scales.x, ticks: { ...baseOptions.scales.x.ticks, callback(this: any, v: any) { return tickLabel(props.range)(this.getLabelForValue(v)) } } },
    y: { ...baseOptions.scales.y, beginAtZero: true, ticks: { callback: (v: any) => (v >= 1000 ? `${v / 1000}s` : v) } },
  },
  plugins: {
    ...baseOptions.plugins,
    tooltip: { ...baseOptions.plugins.tooltip, callbacks: { title: (i: any[]) => fullLabel(i[0].label), label: (i: any) => ` ${i.dataset.label}: ${fmtMs(i.raw)}` } },
  },
}))
</script>

<template>
  <div :style="{ height: `${height}px` }"><Line :data="chartData" :options="options as any" /></div>
</template>
