export const RANGE_OPTIONS = [
  { value: '24h', label: '24 horas' },
  { value: '7d', label: '7 dias' },
  { value: '30d', label: '30 dias' },
]
export type RangeKey = '24h' | '7d' | '30d'
export const RANGE_HOURS: Record<string, number> = { '24h': 24, '7d': 168, '30d': 720 }
export interface Segment { status: string; start: string; end: string; checks: number }
