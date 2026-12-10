import type { ReactNode } from 'react'
import { Navigate, Route, Routes } from 'react-router-dom'
import { Layout } from './components/Layout'
import { Spinner } from './components/ui'
import { useAuth } from './lib/auth'
import Login from './pages/Login'
import Dashboard from './pages/Dashboard'
import Stores from './pages/Stores'
import StoreDetail from './pages/StoreDetail'
import Clients from './pages/Clients'
import ClientDetail from './pages/ClientDetail'
import Incidents from './pages/Incidents'
import IncidentDetail from './pages/IncidentDetail'
import Reports from './pages/Reports'
import Team from './pages/Team'
import SettingsPage from './pages/Settings'
import Audit from './pages/Audit'
import Account from './pages/Account'

function AdminOnly({ children }: { children: ReactNode }) {
  const { user } = useAuth()
  return user?.role === 'admin' ? <>{children}</> : <Navigate to="/" replace />
}

export default function App() {
  const { user, loading } = useAuth()
  if (loading) return <Spinner />
  if (!user) return <Login />
  if (user.must_change_password) return <Account forced />
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Dashboard />} />
        <Route path="lojas" element={<Stores />} />
        <Route path="lojas/:id" element={<StoreDetail />} />
        <Route path="clientes" element={<Clients />} />
        <Route path="clientes/:id" element={<ClientDetail />} />
        <Route path="incidentes" element={<Incidents />} />
        <Route path="incidentes/:id" element={<IncidentDetail />} />
        <Route path="relatorios" element={<Reports />} />
        <Route path="conta" element={<Account />} />
        <Route path="funcionarios" element={<AdminOnly><Team /></AdminOnly>} />
        <Route path="configuracoes" element={<AdminOnly><SettingsPage /></AdminOnly>} />
        <Route path="auditoria" element={<AdminOnly><Audit /></AdminOnly>} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Route>
    </Routes>
  )
}
