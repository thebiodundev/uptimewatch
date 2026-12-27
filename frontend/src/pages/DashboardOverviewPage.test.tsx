import { QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider, ThemeProvider } from '../components/layout'
import { THEME_STORAGE_KEY, createQueryClient } from '../lib'
import { AppRoutes } from '../routes'
import * as authService from '../services/authService'
import * as healthService from '../services/healthService'
import * as monitorService from '../services/monitorService'
import * as monitoringService from '../services/monitoringService'
import * as notificationService from '../services/notificationService'
import * as reportService from '../services/reportService'
import type { AdminUser, DashboardOverviewResult } from '../types'

const mockAdmin: AdminUser = {
  id: 1,
  name: 'Alex Admin',
  email: 'admin@example.com',
  created_at: '2026-12-27T09:00:00.000000Z',
}

function mockMatchMedia(prefersDark = false) {
  Object.defineProperty(window, 'matchMedia', {
    writable: true,
    value: vi.fn().mockImplementation((query: string) => ({
      matches: query === '(prefers-color-scheme: dark)' ? prefersDark : false,
      media: query,
      onchange: null,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      addListener: vi.fn(),
      removeListener: vi.fn(),
      dispatchEvent: vi.fn(),
    })),
  })
}

function renderDashboard(initialEntries: string[] = ['/dashboard']) {
  const testQueryClient = createQueryClient()

  return render(
    <QueryClientProvider client={testQueryClient}>
      <ThemeProvider>
        <AuthProvider>
          <MemoryRouter initialEntries={initialEntries}>
            <AppRoutes />
          </MemoryRouter>
        </AuthProvider>
      </ThemeProvider>
    </QueryClientProvider>,
  )
}

