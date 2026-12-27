import { QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider, ThemeProvider } from '../components/layout'
import { THEME_STORAGE_KEY, createQueryClient } from '../lib'
import { AppRoutes } from '../routes'
import * as authService from '../services/authService'
import * as healthService from '../services/healthService'
import * as monitorService from '../services/monitorService'
import * as reportService from '../services/reportService'
import type { AdminUser, MonitorReportDetailData, ReportOverviewData } from '../types'

const mockAdmin: AdminUser = {
  id: 1,
  name: 'Alex Admin',
  email: 'admin@example.com',
  created_at: '2026-12-27T09:00:00.000000Z',
}

function createMockOverview(
  overrides: Partial<ReportOverviewData> = {},
): ReportOverviewData {
  const monitors = [
    {
      monitor_id: 10,
      name: 'Marketing Website',
      url: 'https://example.com',
      is_active: true,
      current_status: 'up' as const,
      uptime_percent: 99.85,
      total_checks: 200,
      successful_checks: 199,
      failed_checks: 1,
      average_response_time_ms: 145,
      min_response_time_ms: 95,
      max_response_time_ms: 340,
      incident_count: 1,
      open_incidents: 0,
      total_downtime_seconds: 180,
      sla_target_percent: 99.9,
      sla_status: 'missed' as const,
      last_checked_at: '2026-12-27T11:30:00.000000Z',
    },
  ]

  return {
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
      overall_uptime_percent: 99.85,
      total_checks: 200,
      successful_checks: 199,
      failed_checks: 1,
      total_incidents: 1,
      open_incidents: 0,
      resolved_incidents: 1,
      average_response_time_ms: 145,
      previous_average_response_time_ms: 170,
      response_time_delta_ms: -25,
      response_time_delta_percent: -14.71,
      total_downtime_seconds: 180,
      monitors_in_scope: 1,
      monitors_with_checks: 1,
    },
    uptime: {
      overall_uptime_percent: 99.85,
      total_checks: 200,
      successful_checks: 199,
      failed_checks: 1,
      has_data: true,
      monitor_ranking: monitors,
    },
    response_times: {
      sample_count: 200,
      average_ms: 145,
      min_ms: 95,
      max_ms: 340,
      median_ms: 140,
      p95_ms: 260,
      p99_ms: 310,
      p95_min_samples: 5,
      p99_min_samples: 20,
      comparison: {
        previous_average_ms: 170,
        delta_ms: -25,
        delta_percent: -14.71,
        direction: 'improved',
      },
      slowest_monitors: [
        {
          monitor_id: 10,
          name: 'Marketing Website',
          url: 'https://example.com',
          average_ms: 145,
          min_ms: 95,
          max_ms: 340,
          samples: 200,
        },
      ],
    },
    incidents: {
      total_incidents: 1,
      open_incidents: 0,
      resolved_incidents: 1,
      total_downtime_seconds: 180,
      average_downtime_seconds: 180,
      longest_downtime_seconds: 180,
      incident_frequency_per_day: 0.03,
      most_unreliable_monitors: [
        {
          monitor_id: 10,
          name: 'Marketing Website',
          url: 'https://example.com',
          incident_count: 1,
          open_incidents: 0,
          total_downtime_seconds: 180,
          failed_checks: 1,
        },
      ],
      highest_failure_monitors: [
        {
          monitor_id: 10,
          name: 'Marketing Website',
          url: 'https://example.com',
          failed_checks: 1,
          total_checks: 200,
          incident_count: 1,
        },
      ],
    },
    sla: {
      global_target_percent: 99.9,
      effective_target_percent: 99.9,
      presets: [99, 99.5, 99.9, 99.95, 99.99],
      min_target_percent: 50,
      max_target_percent: 99.999,
      actual_availability_percent: 99.85,
      duration_based_availability_percent: 99.993,
      availability_difference_percent: -0.05,
      status: 'missed',
      achieved: false,
      window_seconds: 2592000,
      allowed_downtime_seconds: 2592,
      actual_downtime_seconds: 180,
      remaining_downtime_budget_seconds: 2412,
      measurement_model: {
        availability_basis: 'check_based',
        downtime_budget_basis: 'incident_duration_based',
        limitations: [
          'Actual availability is calculated from eligible checks, while downtime budgets measure incident durations.',
        ],
      },
      summary_counts: {
        achieved: 0,
        missed: 1,
        insufficient_data: 0,
      },
      monitors: [
        {
          monitor_id: 10,
          name: 'Marketing Website',
          url: 'https://example.com',
          is_active: true,
          target_percent: 99.9,
          uses_custom_target: false,
          actual_availability_percent: 99.85,
          duration_based_availability_percent: 99.993,
          availability_difference_percent: -0.05,
          status: 'missed',
          allowed_downtime_seconds: 2592,
          actual_downtime_seconds: 180,
          remaining_downtime_budget_seconds: 2412,
          total_checks: 200,
        },
      ],
    },
    trends: {
      granularity: 'daily',
      uptime: [
        {
          bucket: '2026-12-26 00:00:00',
          timestamp: '2026-12-26T00:00:00.000000Z',
          label: 'Dec 26',
          uptime_percent: 100,
          total_checks: 100,
          successful_checks: 100,
          failed_checks: 0,
        },
        {
          bucket: '2026-12-27 00:00:00',
          timestamp: '2026-12-27T00:00:00.000000Z',
          label: 'Dec 27',
          uptime_percent: 99.7,
          total_checks: 100,
          successful_checks: 99,
          failed_checks: 1,
        },
      ],
      response_times: [
        {
          bucket: '2026-12-26 00:00:00',
          timestamp: '2026-12-26T00:00:00.000000Z',
          label: 'Dec 26',
          average_ms: 140,
          min_ms: 95,
          max_ms: 280,
          samples: 100,
        },
        {
          bucket: '2026-12-27 00:00:00',
          timestamp: '2026-12-27T00:00:00.000000Z',
          label: 'Dec 27',
          average_ms: 150,
          min_ms: 105,
          max_ms: 340,
          samples: 100,
        },
      ],
    },
    monitors,
    ...overrides,
  }
}

