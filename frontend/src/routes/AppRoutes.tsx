import { Navigate, Outlet, Route, Routes } from 'react-router'
import { AppShell, DashboardLayout } from '../components/layout'
import {
  DashboardOverviewPage,
  HistoryPage,
  IncidentDetailPage,
  IncidentsPage,
  LoginPage,
  MonitorReportDetailPage,
  MonitorsPage,
  NotFoundPage,
  NotificationsPage,
  ReportsPage,
  SettingsPage,
} from '../pages'
import { GuestRoute } from './GuestRoute'
import { ProtectedRoute } from './ProtectedRoute'

function PublicShellOutlet() {
  return (
    <AppShell>
      <Outlet />
    </AppShell>
  )
}

export function AppRoutes() {
  return (
    <Routes>
      <Route element={<PublicShellOutlet />}>
        <Route element={<GuestRoute />}>
          <Route path="/login" element={<LoginPage />} />
        </Route>
      </Route>

      <Route element={<ProtectedRoute />}>
        <Route element={<DashboardLayout />}>
          <Route path="/" element={<Navigate to="/dashboard" replace />} />
          <Route path="/dashboard" element={<DashboardOverviewPage />} />
          <Route path="/monitors" element={<MonitorsPage />} />
          <Route path="/incidents" element={<IncidentsPage />} />
          <Route path="/incidents/:id" element={<IncidentDetailPage />} />
          <Route path="/history" element={<HistoryPage />} />
          <Route path="/reports" element={<ReportsPage />} />
          <Route path="/reports/monitors/:id" element={<MonitorReportDetailPage />} />
          <Route path="/notifications" element={<NotificationsPage />} />
          <Route path="/settings" element={<SettingsPage />} />
        </Route>
      </Route>

      <Route element={<PublicShellOutlet />}>
        <Route path="*" element={<NotFoundPage />} />
      </Route>
    </Routes>
  )
}
