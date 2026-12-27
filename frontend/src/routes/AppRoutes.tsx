import { Route, Routes } from 'react-router'
import { AppShell } from '../components/layout'
import { LoginPage, NotFoundPage, WelcomePage } from '../pages'
import { GuestRoute } from './GuestRoute'
import { ProtectedRoute } from './ProtectedRoute'

export function AppRoutes() {
  return (
    <AppShell>
      <Routes>
        <Route element={<GuestRoute />}>
          <Route path="/login" element={<LoginPage />} />
        </Route>

        <Route element={<ProtectedRoute />}>
          <Route path="/" element={<WelcomePage />} />
        </Route>

        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </AppShell>
  )
}
