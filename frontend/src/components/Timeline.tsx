import { STATUS_LABEL, fmtDateTime, fmtDuration } from '../lib/format'

export interface Segment { status: string; start: string; end: string; checks: number }

const color: Record<string, string> = { online: 'bg-ok', unstable: 'bg-warn', offline: 'bg-bad' }

/** Linha do tempo visual: períodos em que a loja esteve online, instável ou offline. */
export function Timeline({ segments, hours }: { segments: Segment[]; hours: number }) {
  const end = Date.now()
  const start = end - hours * 3600_000
  if (!segments.length) return <div className="h-9 rounded-md bg-panel-2 text-center text-xs leading-9 text-muted">Sem verificações no período</div>
  return (
    <div>
      <div className="relative flex h-9 overflow-hidden rounded-md bg-panel-2">
        {segments.map((s, i) => {
          const a = Math.max(new Date(s.start).getTime(), start)
          const b = Math.min(new Date(s.end).getTime(), end)
          const left = ((a - start) / (end - start)) * 100
          const width = Math.max(((b - a) / (end - start)) * 100, 0.25)
          const dur = (b - a) / 1000
          return (
            <div
              key={i}
              className={`group absolute inset-y-0 ${color[s.status] ?? 'bg-slate-600'} opacity-80 transition hover:opacity-100`}
              style={{ left: `${left}%`, width: `${width}%` }}
            >
              <div className="pointer-events-none absolute bottom-full left-1/2 z-20 mb-2 hidden w-max -translate-x-1/2 rounded-lg border border-line bg-panel px-3 py-2 text-xs shadow-xl group-hover:block">
                <div className="font-semibold text-white">{STATUS_LABEL[s.status]}</div>
                <div className="text-muted">{fmtDateTime(s.start)} → {fmtDateTime(s.end)}</div>
                <div className="text-muted">{fmtDuration(dur)} · {s.checks} verificações</div>
              </div>
            </div>
          )
        })}
      </div>
      <div className="mt-1.5 flex justify-between text-[11px] text-muted">
        <span>{fmtDateTime(new Date(start))}</span>
        <span className="flex gap-3">
          <span className="flex items-center gap-1"><i className="h-2 w-2 rounded-sm bg-ok" />Online</span>
          <span className="flex items-center gap-1"><i className="h-2 w-2 rounded-sm bg-warn" />Instável</span>
          <span className="flex items-center gap-1"><i className="h-2 w-2 rounded-sm bg-bad" />Offline</span>
        </span>
        <span>agora</span>
      </div>
    </div>
  )
}
