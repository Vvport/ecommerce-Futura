import { useState } from 'react'
import { FileDown } from 'lucide-react'
import { qs } from '../lib/api'

/** Baixa o relatório em PDF do cliente para o período escolhido. */
export function ReportButton({ clientId, from, to, type, label = 'Relatório PDF' }: { clientId: number; from?: string; to?: string; type?: string; label?: string }) {
  const [busy, setBusy] = useState(false)
  const download = async () => {
    setBusy(true)
    try {
      const res = await fetch(`/api/reports/client/${clientId}/pdf${qs({ from, to, type })}`, { credentials: 'same-origin' })
      if (!res.ok) throw new Error((await res.json().catch(() => null))?.error ?? 'Falha ao gerar PDF')
      const blob = await res.blob()
      const name = res.headers.get('content-disposition')?.match(/filename="(.+)"/)?.[1] ?? 'relatorio.pdf'
      const a = document.createElement('a')
      a.href = URL.createObjectURL(blob)
      a.download = name
      a.click()
      URL.revokeObjectURL(a.href)
    } catch (e) {
      console.error(e)
    } finally {
      setBusy(false)
    }
  }
  return (
    <button className="btn-primary" onClick={download} disabled={busy}>
      <FileDown className="h-4 w-4" /> {busy ? 'Gerando…' : label}
    </button>
  )
}
