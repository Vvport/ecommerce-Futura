import { BarElement, CategoryScale, Chart, Filler, LinearScale, LineElement, PointElement, Tooltip } from 'chart.js'
import { toDate } from '../lib/format'

Chart.register(BarElement, CategoryScale, LinearScale, LineElement, PointElement, Tooltip, Filler)
Chart.defaults.color = '#64748b'
Chart.defaults.font.family = 'Inter, ui-sans-serif, system-ui, sans-serif'
Chart.defaults.font.size = 11

const TZ = 'America/Sao_Paulo'
export function tickLabel(range: string) {
  return (t: string) =>
    range === '24h'
      ? toDate(t).toLocaleTimeString('pt-BR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' })
      : toDate(t).toLocaleDateString('pt-BR', { timeZone: TZ, day: '2-digit', month: '2-digit' })
}
export const fullLabel = (t: string) =>
  toDate(t).toLocaleString('pt-BR', { timeZone: TZ, day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

export const baseOptions = {
  responsive: true,
  maintainAspectRatio: false,
  animation: false as const,
  interaction: { mode: 'index' as const, intersect: false },
  plugins: {
    legend: { display: false },
    tooltip: { backgroundColor: '#0d1119', borderColor: '#1e2636', borderWidth: 1, titleColor: '#8b95a7', bodyColor: '#e2e8f0', padding: 10, cornerRadius: 10 },
  },
  scales: {
    x: { grid: { display: false }, border: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 18 } },
    y: { grid: { color: '#1e2636' }, border: { display: false } },
  },
}
