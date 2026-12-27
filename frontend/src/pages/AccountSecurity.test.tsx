import { QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider, ThemeProvider } from '../components/layout'
import { createQueryClient } from '../lib'
import { AppRoutes } from '../routes'
import * as authService from '../services/authService'
import * as healthService from '../services/healthService'
import * as monitoringService from '../services/monitoringService'
import * as securityService from '../services/securityService'
import type { AdminUser } from '../types'

const mockAdmin: AdminUser = {
  id: 1,
  name: 'Site Admin',
  email: 'admin@example.com',
  created_at: '2026-12-27T09:00:00.000000Z',
}

function renderApp(initialEntries: string[]) {
  const client = createQueryClient()
  return render(
    <QueryClientProvider client={client}>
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

describe('Stage 11 MFA Login & Account Security Settings', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    Object.defineProperty(window, 'matchMedia', {
      writable: true,
      value: vi.fn().mockImplementation((query: string) => ({
        matches: false,
        media: query,
        onchange: null,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
        addListener: vi.fn(),
        removeListener: vi.fn(),
        dispatchEvent: vi.fn(),
      })),
    })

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
    vi.spyOn(securityService, 'fetchMfaStatus').mockResolvedValue({
      data: {
        enabled: false,
        confirmed_at: null,
        has_pending_setup: false,
        remaining_recovery_codes: 0,
      },
    })
    vi.spyOn(securityService, 'fetchActiveSessions').mockResolvedValue({
      data: [
        {
          id: 'sess-current',
          is_current: true,
          ip_address: '127.0.0.1',
          browser: 'Chrome',
          platform: 'macOS',
          device_label: 'Chrome on macOS',
          last_activity_at: '2026-12-27T14:00:00.000Z',
        },
        {
          id: 'sess-other',
          is_current: false,
          ip_address: '203.0.113.42',
          browser: 'Firefox',
          platform: 'Linux',
          device_label: 'Firefox on Linux',
          last_activity_at: '2026-12-27T13:45:00.000Z',
        },
      ],
    })
    vi.spyOn(securityService, 'fetchAuthActivity').mockResolvedValue({
      data: [
        {
          id: 1,
          event_type: 'login_succeeded',
          event_label: 'Signed in',
          ip_address: '127.0.0.1',
          browser: 'Chrome',
          platform: 'macOS',
          device_label: 'Chrome on macOS',
          metadata: { mfa_used: true },
          created_at: '2026-12-27T14:00:00.000Z',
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
    })
    vi.spyOn(securityService, 'fetchSecurityNotifications').mockResolvedValue({
      data: {
        security_notify_new_device: true,
        security_notify_failed_logins: true,
        security_notify_mfa_changes: true,
        security_notify_password_changed: true,
        email_channel_active: true,
        telegram_channel_active: false,
      },
    })
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('transitions from password login to MFA challenge, validates codes, supports recovery toggle, and completes sign-in', async () => {
    const user = userEvent.setup()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(null)
    vi.spyOn(authService, 'loginAdmin').mockResolvedValue({
      mfaRequired: true,
      challengeToken: 'mfac_' + 'a'.repeat(64),
      expiresInSeconds: 300,
    })
    const verifySpy = vi
      .spyOn(securityService, 'verifyMfaChallenge')
      .mockRejectedValueOnce(new Error('Invalid or expired authenticator code.'))
      .mockResolvedValueOnce({
        message: 'Authenticated successfully.',
        user: mockAdmin,
      })

    renderApp(['/login'])

    await user.type(await screen.findByLabelText(/email address/i), 'admin@example.com')
    await user.type(screen.getByLabelText(/^password$/i), 'SecretPass!2026')
    await user.click(screen.getByRole('button', { name: /^sign in$/i }))

    expect(
      await screen.findByRole('heading', { name: /two-factor verification/i }),
    ).toBeInTheDocument()

    // Toggle to recovery code alternative and back
    await user.click(screen.getByRole('button', { name: /use a recovery code/i }))
    expect(screen.getByLabelText(/single-use recovery code/i)).toBeInTheDocument()
    await user.click(
      screen.getByRole('button', { name: /use 6-digit authenticator code instead/i }),
    )

    // Invalid TOTP shows feedback
    const codeInput = screen.getByLabelText(/6-digit verification code/i)
    await user.type(codeInput, '000000')
    await user.click(screen.getByRole('button', { name: /verify & sign in/i }))
    expect(
      await screen.findByText(/invalid or expired authenticator code/i),
    ).toBeInTheDocument()

    // Valid TOTP completes login -> dashboard
    await user.clear(codeInput)
    await user.type(codeInput, '123456')
    await user.click(screen.getByRole('button', { name: /verify & sign in/i }))

    await waitFor(() => {
      expect(verifySpy).toHaveBeenCalledTimes(2)
    })
    expect(
      await screen.findByRole('heading', { level: 1, name: /^overview$/i }),
    ).toBeInTheDocument()
  })

  it('enrolls MFA in Settings, displays QR code and one-time recovery codes with save confirmation guard', async () => {
    const user = userEvent.setup()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(mockAdmin)
    vi.spyOn(securityService, 'startMfaSetup').mockResolvedValue({
      message: 'Authenticator setup initialized.',
      data: {
        issuer: 'UptimeWatch',
        account_name: 'admin@example.com',
        manual_key: 'JBSW Y3DP EHPK 3PXP JBSW Y3DP EHPK 3PXP',
        qr_svg_data_uri: 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=',
      },
    })
    vi.spyOn(securityService, 'confirmMfaSetup').mockResolvedValue({
      message: 'Multi-factor authentication is now active.',
      data: {
        enabled: true,
        confirmed_at: '2026-12-27T14:10:00.000Z',
        remaining_recovery_codes: 10,
        recovery_codes: [
          'ABCDE-12345',
          'FGHIJ-67890',
          'KLMNO-23456',
          'PQRST-34567',
          'UVWXY-45678',
          'ZABCD-56789',
          'EFGHI-67892',
          'JKLMN-78923',
          'PQRST-89234',
          'VWXYZ-92345',
        ],
      },
    })

    renderApp(['/settings'])

    expect(
      await screen.findByText(/multi-factor authentication \(totp\)/i),
    ).toBeInTheDocument()

    await user.click(await screen.findByRole('button', { name: /set up authenticator/i }))

    expect(
      await screen.findByAltText(/scan this qr code with your authenticator app/i),
    ).toBeInTheDocument()
    expect(screen.getByText(/JBSW Y3DP EHPK 3PXP/i)).toBeInTheDocument()

    await user.type(screen.getByLabelText(/enter 6-digit code to verify/i), '654321')
    await user.click(screen.getByRole('button', { name: /verify & activate mfa/i }))

    expect(await screen.findByText('ABCDE-12345')).toBeInTheDocument()
    const doneBtn = screen.getByRole('button', { name: /^done$/i })
    expect(doneBtn).toBeDisabled()

    await user.click(
      screen.getByLabelText(/i have stored these recovery codes in a secure location/i),
    )
    expect(doneBtn).toBeEnabled()
    await user.click(doneBtn)

    await waitFor(() => {
      expect(screen.queryByText('ABCDE-12345')).not.toBeInTheDocument()
    })
  })

  it('renders active sessions, revokes another session, updates password, and displays login activity', async () => {
    const user = userEvent.setup()
    vi.spyOn(authService, 'fetchCurrentUser').mockResolvedValue(mockAdmin)
    const revokeSpy = vi
      .spyOn(securityService, 'revokeSession')
      .mockResolvedValue({ message: 'Session revoked successfully.' })
    const passwordSpy = vi
      .spyOn(securityService, 'changeAdminPassword')
      .mockResolvedValue({
        message:
          'Password updated successfully. Other active sessions have been signed out.',
        revoked_other_sessions: 1,
      })
    const notifSpy = vi
      .spyOn(securityService, 'updateSecurityNotifications')
      .mockResolvedValue({
        message: 'Security notification preferences saved.',
        data: {
          security_notify_new_device: false,
          security_notify_failed_logins: true,
          security_notify_mfa_changes: true,
          security_notify_password_changed: true,
          email_channel_active: true,
          telegram_channel_active: false,
        },
      })

    renderApp(['/settings'])

    expect(await screen.findByText('Current Session')).toBeInTheDocument()
    expect(screen.getByText('Firefox on Linux')).toBeInTheDocument()
    expect(screen.getByText('Signed in')).toBeInTheDocument()

    await user.click(
      screen.getByRole('button', { name: /revoke session firefox on linux/i }),
    )
    await waitFor(() => {
      expect(revokeSpy).toHaveBeenCalledWith('sess-other')
    })

    // Password change
    await user.type(screen.getByLabelText(/^current password$/i), 'OldPassword!2026')
    await user.type(screen.getByLabelText(/^new password$/i), 'NewUltraStrongPass#2027')
    await user.type(
      screen.getByLabelText(/^confirm new password$/i),
      'NewUltraStrongPass#2027',
    )
    await user.click(screen.getByRole('button', { name: /update password/i }))
    await waitFor(() => {
      expect(passwordSpy).toHaveBeenCalledTimes(1)
    })

    // Save security notifications
    await user.click(
      screen.getByRole('button', { name: /save security alert preferences/i }),
    )
    await waitFor(() => {
      expect(notifSpy).toHaveBeenCalledTimes(1)
    })
  })
})
