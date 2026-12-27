import { QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import axios from 'axios'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider, ThemeProvider } from '../components/layout'
import { createQueryClient } from '../lib'
import { AppRoutes } from '../routes'
import * as authService from '../services/authService'
import * as healthService from '../services/healthService'
import * as monitorService from '../services/monitorService'
import * as statusPageService from '../services/statusPageService'
import type {
  AdminStatusPage,
  AdminUser,
  PublicStatusHistoryData,
  PublicStatusPageData,
} from '../types'

const mockAdmin: AdminUser = {
  id: 1,
  name: 'Alex Admin',
  email: 'admin@example.com',
  created_at: '2026-12-27T09:00:00.000000Z',
}

function createAdminPage(overrides: Partial<AdminStatusPage> = {}): AdminStatusPage {
  return {
    id: 1,
    name: 'Acme Platform',
    slug: 'acme-platform',
    public_path: '/status/acme-platform',
    description: 'Live status for Acme services.',
    organization_name: 'Acme Inc.',
    logo_url: null,
    has_logo: false,
    brand_primary_color: '#10B981',
    brand_accent_color: '#059669',
    seo_title: 'Acme Platform Status',
    seo_description: 'Real-time Acme status.',
    is_published: false,
    is_public: true,
    services_count: 1,
    overall: {
      status: 'operational',
      label: 'All Systems Operational',
      summary: 'All monitored services are operating normally.',
    },
    groups: [
      {
        id: 10,
        status_page_id: 1,
        name: 'Core Infrastructure',
        description: 'Primary APIs',
        display_order: 1,
        is_visible: true,
        services: [
          {
            id: 100,
            status_page_id: 1,
            status_page_group_id: 10,
            monitor_id: 5,
            display_name: 'Customer API',
            public_name: 'Customer API',
            description: null,
            display_order: 1,
            is_visible: true,
            monitor: {
              id: 5,
              name: 'API Monitor',
              url: 'https://api.example.com',
              is_active: true,
              current_status: 'up',
              last_response_time_ms: 140,
              last_checked_at: '2026-12-27T11:50:00.000000Z',
            },
          },
        ],
      },
    ],
    created_at: '2026-12-27T10:00:00.000000Z',
    updated_at: '2026-12-27T10:00:00.000000Z',
    ...overrides,
  }
}

function createPublicData(
  overrides: Partial<PublicStatusPageData> = {},
): PublicStatusPageData {
  return {
    page: {
      name: 'Acme Platform',
      slug: 'acme-platform',
      description: 'Live operational status.',
      organization_name: 'Acme Inc.',
      logo_url: null,
      brand_primary_color: '#10B981',
      brand_accent_color: '#059669',
      seo_title: 'Acme Platform Status',
      seo_description: 'Live status.',
      is_preview: false,
      is_published: true,
    },
    overall: {
      status: 'operational',
      label: 'All Systems Operational',
      summary: 'All monitored services are operating normally.',
    },
    service_groups: [
      {
        id: 10,
        name: 'Core Infrastructure',
        description: 'Primary APIs',
        services: [
          {
            id: 100,
            name: 'Customer API',
            description: 'Public REST API',
            status: 'operational',
            status_label: 'Operational',
            last_checked_at: '2026-12-27T11:55:00.000000Z',
          },
        ],
      },
    ],
    active_incidents: [],
    active_maintenance: [],
    upcoming_maintenance: [
      {
        id: 3,
        title: 'Database Upgrade',
        description: 'Scheduled engine upgrade.',
        status: 'scheduled',
        timezone: 'UTC',
        scheduled_start_at: '2026-12-28T02:00:00.000000Z',
        scheduled_end_at: '2026-12-28T04:00:00.000000Z',
        scheduled_start_display: 'Dec 28, 2026 02:00 UTC',
        scheduled_end_display: 'Dec 28, 2026 04:00 UTC',
        affected_services: [{ id: 100, name: 'Customer API' }],
      },
    ],
    degraded_threshold_ms: 2000,
    last_updated_at: '2026-12-27T11:55:00.000000Z',
    refreshed_at: '2026-12-27T12:00:00.000000Z',
    ...overrides,
  }
}

