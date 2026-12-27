import { QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { AxiosError, AxiosHeaders } from 'axios'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider, ThemeProvider } from '../components/layout'
import { apiClient, createQueryClient } from '../lib'
import { AppRoutes } from '../routes'
import * as authService from '../services/authService'
import * as healthService from '../services/healthService'
import * as monitoringService from '../services/monitoringService'
import * as monitorService from '../services/monitorService'
import type { AdminUser } from '../types'

const mockAdmin: AdminUser = {
  id: 1,
  name: 'Site Admin',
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

function renderWithRouter(initialEntries: string[] = ['/login']) {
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

function createAxiosHttpError(status: number, data: Record<string, unknown>) {
  const headers = new AxiosHeaders()
  return new AxiosError(
    `Request failed with status code ${status}`,
    'ERR_BAD_REQUEST',
    { headers },
    undefined,
    {
      status,
      statusText: 'Error',
      headers,
      config: { headers },
      data,
    },
  )
}

describe('Administrator authentication flow', () => {
  beforeEach(() => {
    window.localStorage.clear()
    delete document.documentElement.dataset.theme
    document.documentElement.classList.remove('dark')
    mockMatchMedia(false)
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
    vi.spyOn(monitorService, 'fetchMonitors').mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 50,
        total: 0,
        from: null,
        to: null,
        total_monitors: 0,
        active_monitors: 0,
        paused_monitors: 0,
      },
    })
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('renders login page with email, password toggle, remember checkbox, and no registration link', async () => {
    const user = userEvent.setup()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(null)

    renderWithRouter(['/login'])

    expect(
      await screen.findByRole('heading', { level: 1, name: /sign in to uptimewatch/i }),
    ).toBeInTheDocument()

    const passwordInput = screen.getByLabelText(/^password$/i) as HTMLInputElement
    expect(passwordInput.type).toBe('password')

    await user.click(screen.getByRole('button', { name: /show password/i }))
    expect(passwordInput.type).toBe('text')

    await user.click(screen.getByRole('button', { name: /hide password/i }))
    expect(passwordInput.type).toBe('password')

    expect(screen.getByLabelText(/keep me signed in/i)).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: /register|sign up/i })).toBeNull()
  })

  it('validates required and malformed fields before submitting', async () => {
    const user = userEvent.setup()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(null)
    const loginSpy = vi.spyOn(authService, 'loginAdmin')

    renderWithRouter(['/login'])

    await screen.findByRole('heading', { level: 1, name: /sign in to uptimewatch/i })

    await user.click(screen.getByRole('button', { name: /^sign in$/i }))

    expect(screen.getByText('Email address is required.')).toBeInTheDocument()
    expect(screen.getByText('Password is required.')).toBeInTheDocument()
    expect(loginSpy).not.toHaveBeenCalled()

    await user.type(screen.getByLabelText(/email address/i), 'invalid-email')
    await user.type(screen.getByLabelText(/^password$/i), 'SecretPass123!')
    await user.click(screen.getByRole('button', { name: /^sign in$/i }))

    expect(screen.getByText('Enter a valid email address.')).toBeInTheDocument()
    expect(loginSpy).not.toHaveBeenCalled()
  })

  it('shows loading state while submitting and redirects to dashboard on success', async () => {
    const user = userEvent.setup()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(null)

    let resolveLogin!: (value: AdminUser) => void
    const loginSpy = vi.spyOn(authService, 'loginAdmin').mockImplementation(
      () =>
        new Promise<AdminUser>((resolve) => {
          resolveLogin = resolve
        }),
    )

    renderWithRouter(['/login'])

    await screen.findByRole('heading', { level: 1, name: /sign in to uptimewatch/i })

    await user.type(screen.getByLabelText(/email address/i), 'admin@example.com')
    await user.type(screen.getByLabelText(/^password$/i), 'StrongPass123!')
    await user.click(screen.getByLabelText(/keep me signed in/i))
    await user.click(screen.getByRole('button', { name: /^sign in$/i }))

    const loadingButton = screen.getByRole('button', { name: /signing in/i })
    expect(loadingButton).toBeDisabled()
    expect(loginSpy).toHaveBeenCalledWith({
      email: 'admin@example.com',
      password: 'StrongPass123!',
      remember: true,
    })

    resolveLogin(mockAdmin)

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Overview' }),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: /administrator profile menu/i }),
    ).toBeInTheDocument()
  })

  it('shows error feedback for incorrect credentials and server validation errors', async () => {
    const user = userEvent.setup()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(null)
    vi.spyOn(authService, 'loginAdmin')
      .mockRejectedValueOnce(
        createAxiosHttpError(401, { message: 'Invalid email or password.' }),
      )
      .mockRejectedValueOnce(
        createAxiosHttpError(422, {
          message: 'The given data was invalid.',
          errors: {
            email: ['The email field must be a valid email address.'],
          },
        }),
      )

    renderWithRouter(['/login'])

    await screen.findByRole('heading', { level: 1, name: /sign in to uptimewatch/i })

    await user.type(screen.getByLabelText(/email address/i), 'admin@example.com')
    await user.type(screen.getByLabelText(/^password$/i), 'WrongPassword')
    await user.click(screen.getByRole('button', { name: /^sign in$/i }))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Invalid email or password.',
    )

    await user.click(screen.getByRole('button', { name: /^sign in$/i }))

    expect(
      await screen.findByText('The email field must be a valid email address.'),
    ).toBeInTheDocument()
  })

  it('redirects unauthenticated users from protected dashboard routes to login', async () => {
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(null)

    renderWithRouter(['/dashboard'])

    expect(
      await screen.findByRole('heading', { level: 1, name: /sign in to uptimewatch/i }),
    ).toBeInTheDocument()
  })

  it('keeps authenticated sessions across refresh and redirects away from /login', async () => {
    const fetchUserSpy = vi
      .spyOn(authService, 'fetchCurrentUser')
      .mockResolvedValue(mockAdmin)

    const { unmount } = renderWithRouter(['/login'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Overview' }),
    ).toBeInTheDocument()
    expect(fetchUserSpy).toHaveBeenCalledTimes(1)

    unmount()

    renderWithRouter(['/dashboard'])
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Overview' }),
    ).toBeInTheDocument()
    expect(fetchUserSpy).toHaveBeenCalledTimes(2)
  })

  it('logs out the administrator from the profile menu and redirects to login', async () => {
    const user = userEvent.setup()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(mockAdmin)
    const logoutSpy = vi.spyOn(authService, 'logoutAdmin').mockResolvedValue(undefined)

    renderWithRouter(['/dashboard'])

    await screen.findByRole('heading', { level: 1, name: 'Overview' })

    await user.click(screen.getByRole('button', { name: /administrator profile menu/i }))
    await user.click(screen.getByRole('menuitem', { name: /sign out/i }))

    await waitFor(() => {
      expect(logoutSpy).toHaveBeenCalledTimes(1)
    })

    expect(
      await screen.findByRole('heading', { level: 1, name: /sign in to uptimewatch/i }),
    ).toBeInTheDocument()
  })

  it('handles expired sessions gracefully by redirecting to login with a notice', async () => {
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(mockAdmin)
    const adapterSpy = vi
      .spyOn(apiClient.defaults, 'adapter', 'get')
      .mockReturnValue(async () => {
        throw createAxiosHttpError(401, { message: 'Unauthenticated.' })
      })

    renderWithRouter(['/dashboard'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Overview' }),
    ).toBeInTheDocument()

    await apiClient.get('/protected-check').catch(() => undefined)

    expect(
      await screen.findByRole('heading', { level: 1, name: /sign in to uptimewatch/i }),
    ).toBeInTheDocument()
    expect(screen.getByRole('status')).toHaveTextContent(
      /your session has expired\. please sign in again\./i,
    )

    adapterSpy.mockRestore()
  })
})
