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
import * as notificationService from '../services/notificationService'
import type {
  AdminUser,
  NotificationLogListResponse,
  NotificationLogRecord,
  NotificationSettings,
  NotificationSettingsResponse,
} from '../types'

const mockAdmin: AdminUser = {
  id: 1,
  name: 'Alex Admin',
  email: 'admin@example.com',
  created_at: '2026-12-27T09:00:00.000000Z',
}

function createSettings(
  overrides: Partial<NotificationSettings> = {},
): NotificationSettings {
  return {
    email_enabled: true,
    email_recipient: 'alerts@example.com',
    email_notify_down: true,
    email_notify_recovered: true,
    telegram_enabled: false,
    telegram_chat_id: '123456789',
    telegram_notify_down: true,
    telegram_notify_recovered: true,
    notify_on_down: true,
    notify_on_recovery: true,
    max_retry_attempts: 3,
    retry_backoff_seconds: 30,
    updated_at: '2026-12-27T11:30:00.000000Z',
    server_config: {
      mail_mailer: 'smtp',
      mail_from_address: 'alerts@uptimewatch.local',
      mail_from_name: 'UptimeWatch',
      smtp_configured: true,
      telegram_bot_configured: true,
      telegram_default_chat_id: '123456789',
    },
    ...overrides,
  }
}

function createLog(
  overrides: Partial<NotificationLogRecord> = {},
): NotificationLogRecord {
  return {
    id: 101,
    monitor_id: 5,
    incident_id: 12,
    monitor: {
      id: 5,
      name: 'Production Website',
      url: 'https://example.com',
    },
    channel: 'email',
    event_type: 'monitor_down',
    recipient: 'alerts@example.com',
    subject: '[DOWN] Production Website is down — UptimeWatch',
    message: 'Production Website went down after 2 consecutive failures.',
    status: 'sent',
    provider_response: 'Delivered via smtp',
    error_message: null,
    attempts: 1,
    sent_at: '2026-12-27T11:32:00.000000Z',
    created_at: '2026-12-27T11:31:58.000000Z',
    updated_at: '2026-12-27T11:32:00.000000Z',
    ...overrides,
  }
}