describe('Stage 3 Dashboard UI', () => {
  beforeEach(() => {
    window.localStorage.clear()
    delete document.documentElement.dataset.theme
    document.documentElement.classList.remove('dark')
    mockMatchMedia(false)
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(mockAdmin)
    vi.spyOn(healthService, 'fetchHealthStatus').mockResolvedValue({
      status: 'ok',
      application: 'UptimeWatch',
      version: '1.0.0',
    })
    vi.spyOn(monitoringService, 'fetchDashboardOverview').mockImplementation(
      async (range) => ({
        endpointStatus: 'connected',
        data: monitoringService.createEmptyDashboardOverview(range),
      }),
    )
    vi.spyOn(monitorService, 'fetchAllChecks').mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 20,
        total: 0,
        from: null,
        to: null,
      },
    })
    vi.spyOn(monitorService, 'fetchIncidents').mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 20,
        total: 0,
        from: null,
        to: null,
        open_incidents: 0,
        resolved_incidents: 0,
      },
    })
    vi.spyOn(monitorService, 'fetchMonitors').mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        from: null,
        to: null,
        total_monitors: 0,
        active_monitors: 0,
        paused_monitors: 0,
      },
    })
    vi.spyOn(notificationService, 'fetchNotificationSettings').mockResolvedValue({
      data: {
        email_enabled: false,
        email_recipient: null,
        email_notify_down: true,
        email_notify_recovered: true,
        telegram_enabled: false,
        telegram_chat_id: null,
        telegram_notify_down: true,
        telegram_notify_recovered: true,
        notify_on_down: true,
        notify_on_recovery: true,
        max_retry_attempts: 3,
        retry_backoff_seconds: 30,
        updated_at: null,
        server_config: {
          mail_mailer: 'log',
          mail_from_address: 'hello@example.com',
          mail_from_name: 'UptimeWatch',
          smtp_configured: false,
          telegram_bot_configured: false,
          telegram_default_chat_id: null,
        },
      },
    })
    vi.spyOn(notificationService, 'fetchNotificationLogs').mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 0,
        from: null,
        to: null,
        sent_count: 0,
        failed_count: 0,
        pending_count: 0,
      },
    })
    vi.spyOn(reportService, 'fetchReportOverview').mockResolvedValue({
      data: {
        meta: {
          generated_at: '2026-12-27T11:35:00.000000Z',
          range: {
            preset: '30d',
            label: 'Last 30 days',
            from: '2026-11-27T11:35:00.000000Z',
            to: '2026-12-27T11:35:00.000000Z',
            from_display: '2026-11-27 11:35:00 UTC',
            to_display: '2026-12-27 11:35:00 UTC',
            evaluation_time: '2026-12-27T11:35:00.000000Z',
            previous_from: '2026-10-28T11:34:59.000000Z',
            previous_to: '2026-11-27T11:34:59.000000Z',
            timezone: 'UTC',
            granularity: 'daily',
            elapsed_seconds: 2592000,
          },
          scope: 'all_monitors',
          monitor: null,
        },
        summary: {
          overall_uptime_percent: null,
          total_checks: 0,
          successful_checks: 0,
          failed_checks: 0,
          total_incidents: 0,
          open_incidents: 0,
          resolved_incidents: 0,
          average_response_time_ms: null,
          previous_average_response_time_ms: null,
          response_time_delta_ms: null,
          response_time_delta_percent: null,
          total_downtime_seconds: 0,
          monitors_in_scope: 0,
          monitors_with_checks: 0,
        },
        uptime: {
          overall_uptime_percent: null,
          total_checks: 0,
          successful_checks: 0,
          failed_checks: 0,
          has_data: false,
          monitor_ranking: [],
        },
        response_times: {
          sample_count: 0,
          average_ms: null,
          min_ms: null,
          max_ms: null,
          median_ms: null,
          p95_ms: null,
          p99_ms: null,
          p95_min_samples: 5,
          p99_min_samples: 20,
          comparison: {
            previous_average_ms: null,
            delta_ms: null,
            delta_percent: null,
            direction: 'no_data',
          },
          slowest_monitors: [],
        },
        incidents: {
          total_incidents: 0,
          open_incidents: 0,
          resolved_incidents: 0,
          total_downtime_seconds: 0,
          average_downtime_seconds: 0,
          longest_downtime_seconds: 0,
          incident_frequency_per_day: 0,
          most_unreliable_monitors: [],
          highest_failure_monitors: [],
        },
        sla: {
          global_target_percent: 99.9,
          effective_target_percent: 99.9,
          presets: [99, 99.5, 99.9, 99.95, 99.99],
          min_target_percent: 50,
          max_target_percent: 99.999,
          actual_availability_percent: null,
          duration_based_availability_percent: null,
          availability_difference_percent: null,
          status: 'insufficient_data',
          achieved: false,
          window_seconds: 2592000,
          allowed_downtime_seconds: 2592,
          actual_downtime_seconds: 0,
          remaining_downtime_budget_seconds: 2592,
          measurement_model: {
            availability_basis: 'check_based',
            downtime_budget_basis: 'incident_duration_based',
            limitations: [],
          },
          summary_counts: {
            achieved: 0,
            missed: 0,
            insufficient_data: 0,
          },
          monitors: [],
        },
        trends: {
          granularity: 'daily',
          uptime: [],
          response_times: [],
        },
        monitors: [],
      },
    })
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('renders Overview summary cards, charts, monitor table, incidents, activity, and onboarding without fake metrics', async () => {
    renderDashboard(['/dashboard'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Overview' }),
    ).toBeInTheDocument()

    const summarySection = screen.getByLabelText('Monitoring summary')
    expect(within(summarySection).getByText('Total Monitors')).toBeInTheDocument()
    expect(within(summarySection).getByText('Operational')).toBeInTheDocument()
    expect(within(summarySection).getByText('Down')).toBeInTheDocument()
    expect(within(summarySection).getByText('Overall Uptime')).toBeInTheDocument()
    expect(await within(summarySection).findByText('—')).toBeInTheDocument()

    expect(screen.getByRole('heading', { name: 'Uptime History' })).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Response Time' })).toBeInTheDocument()
    expect(screen.getByText('No uptime history yet')).toBeInTheDocument()
    expect(screen.getByText('No response time data yet')).toBeInTheDocument()

    expect(screen.getByText('No websites monitored yet')).toBeInTheDocument()
    expect(screen.getByText('No incidents recorded')).toBeInTheDocument()
    expect(screen.getByText('No monitoring activity yet')).toBeInTheDocument()
    expect(
      screen.getAllByRole('link', { name: /add your first monitor/i }).length,
    ).toBeGreaterThanOrEqual(1)
  })

  it('switches performance time range filters and queries the monitoring service', async () => {
    const user = userEvent.setup()
    const overviewSpy = vi
      .spyOn(monitoringService, 'fetchDashboardOverview')
      .mockImplementation(async (range) => ({
        endpointStatus: 'unavailable',
        data: monitoringService.createEmptyDashboardOverview(range),
      }))

    renderDashboard(['/dashboard'])

    await screen.findByRole('heading', { level: 1, name: 'Overview' })
    expect(overviewSpy).toHaveBeenCalledWith('24h', expect.anything())

    await user.click(screen.getByRole('button', { name: /7 days/i }))
    await waitFor(() => {
      expect(overviewSpy).toHaveBeenCalledWith('7d', expect.anything())
    })

    await user.click(screen.getByRole('button', { name: /30 days/i }))
    await waitFor(() => {
      expect(overviewSpy).toHaveBeenCalledWith('30d', expect.anything())
    })

    await user.click(screen.getByRole('button', { name: /90 days/i }))
    await waitFor(() => {
      expect(overviewSpy).toHaveBeenCalledWith('90d', expect.anything())
    })
  })

  it('displays loading skeletons and error states with retry when the overview service fails', async () => {
    const user = userEvent.setup()
    let rejectFirst!: (reason?: unknown) => void
    const overviewSpy = vi
      .spyOn(monitoringService, 'fetchDashboardOverview')
      .mockImplementationOnce(
        () =>
          new Promise<DashboardOverviewResult>((_resolve, reject) => {
            rejectFirst = reject
          }),
      )
      .mockResolvedValueOnce({
        endpointStatus: 'unavailable',
        data: monitoringService.createEmptyDashboardOverview('24h'),
      })

    renderDashboard(['/dashboard'])

    await screen.findByRole('heading', { level: 1, name: 'Overview' })

    rejectFirst(new Error('Monitoring backend temporarily offline'))

    const alerts = await screen.findAllByRole('alert')
    expect(alerts.length).toBeGreaterThan(0)
    expect(alerts[0]).toHaveTextContent(/monitoring backend temporarily offline/i)

    const retryButtons = screen.getAllByRole('button', { name: /retry/i })
    await user.click(retryButtons[0])

    await waitFor(() => {
      expect(overviewSpy).toHaveBeenCalledTimes(2)
    })
    expect(await screen.findByText('No websites monitored yet')).toBeInTheDocument()
  })

  it('renders real monitor rows, incidents, and activity when backend returns data', async () => {
    vi.spyOn(monitoringService, 'fetchDashboardOverview').mockResolvedValue({
      endpointStatus: 'connected',
      data: {
        range: '24h',
        summary: {
          totalMonitors: 2,
          operational: 1,
          down: 1,
          overallUptimePercent: 99.5,
        },
        uptimeHistory: [],
        responseTimeHistory: [],
        monitors: [
          {
            id: 1,
            name: 'Primary Site',
            url: 'https://example.com',
            status: 'operational',
            responseTimeMs: 142,
            lastCheckedAt: '1 minute ago',
            uptimePercent: 100,
          },
          {
            id: 2,
            name: 'API Gateway',
            url: 'https://api.example.com',
            status: 'down',
            responseTimeMs: null,
            lastCheckedAt: '1 minute ago',
            uptimePercent: 99.0,
          },
        ],
        recentIncidents: [
          {
            id: 10,
            monitorName: 'API Gateway',
            status: 'ongoing',
            summary: 'HTTP 503 Service Unavailable',
            startedAt: '2m ago',
            resolvedAt: null,
          },
        ],
        recentActivity: [
          {
            id: 20,
            type: 'incident',
            title: 'Incident opened for API Gateway',
            description: 'Consecutive health checks returned HTTP 503.',
            occurredAt: '2m ago',
          },
        ],
      },
    })

    renderDashboard(['/dashboard'])

    expect(await screen.findByText('99.50%')).toBeInTheDocument()
    expect(screen.getByText('Primary Site')).toBeInTheDocument()
    expect(screen.getByText('https://example.com')).toBeInTheDocument()
    expect(screen.getByText('142 ms')).toBeInTheDocument()
    expect(screen.getByText('HTTP 503 Service Unavailable')).toBeInTheDocument()
    expect(screen.getByText('Incident opened for API Gateway')).toBeInTheDocument()
  })

  it('navigates across all 7 sidebar sections, collapses sidebar, and supports mobile drawer', async () => {
    const user = userEvent.setup()
    renderDashboard(['/dashboard'])

    await screen.findByRole('heading', { level: 1, name: 'Overview' })

    const sidebar = screen.getByLabelText('Primary navigation')
    await user.click(within(sidebar).getByRole('link', { name: 'Monitors' }))
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Monitors' }),
    ).toBeInTheDocument()

    await user.click(within(sidebar).getByRole('link', { name: 'Incidents' }))
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Incidents' }),
    ).toBeInTheDocument()

    await user.click(within(sidebar).getByRole('link', { name: 'History' }))
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Monitoring History' }),
    ).toBeInTheDocument()

    await user.click(within(sidebar).getByRole('link', { name: 'Reports' }))
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Reports' }),
    ).toBeInTheDocument()

    await user.click(within(sidebar).getByRole('link', { name: 'Notifications' }))
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Notifications' }),
    ).toBeInTheDocument()

    await user.click(within(sidebar).getByRole('link', { name: 'Settings' }))
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Settings' }),
    ).toBeInTheDocument()
    expect(screen.getByText('admin@example.com')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /collapse sidebar/i }))
    expect(screen.getByRole('button', { name: /expand sidebar/i })).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /open navigation menu/i }))
    const dialog = screen.getByRole('dialog', { name: /mobile navigation menu/i })
    await user.click(within(dialog).getByRole('link', { name: 'Overview' }))
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Overview' }),
    ).toBeInTheDocument()
    expect(screen.queryByRole('dialog', { name: /mobile navigation menu/i })).toBeNull()
  })

  it('protects every dashboard route when unauthenticated and preserves theme selection', async () => {
    const user = userEvent.setup()

    const { unmount } = renderDashboard(['/settings'])
    await screen.findByRole('heading', { level: 1, name: 'Settings' })

    await user.click(screen.getByRole('button', { name: /switch to dark mode/i }))
    expect(document.documentElement.dataset.theme).toBe('dark')
    expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark')
    unmount()

    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(null)

    for (const protectedPath of [
      '/dashboard',
      '/monitors',
      '/incidents',
      '/history',
      '/reports',
      '/notifications',
      '/settings',
    ]) {
      const rendered = renderDashboard([protectedPath])
      expect(
        await screen.findByRole('heading', { level: 1, name: /sign in to uptimewatch/i }),
      ).toBeInTheDocument()
      rendered.unmount()
    }
  })
})
