import { Route, Routes } from 'react-router'
import { AppShell } from '../components/layout'
import { NotFoundPage, WelcomePage } from '../pages'

export function AppRoutes() {
  return (
    <AppShell>
      <Routes>
        <Route path="/" element={<WelcomePage />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </AppShell>
  )
}