function createHistoryData(days: 7 | 30): PublicStatusHistoryData {
  return {
    days,
    calculation_basis: 'check_based',
    calculation_label: 'Check-based availability (successful checks / total checks)',
    overall_uptime_percent: 99.5,
    total_checks: 200,
    successful_checks: 199,
    daily: [
      {
        date: '2026-12-26',
        uptime_percent: 100,
        total_checks: 100,
        successful_checks: 100,
        failed_checks: 0,
        status: 'operational',
      },
      {
        date: '2026-12-27',
        uptime_percent: 99,
        total_checks: 100,
        successful_checks: 99,
        failed_checks: 1,
        status: 'degraded',
      },
    ],
    services: [
      {
        service_id: 100,
        name: 'Customer API',
        uptime_percent: 99.5,
        total_checks: 200,
        successful_checks: 199,
        days: [
          {
            date: '2026-12-27',
            uptime_percent: 99.5,
            total_checks: 200,
            successful_checks: 199,
            failed_checks: 1,
            status: 'degraded',
          },
        ],
      },
    ],
  }
}

function mockMatchMedia() {
  Object.defineProperty(window, 'matchMedia', {
    writable: true,
    value: vi.fn().mockImplementation(() => ({
      matches: false,
      media: '',
      onchange: null,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      addListener: vi.fn(),
      removeListener: vi.fn(),
      dispatchEvent: vi.fn(),
    })),
  })
}

