import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis, Bar, BarChart, Cell } from 'recharts'
import type { SeriesPoint } from '../lib/api'
import { fmtMs, fmtPct } from '../lib/format'
import type { RangeKey } from './ui'

const TZ = 'America/Sao_Paulo'
function tick(range: RangeKey) {
  return (t: string) =>
    range === '24h'
      ? new Date(t).toLocaleTimeString('pt-BR', { timeZone: TZ, hour: '2-digit', minute: '2-digit' })
      : new Date(t).toLocaleDateString('pt-BR', { timeZone: TZ, day: '2-digit', month: '2-digit' })
}
const tooltipLabel = (t: unknown) =>
  new Date(String(t)).toLocaleString('pt-BR', { timeZone: TZ, day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

const tooltipStyle = {
  contentStyle: { background: '#0d1119', border: '1px solid #1e2636', borderRadius: 10, fontSize: 12, color: '#e2e8f0' },
  labelStyle: { color: '#8b95a7', marginBottom: 4 },
  cursor: { stroke: '#334155', strokeDasharray: '3 3' },
}
const axis = { stroke: '#475569', fontSize: 11, tickLine: false, axisLine: false } as const

/** Barras de disponibilidade: verde = 100%, amarelo = queda leve, vermelho = queda forte. */
export function UptimeChart({ data, range, height = 200 }: { data: SeriesPoint[]; range: RangeKey; height?: number }) {
  const color = (v: number | null) => (v == null ? '#1e2636' : v >= 99.5 ? '#22c55e' : v >= 95 ? '#eab308' : '#ef4444')
  const rows = data.map((d) => ({ ...d, v: d.uptime ?? 0 }))
  return (
    <ResponsiveContainer width="100%" height={height}>
      <BarChart data={rows} margin={{ top: 8, right: 8, left: -12, bottom: 0 }} barCategoryGap={2}>
        <CartesianGrid stroke="#1e2636" vertical={false} />
        <XAxis dataKey="time" tickFormatter={tick(range)} {...axis} minTickGap={24} />
        <YAxis domain={[0, 100]} tickFormatter={(v) => `${v}%`} {...axis} width={56} />
        <Tooltip
          {...tooltipStyle}
          cursor={{ fill: '#ffffff08' }}
          labelFormatter={tooltipLabel}
          formatter={(_v, _n, p) => [p.payload.uptime == null ? 'sem dados' : fmtPct(p.payload.uptime), 'Disponibilidade']}
        />
        <Bar dataKey="v" radius={[3, 3, 0, 0]} isAnimationActive={false}>
          {rows.map((d, i) => (
            <Cell key={i} fill={color(d.uptime)} fillOpacity={0.85} />
          ))}
        </Bar>
      </BarChart>
    </ResponsiveContainer>
  )
}

export function ResponseChart({ data, range, height = 200 }: { data: SeriesPoint[]; range: RangeKey; height?: number }) {
  return (
    <ResponsiveContainer width="100%" height={height}>
      <AreaChart data={data} margin={{ top: 8, right: 8, left: -12, bottom: 0 }}>
        <defs>
          <linearGradient id="gAvg" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor="#3b82f6" stopOpacity={0.45} />
            <stop offset="100%" stopColor="#3b82f6" stopOpacity={0} />
          </linearGradient>
        </defs>
        <CartesianGrid stroke="#1e2636" vertical={false} />
        <XAxis dataKey="time" tickFormatter={tick(range)} {...axis} minTickGap={24} />
        <YAxis tickFormatter={(v) => (v >= 1000 ? `${v / 1000}s` : `${v}`)} {...axis} width={48} />
        <Tooltip
          {...tooltipStyle}
          labelFormatter={tooltipLabel}
          formatter={(v, n) => [fmtMs(v as number), n === 'avg_ms' ? 'Tempo médio' : 'Maior tempo']}
        />
        <Area type="monotone" dataKey="max_ms" stroke="#64748b" strokeDasharray="4 4" fill="none" strokeWidth={1} connectNulls isAnimationActive={false} />
        <Area type="monotone" dataKey="avg_ms" stroke="#3b82f6" fill="url(#gAvg)" strokeWidth={2} connectNulls isAnimationActive={false} />
      </AreaChart>
    </ResponsiveContainer>
  )
}