function createLogsResponse(
  logs: NotificationLogRecord[],
  metaOverrides: Partial<NotificationLogListResponse['meta']> = {},
): NotificationLogListResponse {
  return {
    data: logs,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 15,
      total: logs.length,
      from: logs.length > 0 ? 1 : null,
      to: logs.length > 0 ? logs.length : null,
      sent_count: logs.filter((l) => l.status === 'sent').length,
      failed_count: logs.filter((l) => l.status === 'failed').length,
      pending_count: logs.filter((l) => l.status === 'pending').length,
      ...metaOverrides,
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

function renderApp(initialEntries: string[] = ['/notifications']) {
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

describe('Stage 6 Notifications UI & Dashboard Integration', () => {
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
    vi.spyOn(notificationService, 'fetchNotificationSettings').mockResolvedValue({
      data: createSettings(),
    })
    vi.spyOn(notificationService, 'fetchNotificationLogs').mockResolvedValue(
      createLogsResponse([
        createLog(),
        createLog({
          id: 102,
          channel: 'telegram',
          event_type: 'monitor_recovered',
          recipient: '123456789',
          status: 'failed',
          attempts: 2,
          provider_response: null,
          error_message:
            'Telegram API error (403): Forbidden: bot was blocked by the user',
          sent_at: null,
        }),
      ]),
    )
  })

  afterEach(() => {
    cleanup()
    vi.restoreAllMocks()
  })

  it('loads settings, renders delivery logs, and never asks for or exposes server secrets', async () => {
    renderApp(['/notifications'])

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Notifications' }),
    ).toBeInTheDocument()

    expect(await screen.findByDisplayValue('alerts@example.com')).toBeInTheDocument()
    expect(screen.getByDisplayValue('123456789')).toBeInTheDocument()
    expect(screen.getByText('SMTP configured on server')).toBeInTheDocument()
    expect(screen.getByText('Bot token configured on server')).toBeInTheDocument()

    // Ensure no secret inputs (password or bot token input) exist in the DOM
    expect(document.querySelector('input[type="password"]')).toBeNull()
    expect(screen.queryByLabelText(/bot token/i)).toBeNull()
    expect(screen.queryByLabelText(/smtp password/i)).toBeNull()

    // Delivery logs visible (table + mobile cards both render in jsdom)
    expect(screen.getAllByText('Production Website').length).toBeGreaterThanOrEqual(1)
    expect(screen.getAllByText('Down Alert').length).toBeGreaterThanOrEqual(1)
    expect(screen.getAllByText('Recovery').length).toBeGreaterThanOrEqual(1)
    expect(
      screen.getAllByText(/bot was blocked by the user/i).length,
    ).toBeGreaterThanOrEqual(1)
  })

  it('updates notification settings and requires confirmation before disabling an active channel', async () => {
    const user = userEvent.setup()
    const updateSpy = vi
      .spyOn(notificationService, 'updateNotificationSettings')
      .mockResolvedValue({
        message: 'Notification settings updated successfully.',
        data: createSettings({ email_enabled: false }),
      })

    renderApp(['/notifications'])
    await screen.findByDisplayValue('alerts@example.com')

    // Disable active email channel and click Save -> must open confirmation dialog
    await user.click(screen.getByLabelText('Enable email notifications'))
    await user.click(screen.getByRole('button', { name: /save notification settings/i }))

    const dialog = await screen.findByRole('dialog', {
      name: /disable notification channel/i,
    })
    expect(dialog).toBeInTheDocument()
    expect(updateSpy).not.toHaveBeenCalled()

    await user.click(within(dialog).getByRole('button', { name: /disable & save/i }))

    await waitFor(() => {
      expect(updateSpy).toHaveBeenCalledWith(
        expect.objectContaining({
          email_enabled: false,
          email_recipient: 'alerts@example.com',
        }),
      )
    })

    expect(
      await screen.findByText('Notification settings updated successfully.'),
    ).toBeInTheDocument()
  })

  it('triggers test email and test telegram actions and disables Telegram test when token is unset', async () => {
    const user = userEvent.setup()
    const emailTestSpy = vi
      .spyOn(notificationService, 'sendTestEmail')
      .mockResolvedValue({
        message: 'Test email notification queued for delivery.',
        data: createLog({ id: 201, event_type: 'test', status: 'pending', attempts: 0 }),
      })
    const telegramTestSpy = vi
      .spyOn(notificationService, 'sendTestTelegram')
      .mockResolvedValue({
        message: 'Test Telegram notification queued for delivery.',
        data: createLog({
          id: 202,
          channel: 'telegram',
          event_type: 'test',
          recipient: '123456789',
          status: 'pending',
          attempts: 0,
        }),
      })

    const { unmount } = renderApp(['/notifications'])
    await screen.findByDisplayValue('alerts@example.com')

    await user.click(screen.getByRole('button', { name: /send test email/i }))
    await waitFor(() => {
      expect(emailTestSpy).toHaveBeenCalledWith('alerts@example.com')
    })
    expect(
      await screen.findByText('Test email notification queued for delivery.'),
    ).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /send test telegram/i }))
    await waitFor(() => {
      expect(telegramTestSpy).toHaveBeenCalledWith('123456789')
    })
    expect(
      await screen.findByText('Test Telegram notification queued for delivery.'),
    ).toBeInTheDocument()

    unmount()

    // Now simulate TELEGRAM_BOT_TOKEN not configured on server
    vi.spyOn(notificationService, 'fetchNotificationSettings').mockResolvedValue({
      data: createSettings({
        server_config: {
          mail_mailer: 'log',
          mail_from_address: 'hello@example.com',
          mail_from_name: 'UptimeWatch',
          smtp_configured: false,
          telegram_bot_configured: false,
          telegram_default_chat_id: null,
        },
      }),
    })

    renderApp(['/notifications'])
    await screen.findByText('Bot token not set in backend/.env')
    expect(screen.getByRole('button', { name: /send test telegram/i })).toBeDisabled()
  })

  it('filters and paginates notification delivery logs', async () => {
    const user = userEvent.setup()
    const logsSpy = vi
      .spyOn(notificationService, 'fetchNotificationLogs')
      .mockResolvedValue(
        createLogsResponse([createLog()], {
          current_page: 1,
          last_page: 2,
          total: 20,
          from: 1,
          to: 15,
        }),
      )

    renderApp(['/notifications'])
    await screen.findByDisplayValue('alerts@example.com')

    await user.selectOptions(screen.getByLabelText('Filter logs by channel'), 'telegram')
    await waitFor(() => {
      expect(logsSpy).toHaveBeenCalledWith(
        expect.objectContaining({ channel: 'telegram', page: 1 }),
        expect.anything(),
      )
    })

    await user.selectOptions(screen.getByLabelText('Filter logs by status'), 'failed')
    await waitFor(() => {
      expect(logsSpy).toHaveBeenCalledWith(
        expect.objectContaining({ status: 'failed', page: 1 }),
        expect.anything(),
      )
    })

    await user.selectOptions(screen.getByLabelText('Filter logs by event'), 'test')
    await waitFor(() => {
      expect(logsSpy).toHaveBeenCalledWith(
        expect.objectContaining({ eventType: 'test', page: 1 }),
        expect.anything(),
      )
    })

    await user.click(screen.getByRole('button', { name: /next/i }))
    await waitFor(() => {
      expect(logsSpy).toHaveBeenCalledWith(
        expect.objectContaining({ page: 2 }),
        expect.anything(),
      )
    })
  })

  it('shows loading skeletons, empty state, and error recovery retry', async () => {
    const user = userEvent.setup()
    let rejectSettings!: (reason?: unknown) => void
    const settingsSpy = vi
      .spyOn(notificationService, 'fetchNotificationSettings')
      .mockImplementationOnce(
        () =>
          new Promise<NotificationSettingsResponse>((_resolve, reject) => {
            rejectSettings = reject
          }),
      )
      .mockResolvedValueOnce({ data: createSettings() })

    vi.spyOn(notificationService, 'fetchNotificationLogs').mockResolvedValue(
      createLogsResponse([]),
    )

    renderApp(['/notifications'])
    await screen.findByRole('heading', { level: 1, name: 'Notifications' })

    rejectSettings(new Error('Notification service unreachable'))

    expect(
      await screen.findByText(/unable to load notification settings/i),
    ).toBeInTheDocument()
    expect(screen.getByText(/notification service unreachable/i)).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /retry/i }))
    await waitFor(() => {
      expect(settingsSpy).toHaveBeenCalledTimes(2)
    })

    expect(await screen.findByDisplayValue('alerts@example.com')).toBeInTheDocument()
    expect(screen.getByText('No notification logs found')).toBeInTheDocument()
  })

  it('supports dark/light theme switching on Notifications and renders real notification metrics on Dashboard', async () => {
    const user = userEvent.setup()
    vi.spyOn(monitoringService, 'fetchDashboardOverview').mockResolvedValue({
      endpointStatus: 'connected',
      data: {
        ...monitoringService.createEmptyDashboardOverview('24h'),
        notifications: {
          emailEnabled: true,
          telegramEnabled: true,
          sentCount: 7,
          failedCount: 2,
          pendingCount: 0,
        },
      },
    })

    const { unmount } = renderApp(['/notifications'])
    await screen.findByRole('heading', { level: 1, name: 'Notifications' })

    await user.click(screen.getByRole('button', { name: /switch to dark mode/i }))
    expect(document.documentElement.dataset.theme).toBe('dark')
    expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark')
    unmount()

    renderApp(['/dashboard'])
    expect(await screen.findByText('Email & Telegram active')).toBeInTheDocument()
    expect(screen.getByText('7 sent')).toBeInTheDocument()
    expect(screen.getByText('2 failed')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /manage alerts/i })).toHaveAttribute(
      'href',
      '/notifications',
    )
  })
})