function createMockMonitorDetail(): MonitorReportDetailData {
  const base = createMockOverview()
  return {
    meta: { ...base.meta, scope: 'single_monitor' },
    monitor: {
      id: 10,
      name: 'Marketing Website',
      url: 'https://example.com',
      description: 'Public marketing site',
      is_active: true,
      current_status: 'up',
      check_interval: 5,
      timeout: 15,
      expected_status_codes: ['200-399'],
      sla_target_percent: 99.9,
      last_checked_at: '2026-12-27T11:30:00.000000Z',
      last_response_time_ms: 145,
      last_http_status: 200,
    },
    summary: base.summary,
    response_times: base.response_times,
    incidents_summary: base.incidents,
    sla: base.sla,
    trends: base.trends,
    recent_checks: {
      data: [
        {
          id: 501,
          status: 'up',
          http_status_code: 200,
          response_time_ms: 145,
          error_message: null,
          checked_at: '2026-12-27T11:30:00.000000Z',
        },
      ],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 1,
        from: 1,
        to: 1,
      },
    },
    incident_history: {
      data: [
        {
          id: 77,
          monitor_id: 10,
          monitor_name: 'Marketing Website',
          monitor_url: 'https://example.com',
          title: 'Marketing Website is down',
          description: 'HTTP 503',
          status: 'resolved',
          is_ongoing: false,
          started_at: '2026-12-27T08:00:00.000000Z',
          resolved_at: '2026-12-27T08:03:00.000000Z',
          duration_seconds: 180,
          window_downtime_seconds: 180,
        },
      ],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 1,
        from: 1,
        to: 1,
      },
    },
  }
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