function renderApp(initialEntries: string[]) {
  const testQueryClient = createQueryClient()
  testQueryClient.setDefaultOptions({ queries: { retry: false } })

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

describe('Stage 8 Status Pages (Admin & Public UI)', () => {
  beforeEach(() => {
    window.localStorage.clear()
    mockMatchMedia()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(mockAdmin)
    vi.spyOn(healthService, 'fetchHealthStatus').mockResolvedValue({
      status: 'ok',
      application: 'UptimeWatch',
      version: '1.0.0',
    })
    vi.spyOn(statusPageService, 'fetchStatusPages').mockResolvedValue({
      data: [createAdminPage()],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 1,
        from: 1,
        to: 1,
      },
    })
    vi.spyOn(statusPageService, 'fetchStatusPage').mockResolvedValue({
      data: createAdminPage(),
    })
    vi.spyOn(statusPageService, 'fetchMaintenanceWindows').mockResolvedValue({
      data: [],
    })
    vi.spyOn(monitorService, 'fetchMonitors').mockResolvedValue({
      data: [
        {
          id: 5,
          name: 'API Monitor',
          url: 'https://api.example.com',
          description: null,
          check_interval: 5,
          timeout: 15,
          expected_status_codes: ['200-399'],
          is_active: true,
          current_status: 'up',
          created_at: '2026-12-27T09:00:00.000000Z',
          updated_at: '2026-12-27T09:00:00.000000Z',
        },
        {
          id: 6,
          name: 'Billing Service',
          url: 'https://billing.example.com',
          description: null,
          check_interval: 5,
          timeout: 15,
          expected_status_codes: ['200-399'],
          is_active: true,
          current_status: 'up',
          created_at: '2026-12-27T09:00:00.000000Z',
          updated_at: '2026-12-27T09:00:00.000000Z',
        },
      ],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 50,
        total: 2,
        from: 1,
        to: 2,
        total_monitors: 2,
        active_monitors: 2,
        paused_monitors: 0,
      },
    })
    vi.spyOn(monitorService, 'fetchIncidents').mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 30,
        total: 0,
        from: null,
        to: null,
        open_incidents: 0,
        resolved_incidents: 0,
      },
    })
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('lists status pages, creates a new page with auto-generated slug, and toggles publish', async () => {
    const user = userEvent.setup()
    const createSpy = vi.spyOn(statusPageService, 'createStatusPage').mockResolvedValue({
      message: 'Status page created successfully.',
      data: createAdminPage({ id: 2, name: 'Nova Cloud', slug: 'nova-cloud' }),
    })
    const publishSpy = vi
      .spyOn(statusPageService, 'publishStatusPage')
      .mockResolvedValue({
        message: 'Status page published successfully.',
        data: createAdminPage({ is_published: true }),
      })

    renderApp(['/status-pages'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Status Pages' }),
    ).toBeInTheDocument()
    expect(await screen.findByText('Acme Platform')).toBeInTheDocument()
    expect(screen.getByText('/status/acme-platform')).toBeInTheDocument()

    // Create page modal
    await user.click(screen.getByRole('button', { name: /create status page/i }))
    const dialog = await screen.findByRole('dialog', { name: /create status page/i })
    await user.type(within(dialog).getByLabelText(/page name/i), 'Nova Cloud')
    expect(within(dialog).getByLabelText(/url slug/i)).toHaveValue('nova-cloud')

    await user.click(within(dialog).getByRole('button', { name: /create status page/i }))
    await waitFor(() => {
      expect(createSpy).toHaveBeenCalledWith(
        expect.objectContaining({ name: 'Nova Cloud', slug: 'nova-cloud' }),
      )
    })

    // Publish existing page
    await user.click(screen.getByRole('button', { name: /^publish$/i }))
    await waitFor(() => {
      expect(publishSpy).toHaveBeenCalledWith(1)
    })
  })

  it('manages service groups, monitor assignment, public incidents, and maintenance windows', async () => {
    const user = userEvent.setup()
    const createGroupSpy = vi
      .spyOn(statusPageService, 'createStatusPageGroup')
      .mockResolvedValue({ message: 'Service group created successfully.' })
    const assignSpy = vi
      .spyOn(statusPageService, 'assignMonitorToGroup')
      .mockResolvedValue({ message: 'Monitor assigned to service group successfully.' })
    const createIncidentSpy = vi
      .spyOn(statusPageService, 'createPublicIncident')
      .mockResolvedValue({
        message: 'Incident created successfully.',
        data: {
          id: 50,
          monitor_id: 5,
          title: 'API Outage',
          description: null,
          status: 'open',
          is_public: true,
          started_at: '2026-12-27T12:00:00.000000Z',
          resolved_at: null,
          duration_seconds: 0,
          created_at: null,
          updated_at: null,
        },
      })
    const createMaintSpy = vi
      .spyOn(statusPageService, 'createMaintenanceWindow')
      .mockResolvedValue({
        message: 'Maintenance window scheduled successfully.',
        data: {
          id: 9,
          status_page_id: 1,
          title: 'DB Upgrade',
          description: null,
          scheduled_start_at: '2026-12-28T01:00:00.000000Z',
          scheduled_end_at: '2026-12-28T03:00:00.000000Z',
          scheduled_start_local: '2026-12-28T01:00',
          scheduled_end_local: '2026-12-28T03:00',
          scheduled_start_display: 'Dec 28, 2026 01:00 UTC',
          scheduled_end_display: 'Dec 28, 2026 03:00 UTC',
          timezone: 'UTC',
          status: 'scheduled',
          effective_status: 'scheduled',
          is_public: true,
          service_ids: [],
          services: [],
          created_at: null,
          updated_at: null,
        },
      })

    renderApp(['/status-pages/1'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Acme Platform' }),
    ).toBeInTheDocument()

    // Create group
    await user.type(screen.getByLabelText('Service group name'), 'Web Apps')
    await user.click(screen.getByRole('button', { name: /add group/i }))
    await waitFor(() => {
      expect(createGroupSpy).toHaveBeenCalledWith(
        1,
        expect.objectContaining({ name: 'Web Apps' }),
      )
    })

    // Assign monitor
    await user.click(screen.getByRole('button', { name: /assign monitor/i }))
    await waitFor(() => {
      expect(assignSpy).toHaveBeenCalledWith(
        1,
        10,
        expect.objectContaining({ monitor_id: 6 }),
      )
    })

    // Switch to Public Incidents tab
    await user.click(screen.getByRole('tab', { name: /public incidents/i }))
    await user.type(screen.getByLabelText('Public incident title'), 'API Outage')
    await user.click(screen.getByRole('button', { name: /create public incident/i }))
    await waitFor(() => {
      expect(createIncidentSpy).toHaveBeenCalledWith(
        expect.objectContaining({ public_title: 'API Outage', is_public: true }),
      )
    })

    // Switch to Maintenance tab, change timezone to Africa/Lagos, confirm wall-clock preserved
    await user.click(screen.getByRole('tab', { name: /maintenance/i }))
    const startInput = screen.getByLabelText(/planned start/i) as HTMLInputElement
    const endInput = screen.getByLabelText(/planned end/i) as HTMLInputElement
    const originalStartValue = startInput.value
    const originalEndValue = endInput.value

    await user.selectOptions(
      screen.getByLabelText('Maintenance timezone'),
      'Africa/Lagos',
    )
    // Changing timezone must NOT silently shift wall-clock input values
    expect(startInput.value).toBe(originalStartValue)
    expect(endInput.value).toBe(originalEndValue)

    await user.type(screen.getByLabelText('Maintenance title'), 'DB Upgrade')
    await user.click(screen.getByRole('button', { name: /schedule maintenance/i }))
    await waitFor(() => {
      expect(createMaintSpy).toHaveBeenCalledWith(
        1,
        expect.objectContaining({ title: 'DB Upgrade', timezone: 'Africa/Lagos' }),
      )
    })
  })

  it('renders authenticated preview for unpublished status page', async () => {
    vi.spyOn(statusPageService, 'fetchStatusPagePreview').mockResolvedValue({
      data: {
        status: createPublicData({
          page: { ...createPublicData().page, is_preview: true, is_published: false },
        }),
        history: createHistoryData(30),
        incidents: {
          data: [],
          meta: {
            current_page: 1,
            last_page: 1,
            per_page: 10,
            total: 0,
            from: null,
            to: null,
          },
        },
        maintenance: { in_progress: [], upcoming: [], completed: [] },
      },
    })

    renderApp(['/status-pages/1/preview'])

    expect(await screen.findByText(/administrator preview mode/i)).toBeInTheDocument()
    expect(
      screen.getByRole('heading', { level: 1, name: 'Acme Platform' }),
    ).toBeInTheDocument()
  })

  it('renders public status page without authentication, supports 7-day/30-day switch, and shows 404 for unpublished slugs', async () => {
    const user = userEvent.setup()

    // Logged-out visitor
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(null)
    vi.spyOn(statusPageService, 'fetchPublicStatusPage').mockResolvedValue({
      data: createPublicData(),
    })
    const historySpy = vi
      .spyOn(statusPageService, 'fetchPublicStatusHistory')
      .mockImplementation(async (_slug, days) => ({
        data: createHistoryData(days),
      }))
    vi.spyOn(statusPageService, 'fetchPublicStatusIncidents').mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 0,
        from: null,
        to: null,
      },
    })
    vi.spyOn(statusPageService, 'fetchPublicStatusMaintenance').mockResolvedValue({
      data: {
        in_progress: [],
        upcoming: createPublicData().upcoming_maintenance,
        completed: [],
      },
    })

    const { unmount } = renderApp(['/status/acme-platform'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Acme Platform' }),
    ).toBeInTheDocument()
    expect(screen.getByText('All Systems Operational')).toBeInTheDocument()
    expect(screen.getAllByText('Customer API').length).toBeGreaterThanOrEqual(1)
    expect(screen.getByText('Database Upgrade')).toBeInTheDocument()
    expect(screen.getByText('Powered by UptimeWatch')).toBeInTheDocument()
    // Must NOT expose admin navigation or login link
    expect(screen.queryByLabelText('Primary navigation')).toBeNull()
    expect(screen.queryByRole('link', { name: /sign in/i })).toBeNull()

    // Switch from 30 days to 7 days
    await user.click(screen.getByRole('button', { name: '7 days' }))
    await waitFor(() => {
      expect(historySpy).toHaveBeenCalledWith('acme-platform', 7, expect.anything())
    })

    unmount()

    // Unpublished / unknown slug shows clean 404 state
    const notFoundError = new axios.AxiosError('Not Found')
    Object.defineProperty(notFoundError, 'response', { value: { status: 404 } })
    vi.spyOn(statusPageService, 'fetchPublicStatusPage').mockRejectedValue(notFoundError)

    renderApp(['/status/unpublished-page'])
    expect(
      await screen.findByRole('heading', { level: 1, name: /status page not found/i }),
    ).toBeInTheDocument()
  })
})
