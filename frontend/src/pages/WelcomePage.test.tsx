import { QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AppShell, AuthProvider, ThemeProvider } from '../components/layout'
import { THEME_STORAGE_KEY, createQueryClient } from '../lib'
import { AppRoutes } from '../routes'
import * as authService from '../services/authService'
import * as healthService from '../services/healthService'
import { WelcomePage } from './WelcomePage'

const mockAdmin = {
  id: 1,
  name: 'Site Admin',
  email: 'admin@example.com',
  created_at: '2026-12-27T09:00:00.000000Z',
}

function mockMatchMedia(prefersDark: boolean) {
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

function renderWelcomePage() {
  const testQueryClient = createQueryClient()

  return render(
    <QueryClientProvider client={testQueryClient}>
      <ThemeProvider>
        <AuthProvider>
          <MemoryRouter>
            <AppShell>
              <WelcomePage />
            </AppShell>
          </MemoryRouter>
        </AuthProvider>
      </ThemeProvider>
    </QueryClientProvider>,
  )
}

function renderRoutes(initialEntries: string[]) {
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

describe('WelcomePage', () => {
  beforeEach(() => {
    window.localStorage.clear()
    delete document.documentElement.dataset.theme
    document.documentElement.classList.remove('dark')
    mockMatchMedia(false)
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(mockAdmin)
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('displays branding, tagline, loading state, and connected backend details', async () => {
    let resolveHealth!: (value: {
      status: string
      application: string
      version: string
    }) => void

    vi.spyOn(healthService, 'fetchHealthStatus').mockImplementation(
      () =>
        new Promise((resolve) => {
          resolveHealth = resolve
        }),
    )

    renderWelcomePage()

    expect(
      await screen.findByRole('heading', { level: 1, name: 'UptimeWatch' }),
    ).toBeInTheDocument()
    expect(screen.getByText('Know when your website goes down.')).toBeInTheDocument()
    expect(screen.getByRole('status')).toHaveTextContent(/checking backend api status/i)

    resolveHealth({
      status: 'ok',
      application: 'UptimeWatch',
      version: '1.0.0',
    })

    await waitFor(() => {
      expect(screen.getByText('Connected')).toBeInTheDocument()
    })

    expect(screen.getByText('ok')).toBeInTheDocument()
    expect(screen.getByText('1.0.0')).toBeInTheDocument()
  })

  it('displays an error state when the backend is unavailable and allows retrying', async () => {
    const user = userEvent.setup()
    const fetchSpy = vi
      .spyOn(healthService, 'fetchHealthStatus')
      .mockRejectedValueOnce(new Error('Unable to reach backend API'))
      .mockResolvedValueOnce({
        status: 'ok',
        application: 'UptimeWatch',
        version: '1.0.0',
      })

    renderWelcomePage()

    const alert = await screen.findByRole('alert')
    expect(alert).toHaveTextContent(/backend api is unavailable/i)
    expect(alert).toHaveTextContent(/unable to reach backend api/i)

    await user.click(screen.getByRole('button', { name: /retry connection/i }))

    await waitFor(() => {
      expect(screen.getByText('Connected')).toBeInTheDocument()
    })
    expect(fetchSpy).toHaveBeenCalledTimes(2)
  })

  it('toggles between light and dark themes and persists the selection', async () => {
    const user = userEvent.setup()
    vi.spyOn(healthService, 'fetchHealthStatus').mockResolvedValue({
      status: 'ok',
      application: 'UptimeWatch',
      version: '1.0.0',
    })

    const { unmount } = renderWelcomePage()

    await screen.findByRole('heading', { level: 1, name: 'UptimeWatch' })
    expect(document.documentElement.dataset.theme).toBe('light')

    const darkToggle = screen.getByRole('button', {
      name: /switch to dark mode/i,
    })
    await user.click(darkToggle)

    expect(document.documentElement.dataset.theme).toBe('dark')
    expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark')

    unmount()

    renderWelcomePage()
    await screen.findByRole('heading', { level: 1, name: 'UptimeWatch' })
    expect(document.documentElement.dataset.theme).toBe('dark')
    expect(
      screen.getByRole('button', { name: /switch to light mode/i }),
    ).toBeInTheDocument()
  })

  it('renders a 404 page for unknown routes', async () => {
    renderRoutes(['/unknown-route'])

    expect(
      await screen.findByRole('heading', { level: 1, name: /page not found/i }),
    ).toBeInTheDocument()
  })
})
