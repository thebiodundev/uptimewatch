import { QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider, ThemeProvider } from '../components/layout'
import { createQueryClient } from '../lib'
import { AppRoutes } from '../routes'
import * as authService from '../services/authService'
import * as healthService from '../services/healthService'
import * as monitorService from '../services/monitorService'
import type { AdminUser } from '../types'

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

function renderRoute(initialEntries: string[]) {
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

describe('Stage 5 History and Incidents UI', () => {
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
          id: 1,
          name: 'Primary API',
          url: 'https://api.example.com',
          description: null,
          check_interval: 5,
          timeout: 15,
          expected_status_codes: ['200-399'],
          is_active: true,
          current_status: 'up',
          last_checked_at: '2026-12-27T10:00:00.000000Z',
          last_response_time_ms: 112,
          last_http_status: 200,
          created_at: '2026-12-27T09:00:00.000000Z',
          updated_at: '2026-12-27T10:00:00.000000Z',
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
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('displays recorded check history with HTTP codes, latency, and errors', async () => {
    vi.spyOn(monitorService, 'fetchAllChecks').mockResolvedValue({
      data: [
        {
          id: 101,
          monitor_id: 1,
          monitor: { id: 1, name: 'Primary API', url: 'https://api.example.com' },
          status: 'up',
          http_status_code: 200,
          response_time_ms: 112,
          error_message: null,
          checked_at: '2026-12-27T10:00:00.000000Z',
          created_at: '2026-12-27T10:00:00.000000Z',
        },
        {
          id: 100,
          monitor_id: 1,
          monitor: { id: 1, name: 'Primary API', url: 'https://api.example.com' },
          status: 'down',
          http_status_code: 503,
          response_time_ms: 420,
          error_message: 'Unexpected HTTP status code 503.',
          checked_at: '2026-12-27T09:55:00.000000Z',
          created_at: '2026-12-27T09:55:00.000000Z',
        },
      ],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 20,
        total: 2,
        from: 1,
        to: 2,
      },
    })

    renderRoute(['/history'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Monitoring History' }),
    ).toBeInTheDocument()
    expect(await screen.findByText('112 ms')).toBeInTheDocument()
    expect(screen.getByText('Unexpected HTTP status code 503.')).toBeInTheDocument()
    expect(screen.getByText('503')).toBeInTheDocument()
  })

  it('displays incidents list and navigates to incident detail view', async () => {
    const user = userEvent.setup()

    vi.spyOn(monitorService, 'fetchIncidents').mockResolvedValue({
      data: [
        {
          id: 7,
          monitor_id: 1,
          monitor: { id: 1, name: 'Primary API', url: 'https://api.example.com' },
          title: 'Primary API is down',
          description: 'Unexpected HTTP status code 503.',
          status: 'resolved',
          started_at: '2026-12-27T09:40:00.000000Z',
          resolved_at: '2026-12-27T09:50:00.000000Z',
          duration_seconds: 600,
          created_at: '2026-12-27T09:40:00.000000Z',
          updated_at: '2026-12-27T09:50:00.000000Z',
        },
      ],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 20,
        total: 1,
        from: 1,
        to: 1,
        open_incidents: 0,
        resolved_incidents: 1,
      },
    })

    vi.spyOn(monitorService, 'fetchIncidentDetail').mockResolvedValue({
      data: {
        id: 7,
        monitor_id: 1,
        monitor: { id: 1, name: 'Primary API', url: 'https://api.example.com' },
        title: 'Primary API is down',
        description: 'Unexpected HTTP status code 503.',
        status: 'resolved',
        started_at: '2026-12-27T09:40:00.000000Z',
        resolved_at: '2026-12-27T09:50:00.000000Z',
        duration_seconds: 600,
        created_at: '2026-12-27T09:40:00.000000Z',
        updated_at: '2026-12-27T09:50:00.000000Z',
      },
      checks: [
        {
          id: 99,
          monitor_id: 1,
          status: 'down',
          http_status_code: 503,
          response_time_ms: 350,
          error_message: 'Unexpected HTTP status code 503.',
          checked_at: '2026-12-27T09:40:00.000000Z',
          created_at: '2026-12-27T09:40:00.000000Z',
        },
      ],
    })

    renderRoute(['/incidents'])

    const incidentLink = await screen.findByRole('link', {
      name: /primary api is down/i,
    })
    expect(incidentLink).toHaveTextContent(/10m/i)

    await user.click(incidentLink)

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Primary API is down' }),
    ).toBeInTheDocument()
    expect(screen.getByText('Surrounding Check Results')).toBeInTheDocument()
    expect(screen.getByText('350 ms')).toBeInTheDocument()
  })

  it('shows error state with retry when history API fails', async () => {
    vi.spyOn(monitorService, 'fetchAllChecks').mockRejectedValue(
      new Error('Failed to load check logs'),
    )

    renderRoute(['/history'])

    const alert = await screen.findByRole('alert')
    expect(alert).toHaveTextContent(/failed to load check logs/i)
  })
})
