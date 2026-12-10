import { Link } from 'react-router-dom'
import { AlertOctagon, AlertTriangle, CheckCircle2, Info } from 'lucide-react'
import type { EventItem } from '../lib/api'
import { fmtDateTime, timeAgo } from '../lib/format'
import { Empty } from './ui'

const icon = {
  success: <CheckCircle2 className="h-4 w-4 text-ok" />,
  warning: <AlertTriangle className="h-4 w-4 text-warn" />,
  critical: <AlertOctagon className="h-4 w-4 text-bad" />,
  info: <Info className="h-4 w-4 text-brand" />,
}

export function EventFeed({ events }: { events: EventItem[] }) {
  if (!events.length) return <Empty>Nenhuma atividade registrada ainda.</Empty>
  return (
    <ol className="divide-y divide-line">
      {events.map((e) => (
        <li key={e.id} className="flex gap-3 px-4 py-3">
          <div className="mt-0.5">{icon[e.level]}</div>
          <div className="min-w-0 flex-1">
            <div className="text-sm text-slate-200">
              {e.store_id ? <Link to={`/lojas/${e.store_id}`} className="hover:text-blue-300">{e.message}</Link> : e.message}
            </div>
            <div className="mt-0.5 text-xs text-muted" title={fmtDateTime(e.created_at)}>{timeAgo(e.created_at)}</div>
          </div>
        </li>
      ))}
    </ol>
  )
}
