import type { ReactNode } from 'react'
import { X } from 'lucide-react'

export function Modal({ title, onClose, children, wide = false }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  return (
    <div className="fixed inset-0 z-50 grid place-items-center p-4">
      <div className="absolute inset-0 bg-black/70 backdrop-blur-sm" onClick={onClose} />
      <div className={`card relative max-h-[90vh] w-full overflow-y-auto shadow-2xl ${wide ? 'max-w-2xl' : 'max-w-md'}`}>
        <header className="flex items-center justify-between border-b border-line px-5 py-3.5">
          <h2 className="font-semibold text-white">{title}</h2>
          <button onClick={onClose} className="text-muted hover:text-white" aria-label="Fechar"><X className="h-5 w-5" /></button>
        </header>
        <div className="p-5">{children}</div>
      </div>
    </div>
  )
}
