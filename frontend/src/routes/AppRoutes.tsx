import { Navigate, Outlet, Route, Routes } from 'react-router'
import { AppShell, DashboardLayout } from '../components/layout'
import {
  DashboardOverviewPage,
  HeartbeatDetailPage,
  HeartbeatsPage,
  HistoryPage,
  IncidentDetailPage,
  IncidentsPage,
  LoginPage,
  MfaChallengePage,
  MonitorReportDetailPage,
  MonitorsPage,
  NotFoundPage,
  NotificationsPage,
  PublicStatusPage,
  ReportsPage,
  SettingsPage,
  StatusPageManagePage,
  StatusPagePreviewPage,
  StatusPagesPage,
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
      {/* Unauthenticated Public Status Page (zero admin nav or login controls) */}
      <Route path="/status/:slug" element={<PublicStatusPage />} />

      <Route element={<PublicShellOutlet />}>
        <Route element={<GuestRoute />}>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/login/mfa" element={<MfaChallengePage />} />
        </Route>
      </Route>

      <Route element={<ProtectedRoute />}>
        <Route path="/status-pages/:id/preview" element={<StatusPagePreviewPage />} />
        <Route element={<DashboardLayout />}>
          <Route path="/" element={<Navigate to="/dashboard" replace />} />
          <Route path="/dashboard" element={<DashboardOverviewPage />} />
          <Route path="/monitors" element={<MonitorsPage />} />
          <Route path="/heartbeats" element={<HeartbeatsPage />} />
          <Route path="/heartbeats/:id" element={<HeartbeatDetailPage />} />
          <Route path="/incidents" element={<IncidentsPage />} />
          <Route path="/incidents/:id" element={<IncidentDetailPage />} />
          <Route path="/history" element={<HistoryPage />} />
          <Route path="/reports" element={<ReportsPage />} />
          <Route path="/reports/monitors/:id" element={<MonitorReportDetailPage />} />
          <Route path="/status-pages" element={<StatusPagesPage />} />
          <Route path="/status-pages/:id" element={<StatusPageManagePage />} />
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
