import { useState } from 'react'
import { NavLink, Outlet, useLocation } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import {
  Activity, AlertTriangle, BarChart3, Building2, ChevronRight, Globe, LayoutDashboard, LogOut, Menu, ScrollText, Settings, UserCircle, Users, X,
} from 'lucide-react'
import { useAuth } from '../lib/auth'
import { api } from '../lib/api'
import { ROLE_LABEL } from '../lib/format'

export function Logo() {
  return (
    <div className="flex items-center gap-2.5">
      <div className="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-blue-500 to-blue-700 shadow-lg shadow-blue-900/40">
        <Activity className="h-4.5 w-4.5 text-white" strokeWidth={2.5} />
      </div>
      <div className="leading-tight">
        <div className="text-[15px] font-semibold tracking-tight text-white">Monitorly</div>
        <div className="text-[10px] uppercase tracking-[0.14em] text-muted">Futura Sistemas</div>
      </div>
    </div>
  )
}

export function Layout() {
  const { user, logout } = useAuth()
  const [open, setOpen] = useState(false)
  const loc = useLocation()
  const isAdmin = user?.role === 'admin'
  const { data: summary } = useQuery({
    queryKey: ['dashboard', 'summary'],
    queryFn: () => api.get<{ active_incidents: number; offline: number }>('/dashboard/summary'),
    refetchInterval: 15000,
  })

  const nav = [
    { to: '/', label: 'Dashboard', icon: LayoutDashboard, end: true },
    { to: '/lojas', label: 'Lojas', icon: Globe, badge: summary?.offline ? { n: summary.offline, c: 'bg-bad' } : null },
    { to: '/clientes', label: 'Clientes', icon: Building2 },
    { to: '/incidentes', label: 'Incidentes', icon: AlertTriangle, badge: summary?.active_incidents ? { n: summary.active_incidents, c: 'bg-brand-strong' } : null },
    { to: '/relatorios', label: 'Histórico e relatórios', icon: BarChart3 },
  ]
  const adminNav = [
    { to: '/funcionarios', label: 'Funcionários', icon: Users },
    { to: '/configuracoes', label: 'Configurações', icon: Settings },
    { to: '/auditoria', label: 'Auditoria', icon: ScrollText },
  ]

  const link = ({ isActive }: { isActive: boolean }) =>
    `group flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition ${isActive ? 'bg-brand/12 text-white ring-1 ring-inset ring-brand/25' : 'text-slate-400 hover:bg-white/[0.03] hover:text-slate-100'}`

  const sidebar = (
    <div className="flex h-full flex-col">
      <div className="flex h-16 items-center justify-between px-5">
        <Logo />
        <button className="text-muted lg:hidden" onClick={() => setOpen(false)} aria-label="Fechar menu"><X className="h-5 w-5" /></button>
      </div>
      <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-2">
        {nav.map((n) => (
          <NavLink key={n.to} to={n.to} end={n.end} className={link} onClick={() => setOpen(false)}>
            <n.icon className="h-4 w-4 shrink-0" />
            <span className="flex-1">{n.label}</span>
            {n.badge && <span className={`rounded-full ${n.badge.c} px-1.5 text-[11px] font-semibold text-white`}>{n.badge.n}</span>}
          </NavLink>
        ))}
        {isAdmin && (
          <>
            <div className="px-3 pb-1 pt-5 text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Administração</div>
            {adminNav.map((n) => (
              <NavLink key={n.to} to={n.to} className={link} onClick={() => setOpen(false)}>
                <n.icon className="h-4 w-4 shrink-0" />
                <span>{n.label}</span>
              </NavLink>
            ))}
          </>
        )}
      </nav>
      <div className="border-t border-line p-3">
        <NavLink to="/conta" className={link} onClick={() => setOpen(false)}>
          <UserCircle className="h-4 w-4" />
          <span className="min-w-0 flex-1">
            <span className="block truncate text-slate-200">{user?.name}</span>
            <span className="block text-[11px] text-muted">{ROLE_LABEL[user?.role ?? 'support']}</span>
          </span>
          <ChevronRight className="h-4 w-4 opacity-40" />
        </NavLink>
        <button onClick={logout} className="mt-1 flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm text-slate-400 transition hover:bg-white/[0.03] hover:text-red-300">
          <LogOut className="h-4 w-4" /> Sair
        </button>
      </div>
    </div>
  )

  return (
    <div className="flex h-full">
      <aside className="hidden w-64 shrink-0 border-r border-line bg-[#090c13] lg:block">{sidebar}</aside>
      {open && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <div className="absolute inset-0 bg-black/60 backdrop-blur-sm" onClick={() => setOpen(false)} />
          <aside className="absolute inset-y-0 left-0 w-72 border-r border-line bg-[#090c13]">{sidebar}</aside>
        </div>
      )}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex h-14 items-center gap-3 border-b border-line px-4 lg:hidden">
          <button onClick={() => setOpen(true)} aria-label="Abrir menu" className="text-slate-300"><Menu className="h-5 w-5" /></button>
          <Logo />
        </header>
        <main key={loc.pathname} className="min-w-0 flex-1 overflow-y-auto">
          <div className="mx-auto max-w-[1400px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            <Outlet />
          </div>
        </main>
      </div>
    </div>
  )
}
