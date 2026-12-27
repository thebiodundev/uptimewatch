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
import * as monitoringService from '../services/monitoringService'
import * as monitorService from '../services/monitorService'
import type { AdminUser, Monitor, MonitorListResponse } from '../types'

const mockAdmin: AdminUser = {
  id: 1,
  name: 'Alex Admin',
  email: 'admin@example.com',
  created_at: '2026-12-27T09:00:00.000000Z',
}

const sampleMonitors: Monitor[] = [
  {
    id: 1,
    name: 'Marketing Site',
    url: 'https://example.com',
    description: 'Primary company site',
    check_interval: 5,
    timeout: 15,
    expected_status_codes: ['200-399'],
    is_active: true,
    created_at: '2026-12-27T09:00:00.000000Z',
    updated_at: '2026-12-27T09:00:00.000000Z',
  },
  {
    id: 2,
    name: 'Legacy Portal',
    url: 'https://legacy.example.org',
    description: null,
    check_interval: 15,
    timeout: 20,
    expected_status_codes: ['200', '204'],
    is_active: false,
    created_at: '2026-12-26T09:00:00.000000Z',
    updated_at: '2026-12-26T09:00:00.000000Z',
  },
]

function buildListResponse(items: Monitor[]): MonitorListResponse {
  const activeCount = items.filter((item) => item.is_active).length
  const pausedCount = items.length - activeCount

  return {
    data: items,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 10,
      total: items.length,
      from: items.length > 0 ? 1 : null,
      to: items.length > 0 ? items.length : null,
      total_monitors: items.length,
      active_monitors: activeCount,
      paused_monitors: pausedCount,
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

function renderMonitorsRoute(initialEntries: string[] = ['/monitors']) {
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

describe('MonitorsPage (Stage 4 Website Management)', () => {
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
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('renders loading skeletons, empty state, and error state with retry', async () => {
    const user = userEvent.setup()
    let rejectFirst!: (reason?: unknown) => void
    const fetchSpy = vi
      .spyOn(monitorService, 'fetchMonitors')
      .mockImplementationOnce(
        () =>
          new Promise<MonitorListResponse>((_resolve, reject) => {
            rejectFirst = reject
          }),
      )
      .mockResolvedValueOnce(buildListResponse([]))

    renderMonitorsRoute()

    await screen.findByRole('heading', { level: 1, name: 'Monitors' })

    rejectFirst(new Error('Database connection error'))

    const alert = await screen.findByRole('alert')
    expect(alert).toHaveTextContent(/database connection error/i)

    await user.click(screen.getByRole('button', { name: /retry/i }))

    await waitFor(() => {
      expect(fetchSpy).toHaveBeenCalledTimes(2)
    })
    expect(await screen.findByText('No monitors configured yet')).toBeInTheDocument()
  })

  it('lists monitors, searches by name/URL, and filters by active/paused', async () => {
    const user = userEvent.setup()
    const fetchSpy = vi
      .spyOn(monitorService, 'fetchMonitors')
      .mockResolvedValue(buildListResponse(sampleMonitors))

    renderMonitorsRoute()

    expect((await screen.findAllByText('Marketing Site')).length).toBeGreaterThanOrEqual(
      1,
    )
    expect(screen.getAllByText('https://example.com').length).toBeGreaterThanOrEqual(1)
    expect(screen.getAllByText('200–399').length).toBeGreaterThanOrEqual(1)
    expect(screen.getAllByText('Legacy Portal').length).toBeGreaterThanOrEqual(1)

    const filterGroup = screen.getByRole('group', { name: /filter monitors by status/i })
    await user.click(within(filterGroup).getByRole('button', { name: /active/i }))
    await waitFor(() => {
      expect(fetchSpy).toHaveBeenCalledWith(
        expect.objectContaining({ status: 'active' }),
        expect.anything(),
      )
    })

    await user.click(within(filterGroup).getByRole('button', { name: /paused/i }))
    await waitFor(() => {
      expect(fetchSpy).toHaveBeenCalledWith(
        expect.objectContaining({ status: 'paused' }),
        expect.anything(),
      )
    })

    await user.type(screen.getByLabelText(/search monitors/i), 'Marketing')
    await waitFor(() => {
      expect(fetchSpy).toHaveBeenCalledWith(
        expect.objectContaining({ search: 'Marketing' }),
        expect.anything(),
      )
    })
  })

  it('validates unsafe URLs and creates a new monitor with defaults', async () => {
    const user = userEvent.setup()
    const createdMonitor: Monitor = {
      id: 3,
      name: 'Docs Portal',
      url: 'https://docs.example.com',
      description: 'Public docs',
      check_interval: 5,
      timeout: 15,
      expected_status_codes: ['200-399'],
      is_active: true,
      created_at: '2026-12-27T10:00:00.000000Z',
      updated_at: '2026-12-27T10:00:00.000000Z',
    }

    vi.spyOn(monitorService, 'fetchMonitors')
      .mockResolvedValueOnce(buildListResponse([]))
      .mockResolvedValueOnce(buildListResponse([createdMonitor]))

    const createSpy = vi.spyOn(monitorService, 'createMonitor').mockResolvedValue({
      message: 'Monitor created successfully.',
      data: createdMonitor,
    })

    renderMonitorsRoute()

    await screen.findByText('No monitors configured yet')
    await user.click(
      screen.getAllByRole('button', { name: /add your first monitor/i })[0],
    )

    const dialog = screen.getByRole('dialog', { name: 'Add Monitor' })
    expect(within(dialog).getByLabelText(/check interval/i)).toHaveValue(5)
    expect(within(dialog).getByLabelText(/request timeout/i)).toHaveValue(15)
    expect(within(dialog).getByLabelText(/expected http status codes/i)).toHaveValue(
      '200-399',
    )

    await user.type(within(dialog).getByLabelText(/website name/i), 'Docs Portal')
    await user.type(within(dialog).getByLabelText(/website url/i), 'http://localhost')
    await user.click(within(dialog).getByRole('button', { name: /create monitor/i }))

    expect(
      within(dialog).getByText(
        /localhost and internal network hostnames are not allowed/i,
      ),
    ).toBeInTheDocument()
    expect(createSpy).not.toHaveBeenCalled()

    const urlInput = within(dialog).getByLabelText(/website url/i)
    await user.clear(urlInput)
    await user.type(urlInput, 'https://docs.example.com')
    await user.type(within(dialog).getByLabelText(/description/i), 'Public docs')
    await user.click(within(dialog).getByRole('button', { name: /create monitor/i }))

    await waitFor(() => {
      expect(createSpy).toHaveBeenCalledWith({
        name: 'Docs Portal',
        url: 'https://docs.example.com',
        description: 'Public docs',
        check_interval: 5,
        timeout: 15,
        expected_status_codes: ['200-399'],
      })
    })

    expect(await screen.findByRole('status')).toHaveTextContent(
      'Monitor created successfully.',
    )
    expect((await screen.findAllByText('Docs Portal')).length).toBeGreaterThanOrEqual(1)
  })

  it('edits, pauses, resumes, deletes with confirmation, and shows Stage 5 check notice', async () => {
    const user = userEvent.setup()
    let currentItems = [...sampleMonitors]

    vi.spyOn(monitorService, 'fetchMonitors').mockImplementation(async () =>
      buildListResponse(currentItems),
    )

    const updateSpy = vi
      .spyOn(monitorService, 'updateMonitor')
      .mockImplementation(async (id, payload) => {
        currentItems = currentItems.map((item) =>
          item.id === id ? { ...item, ...payload } : item,
        )
        return {
          message: 'Monitor updated successfully.',
          data: currentItems.find((item) => item.id === id)!,
        }
      })

    const pauseSpy = vi
      .spyOn(monitorService, 'pauseMonitor')
      .mockImplementation(async (id) => {
        currentItems = currentItems.map((item) =>
          item.id === id ? { ...item, is_active: false } : item,
        )
        return {
          message: 'Monitor paused successfully.',
          data: currentItems.find((item) => item.id === id)!,
        }
      })

    const resumeSpy = vi
      .spyOn(monitorService, 'resumeMonitor')
      .mockImplementation(async (id) => {
        currentItems = currentItems.map((item) =>
          item.id === id ? { ...item, is_active: true } : item,
        )
        return {
          message: 'Monitor resumed successfully.',
          data: currentItems.find((item) => item.id === id)!,
        }
      })

    const deleteSpy = vi
      .spyOn(monitorService, 'deleteMonitor')
      .mockImplementation(async (id) => {
        currentItems = currentItems.filter((item) => item.id !== id)
        return { message: 'Monitor deleted successfully.' }
      })

    const checkNowSpy = vi
      .spyOn(monitorService, 'triggerMonitorCheckNow')
      .mockResolvedValue({
        message: 'Monitor check has been queued.',
        status: 'queued',
        monitor_id: 1,
        queued_at: '2026-12-27T10:05:00.000000Z',
      })

    renderMonitorsRoute()

    await screen.findAllByText('Marketing Site')

    // Manual Check Now real queued flow
    await user.click(screen.getByRole('button', { name: /check marketing site now/i }))
    await waitFor(() => {
      expect(checkNowSpy).toHaveBeenCalledWith(1)
    })
    expect(screen.getByRole('status')).toHaveTextContent(
      /monitor check has been queued\./i,
    )

    // Edit monitor
    await user.click(screen.getByRole('button', { name: /edit marketing site/i }))
    const editDialog = screen.getByRole('dialog', { name: 'Edit Monitor' })
    const nameInput = within(editDialog).getByLabelText(/website name/i)
    expect(nameInput).toHaveValue('Marketing Site')

    await user.clear(nameInput)
    await user.type(nameInput, 'Marketing Site v2')
    await user.click(within(editDialog).getByRole('button', { name: /save changes/i }))

    await waitFor(() => {
      expect(updateSpy).toHaveBeenCalledWith(
        1,
        expect.objectContaining({ name: 'Marketing Site v2' }),
      )
    })

    // Pause active monitor
    await user.click(screen.getByRole('button', { name: /pause marketing site v2/i }))
    await waitFor(() => {
      expect(pauseSpy).toHaveBeenCalledWith(1)
    })

    // Resume paused monitor
    await user.click(screen.getByRole('button', { name: /resume legacy portal/i }))
    await waitFor(() => {
      expect(resumeSpy).toHaveBeenCalledWith(2)
    })

    // Delete with confirmation dialog
    await user.click(screen.getByRole('button', { name: /delete marketing site v2/i }))
    const deleteDialog = screen.getByRole('dialog', { name: 'Delete monitor' })
    expect(deleteDialog).toHaveTextContent(/removed from your active list/i)
    await user.click(
      within(deleteDialog).getByRole('button', { name: /delete monitor/i }),
    )

    await waitFor(() => {
      expect(deleteSpy).toHaveBeenCalledWith(1)
    })
    expect(await screen.findByRole('status')).toHaveTextContent(
      'Monitor deleted successfully.',
    )
  })

  it('preserves dark and light theme switching on the Monitors page', async () => {
    const user = userEvent.setup()
    vi.spyOn(monitorService, 'fetchMonitors').mockResolvedValue(buildListResponse([]))

    renderMonitorsRoute()
    await screen.findByRole('heading', { level: 1, name: 'Monitors' })

    expect(document.documentElement.dataset.theme).toBe('light')
    await user.click(screen.getByRole('button', { name: /switch to dark mode/i }))
    expect(document.documentElement.dataset.theme).toBe('dark')
    expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark')
  })

  it('integrates real monitors on /dashboard without fabricating operational or uptime metrics', async () => {
    vi.spyOn(monitoringService, 'fetchDashboardOverview').mockResolvedValue({
      endpointStatus: 'connected',
      data: {
        range: '24h',
        summary: {
          totalMonitors: 2,
          activeMonitors: 1,
          pausedMonitors: 1,
          operational: 0,
          down: 0,
          unknown: 1,
          overallUptimePercent: null,
        },
        uptimeHistory: [],
        responseTimeHistory: [],
        monitors: [
          {
            id: 1,
            name: 'Marketing Site',
            url: 'https://example.com',
            status: 'pending',
            responseTimeMs: null,
            lastCheckedAt: null,
            uptimePercent: null,
          },
          {
            id: 2,
            name: 'Legacy Portal',
            url: 'https://legacy.example.org',
            status: 'paused',
            responseTimeMs: null,
            lastCheckedAt: null,
            uptimePercent: null,
          },
        ],
        recentIncidents: [],
        recentActivity: [],
      },
    })

    renderMonitorsRoute(['/dashboard'])

    await screen.findByRole('heading', { level: 1, name: 'Overview' })

    const summary = screen.getByLabelText('Monitoring summary')
    expect(await within(summary).findByText('2')).toBeInTheDocument()
    expect(within(summary).getByText('—')).toBeInTheDocument()
    expect(screen.getByText('Marketing Site')).toBeInTheDocument()
    expect(screen.getAllByText('Not checked yet').length).toBeGreaterThanOrEqual(1)
  })
})