function renderApp(initialEntries: string[] = ['/reports']) {
  const testQueryClient = createQueryClient()
  testQueryClient.setDefaultOptions({
    queries: { retry: false },
  })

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

describe('Stage 7 Reports & Analytics UI', () => {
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
    vi.spyOn(monitorService, 'fetchMonitors').mockResolvedValue({
      data: [
        {
          id: 10,
          name: 'Marketing Website',
          url: 'https://example.com',
          description: null,
          check_interval: 5,
          timeout: 15,
          expected_status_codes: ['200-399'],
          is_active: true,
          sla_target_percent: 99.9,
          current_status: 'up',
          created_at: '2026-12-27T09:00:00.000000Z',
          updated_at: '2026-12-27T09:00:00.000000Z',
        },
      ],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 50,
        total: 1,
        from: 1,
        to: 1,
        total_monitors: 1,
        active_monitors: 1,
        paused_monitors: 0,
      },
    })
    vi.spyOn(reportService, 'fetchReportOverview').mockResolvedValue({
      data: createMockOverview(),
    })
    vi.spyOn(reportService, 'fetchMonitorReportDetail').mockResolvedValue({
      data: createMockMonitorDetail(),
    })
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('renders summary cards, response-time percentiles, incident analytics, SLA tracking, and monitor ranking', async () => {
    renderApp(['/reports'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Reports' }),
    ).toBeInTheDocument()

    expect(await screen.findAllByText('99.85%')).not.toHaveLength(0)
    expect(screen.getByText('260 ms')).toBeInTheDocument() // P95
    expect(screen.getByText('310 ms')).toBeInTheDocument() // P99
    expect(screen.getByText('-25 ms vs prior period')).toBeInTheDocument()
    expect(screen.getAllByText('SLA Missed').length).toBeGreaterThanOrEqual(1)
    expect(screen.getAllByText('Marketing Website').length).toBeGreaterThanOrEqual(1)
  })

  it('supports date range filters, monitor filter, and updating global SLA target', async () => {
    const user = userEvent.setup()
    const overviewSpy = vi.spyOn(reportService, 'fetchReportOverview')
    const slaSpy = vi.spyOn(reportService, 'updateGlobalSlaTarget').mockResolvedValue({
      message: 'Global SLA target updated successfully.',
      data: { global_sla_target_percent: 99.5 },
    })

    renderApp(['/reports'])
    await screen.findByRole('heading', { level: 1, name: 'Reports' })

    await user.selectOptions(screen.getByLabelText('Report date range'), '7d')
    await waitFor(() => {
      expect(overviewSpy).toHaveBeenCalledWith(
        expect.objectContaining({ range: '7d' }),
        expect.anything(),
      )
    })

    await user.selectOptions(screen.getByLabelText('Filter report by monitor'), '10')
    await waitFor(() => {
      expect(overviewSpy).toHaveBeenCalledWith(
        expect.objectContaining({ range: '7d', monitorId: 10 }),
        expect.anything(),
      )
    })

    await user.click(screen.getByRole('button', { name: '99.5%' }))
    await user.click(screen.getByRole('button', { name: /save target/i }))

    await waitFor(() => {
      expect(slaSpy).toHaveBeenCalledWith(99.5)
    })
    expect(
      await screen.findByText(/global sla target saved \(99\.5%\)/i),
    ).toBeInTheDocument()
  })

  it('triggers PDF and CSV exports and shows confirmation feedback', async () => {
    const user = userEvent.setup()
    const pdfSpy = vi.spyOn(reportService, 'downloadReportPdf').mockResolvedValue({
      filename: 'uptimewatch-report-all-monitors-30d.pdf',
      size: 14200,
    })
    const csvSpy = vi.spyOn(reportService, 'downloadReportCsv').mockResolvedValue({
      filename: 'uptimewatch-incidents-all-monitors-30d.csv',
      size: 2048,
    })

    renderApp(['/reports'])
    await screen.findByRole('heading', { level: 1, name: 'Reports' })

    await user.click(screen.getByRole('button', { name: /export pdf/i }))
    await waitFor(() => {
      expect(pdfSpy).toHaveBeenCalledWith(expect.objectContaining({ range: '30d' }))
    })
    expect(
      await screen.findByText(
        /downloaded pdf report \(uptimewatch-report-all-monitors-30d\.pdf\)/i,
      ),
    ).toBeInTheDocument()

    await user.selectOptions(screen.getByLabelText('Select CSV report type'), 'incidents')
    await user.click(screen.getByRole('button', { name: /export csv/i }))
    await waitFor(() => {
      expect(csvSpy).toHaveBeenCalledWith(
        'incidents',
        expect.objectContaining({ range: '30d' }),
      )
    })
    expect(
      await screen.findByText(
        /downloaded csv export \(uptimewatch-incidents-all-monitors-30d\.csv\)/i,
      ),
    ).toBeInTheDocument()
  })

  it('opens the detailed single-monitor report view and navigates back to Reports overview', async () => {
    const user = userEvent.setup()
    renderApp(['/reports/monitors/10'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Marketing Website' }),
    ).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Incident History' })).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Check History' })).toBeInTheDocument()
    expect(screen.getByText('Marketing Website is down')).toBeInTheDocument()

    await user.click(screen.getByRole('link', { name: /back to reports overview/i }))
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Reports' }),
    ).toBeInTheDocument()
  })

  it('handles empty no-data state honestly, error recovery retry, and dark theme switching', async () => {
    const user = userEvent.setup()
    const emptyOverview = createMockOverview({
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
      trends: { granularity: 'daily', uptime: [], response_times: [] },
      monitors: [],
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
      sla: {
        ...createMockOverview().sla,
        actual_availability_percent: null,
        availability_difference_percent: null,
        status: 'insufficient_data',
        achieved: false,
        monitors: [],
      },
    })

    const spy = vi
      .spyOn(reportService, 'fetchReportOverview')
      .mockRejectedValueOnce(new Error('Reports service offline'))
      .mockResolvedValueOnce({ data: emptyOverview })

    renderApp(['/reports'])

    expect(
      await screen.findByText(/unable to load report analytics/i),
    ).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /retry/i }))
    await waitFor(() => {
      expect(spy).toHaveBeenCalledTimes(2)
    })

    expect(await screen.findByText('No uptime trend data')).toBeInTheDocument()
    expect(screen.getByText('Insufficient Data')).toBeInTheDocument()
    expect(screen.queryByText('100.00%')).toBeNull()

    await user.click(screen.getByRole('button', { name: /switch to dark mode/i }))
    expect(document.documentElement.dataset.theme).toBe('dark')
    expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark')
  })
})
