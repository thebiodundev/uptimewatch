import { AlertCircle, CheckCircle2, Mail, Save, Send, Shield, X } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import { NotificationLogsSection, TelegramSetupGuide } from '../components/notifications'
import {
  Badge,
  Button,
  Card,
  ConfirmDialog,
  ErrorState,
  Skeleton,
  Spinner,
} from '../components/ui'
import {
  useNotificationSettings,
  useSendTestEmail,
  useSendTestTelegram,
  useUpdateNotificationSettings,
} from '../hooks'
import type { UpdateNotificationSettingsPayload, ValidationErrors } from '../types'
import { cn, extractValidationErrors, formatApiError } from '../utils'

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const CHAT_ID_PATTERN = /^-?\d{5,20}$/

interface FeedbackBanner {
  tone: 'ok' | 'error'
  message: string
}

export function NotificationsPage() {
  const {
    data: settingsResponse,
    isPending,
    isFetching,
    isError,
    error,
    refetch,
  } = useNotificationSettings()

  const updateMutation = useUpdateNotificationSettings()
  const testEmailMutation = useSendTestEmail()
  const testTelegramMutation = useSendTestTelegram()

  const settings = settingsResponse?.data

  const [emailEnabled, setEmailEnabled] = useState(false)
  const [emailRecipient, setEmailRecipient] = useState('')
  const [emailNotifyDown, setEmailNotifyDown] = useState(true)
  const [emailNotifyRecovered, setEmailNotifyRecovered] = useState(true)

  const [telegramEnabled, setTelegramEnabled] = useState(false)
  const [telegramChatId, setTelegramChatId] = useState('')
  const [telegramNotifyDown, setTelegramNotifyDown] = useState(true)
  const [telegramNotifyRecovered, setTelegramNotifyRecovered] = useState(true)

  const [maxRetryAttempts, setMaxRetryAttempts] = useState('3')
  const [retryBackoffSeconds, setRetryBackoffSeconds] = useState('30')

  const [fieldErrors, setFieldErrors] = useState<ValidationErrors>({})
  const [feedback, setFeedback] = useState<FeedbackBanner | null>(null)
  const [pendingDisablePayload, setPendingDisablePayload] =
    useState<UpdateNotificationSettingsPayload | null>(null)
  const [emailTestCooldown, setEmailTestCooldown] = useState(false)
  const [telegramTestCooldown, setTelegramTestCooldown] = useState(false)

  useEffect(() => {
    if (!settings) {
      return
    }

    setEmailEnabled(settings.email_enabled)
    setEmailRecipient(settings.email_recipient ?? '')
    setEmailNotifyDown(settings.email_notify_down)
    setEmailNotifyRecovered(settings.email_notify_recovered)
    setTelegramEnabled(settings.telegram_enabled)
    setTelegramChatId(
      settings.telegram_chat_id ?? settings.server_config.telegram_default_chat_id ?? '',
    )
    setTelegramNotifyDown(settings.telegram_notify_down)
    setTelegramNotifyRecovered(settings.telegram_notify_recovered)
    setMaxRetryAttempts(String(settings.max_retry_attempts))
    setRetryBackoffSeconds(String(settings.retry_backoff_seconds))
  }, [settings])

  function buildValidatedPayload(): UpdateNotificationSettingsPayload | null {
    const errors: ValidationErrors = {}
    const trimmedEmail = emailRecipient.trim()
    const trimmedChatId = telegramChatId.trim()

    if (emailEnabled && trimmedEmail.length === 0) {
      errors.email_recipient = [
        'An email recipient is required when email notifications are enabled.',
      ]
    } else if (trimmedEmail.length > 0 && !EMAIL_PATTERN.test(trimmedEmail)) {
      errors.email_recipient = ['Enter a valid email recipient address.']
    }

    if (telegramEnabled && trimmedChatId.length === 0) {
      errors.telegram_chat_id = [
        'A Telegram chat ID is required when Telegram notifications are enabled.',
      ]
    } else if (trimmedChatId.length > 0 && !CHAT_ID_PATTERN.test(trimmedChatId)) {
      errors.telegram_chat_id = [
        'Enter a valid numeric Telegram chat ID (e.g. 123456789 or -1001234567890).',
      ]
    }

    const retries = Number(maxRetryAttempts)
    if (!Number.isInteger(retries) || retries < 1 || retries > 5) {
      errors.max_retry_attempts = ['Max retry attempts must be between 1 and 5.']
    }

    const backoff = Number(retryBackoffSeconds)
    if (!Number.isInteger(backoff) || backoff < 10 || backoff > 600) {
      errors.retry_backoff_seconds = ['Retry backoff must be between 10 and 600 seconds.']
    }

    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors)
      return null
    }

    setFieldErrors({})

    return {
      email_enabled: emailEnabled,
      email_recipient: trimmedEmail.length > 0 ? trimmedEmail : null,
      email_notify_down: emailNotifyDown,
      email_notify_recovered: emailNotifyRecovered,
      telegram_enabled: telegramEnabled,
      telegram_chat_id: trimmedChatId.length > 0 ? trimmedChatId : null,
      telegram_notify_down: telegramNotifyDown,
      telegram_notify_recovered: telegramNotifyRecovered,
      max_retry_attempts: retries,
      retry_backoff_seconds: backoff,
    }
  }

  async function persistSettings(payload: UpdateNotificationSettingsPayload) {
    try {
      const response = await updateMutation.mutateAsync(payload)
      setPendingDisablePayload(null)
      setFeedback({
        tone: 'ok',
        message: response.message || 'Notification settings saved successfully.',
      })
    } catch (mutationError: unknown) {
      setPendingDisablePayload(null)
      const serverErrors = extractValidationErrors(mutationError)
      if (Object.keys(serverErrors).length > 0) {
        setFieldErrors(serverErrors)
      } else {
        setFeedback({
          tone: 'error',
          message: formatApiError(mutationError),
        })
      }
    }
  }

  function handleFormSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setFeedback(null)

    const payload = buildValidatedPayload()
    if (!payload) {
      return
    }

    const isDisablingEmail = Boolean(settings?.email_enabled) && !payload.email_enabled
    const isDisablingTelegram =
      Boolean(settings?.telegram_enabled) && !payload.telegram_enabled

    if (isDisablingEmail || isDisablingTelegram) {
      setPendingDisablePayload(payload)
      return
    }

    void persistSettings(payload)
  }

  async function handleSendTestEmail() {
    setFeedback(null)
    const recipient = emailRecipient.trim()
    if (!recipient || !EMAIL_PATTERN.test(recipient)) {
      setFieldErrors((prev) => ({
        ...prev,
        email_recipient: ['Enter a valid email recipient before sending a test email.'],
      }))
      return
    }

    try {
      const response = await testEmailMutation.mutateAsync(recipient)
      setFeedback({
        tone: 'ok',
        message: response.message,
      })
      setEmailTestCooldown(true)
      window.setTimeout(() => setEmailTestCooldown(false), 5000)
    } catch (mutationError: unknown) {
      setFeedback({
        tone: 'error',
        message: formatApiError(mutationError),
      })
    }
  }

  async function handleSendTestTelegram() {
    setFeedback(null)
    const chatId = telegramChatId.trim()
    if (!chatId || !CHAT_ID_PATTERN.test(chatId)) {
      setFieldErrors((prev) => ({
        ...prev,
        telegram_chat_id: [
          'Enter a valid numeric Telegram chat ID before sending a test message.',
        ],
      }))
      return
    }

    try {
      const response = await testTelegramMutation.mutateAsync(chatId)
      setFeedback({
        tone: 'ok',
        message: response.message,
      })
      setTelegramTestCooldown(true)
      window.setTimeout(() => setTelegramTestCooldown(false), 5000)
    } catch (mutationError: unknown) {
      setFeedback({
        tone: 'error',
        message: formatApiError(mutationError),
      })
    }
  }

  const serverConfig = settings?.server_config
  const disabledChannelsList: string[] = []
  if (
    pendingDisablePayload &&
    settings?.email_enabled &&
    !pendingDisablePayload.email_enabled
  ) {
    disabledChannelsList.push('Email')
  }
  if (
    pendingDisablePayload &&
    settings?.telegram_enabled &&
    !pendingDisablePayload.telegram_enabled
  ) {
    disabledChannelsList.push('Telegram')
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold tracking-tight text-text-primary">
          Notifications
        </h1>
        <p className="mt-1 text-sm text-text-secondary">
          Configure queued Email and Telegram downtime and recovery alerts for your
          administrator account.
        </p>
      </div>

      {feedback && (
        <div
          role={feedback.tone === 'error' ? 'alert' : 'status'}
          className={cn(
            'flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
            feedback.tone === 'ok'
              ? 'border-status-ok-border bg-status-ok-bg text-status-ok'
              : 'border-status-error-border bg-status-error-bg text-status-error',
          )}
        >
          <div className="flex items-start gap-2.5">
            {feedback.tone === 'ok' ? (
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            ) : (
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            )}
            <span>{feedback.message}</span>
          </div>
          <button
            type="button"
            onClick={() => setFeedback(null)}
            aria-label="Dismiss notification message"
            className="shrink-0 cursor-pointer rounded-md p-0.5 opacity-75 hover:opacity-100"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
      )}

      {isError ? (
        <ErrorState
          title="Unable to load notification settings"
          message={formatApiError(error)}
          onRetry={() => void refetch()}
          isRetrying={isFetching}
        />
      ) : isPending ? (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          <Card className="space-y-4 p-5">
            <Skeleton className="h-6 w-44" />
            <Skeleton className="h-10 w-full rounded-xl" />
            <Skeleton className="h-10 w-36 rounded-lg" />
          </Card>
          <Card className="space-y-4 p-5">
            <Skeleton className="h-6 w-44" />
            <Skeleton className="h-10 w-full rounded-xl" />
            <Skeleton className="h-10 w-36 rounded-lg" />
          </Card>
        </div>
      ) : (
        <form onSubmit={handleFormSubmit} noValidate className="space-y-4">
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {/* Email Channel Card */}
            <Card className="flex flex-col justify-between gap-5 p-5">
              <div className="space-y-4">
                <div className="flex items-start justify-between gap-3">
                  <div className="flex items-center gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
                      <Mail className="h-4 w-4" aria-hidden="true" />
                    </div>
                    <div>
                      <h2 className="text-sm font-semibold text-text-primary">
                        Email Notifications
                      </h2>
                      <p className="text-xs text-text-muted">
                        Mailer: <code>{serverConfig?.mail_mailer ?? 'log'}</code>
                      </p>
                    </div>
                  </div>

                  <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-text-primary">
                    <input
                      type="checkbox"
                      checked={emailEnabled}
                      onChange={(event) => setEmailEnabled(event.target.checked)}
                      aria-label="Enable email notifications"
                      className="h-4 w-4 cursor-pointer rounded border-border accent-accent"
                    />
                    <span>{emailEnabled ? 'Enabled' : 'Disabled'}</span>
                  </label>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                  <Badge tone={serverConfig?.smtp_configured ? 'ok' : 'pending'} showDot>
                    {serverConfig?.smtp_configured
                      ? 'SMTP configured on server'
                      : `Using "${serverConfig?.mail_mailer ?? 'log'}" mail driver`}
                  </Badge>
                </div>

                <div>
                  <label
                    htmlFor="email-recipient"
                    className="mb-1.5 block text-xs font-medium text-text-primary"
                  >
                    Administrator recipient email
                  </label>
                  <input
                    id="email-recipient"
                    name="email_recipient"
                    type="email"
                    value={emailRecipient}
                    onChange={(event) => {
                      setEmailRecipient(event.target.value)
                      if (fieldErrors.email_recipient) {
                        setFieldErrors((prev) => ({ ...prev, email_recipient: [] }))
                      }
                    }}
                    placeholder="admin@example.com"
                    aria-invalid={Boolean(fieldErrors.email_recipient?.[0])}
                    className={cn(
                      'h-10 w-full rounded-xl border bg-bg-subtle px-3.5 text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface',
                      fieldErrors.email_recipient?.[0]
                        ? 'border-status-error'
                        : 'border-border',
                    )}
                  />
                  {fieldErrors.email_recipient?.[0] ? (
                    <p className="mt-1 text-xs text-status-error">
                      {fieldErrors.email_recipient[0]}
                    </p>
                  ) : (
                    <p className="mt-1 text-xs text-text-muted">
                      SMTP credentials remain strictly in <code>backend/.env</code> and
                      are never exposed here.
                    </p>
                  )}
                </div>

                <div className="space-y-2 border-t border-border pt-3.5">
                  <label className="flex cursor-pointer items-center gap-2.5 text-xs text-text-primary">
                    <input
                      type="checkbox"
                      checked={emailNotifyDown}
                      onChange={(event) => setEmailNotifyDown(event.target.checked)}
                      className="h-4 w-4 cursor-pointer rounded border-border accent-accent"
                    />
                    <span>Send email when a website goes DOWN</span>
                  </label>
                  <label className="flex cursor-pointer items-center gap-2.5 text-xs text-text-primary">
                    <input
                      type="checkbox"
                      checked={emailNotifyRecovered}
                      onChange={(event) => setEmailNotifyRecovered(event.target.checked)}
                      className="h-4 w-4 cursor-pointer rounded border-border accent-accent"
                    />
                    <span>Send email when a website RECOVERS</span>
                  </label>
                </div>
              </div>

              <div className="flex items-center justify-between border-t border-border pt-4">
                <span className="text-xs text-text-muted">
                  From: {serverConfig?.mail_from_address || 'Configured in .env'}
                </span>
                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => void handleSendTestEmail()}
                  disabled={testEmailMutation.isPending || emailTestCooldown}
                >
                  {testEmailMutation.isPending ? (
                    <Spinner className="h-3.5 w-3.5" />
                  ) : (
                    <Mail className="h-3.5 w-3.5" aria-hidden="true" />
                  )}
                  <span>
                    {testEmailMutation.isPending
                      ? 'Queuing…'
                      : emailTestCooldown
                        ? 'Test queued'
                        : 'Send Test Email'}
                  </span>
                </Button>
              </div>
            </Card>

            {/* Telegram Channel Card */}
            <Card className="flex flex-col justify-between gap-5 p-5">
              <div className="space-y-4">
                <div className="flex items-start justify-between gap-3">
                  <div className="flex items-center gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
                      <Send className="h-4 w-4" aria-hidden="true" />
                    </div>
                    <div>
                      <h2 className="text-sm font-semibold text-text-primary">
                        Telegram Bot Alerts
                      </h2>
                      <p className="text-xs text-text-muted">
                        Instant outage &amp; recovery alerts via Telegram API
                      </p>
                    </div>
                  </div>

                  <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-text-primary">
                    <input
                      type="checkbox"
                      checked={telegramEnabled}
                      onChange={(event) => setTelegramEnabled(event.target.checked)}
                      aria-label="Enable Telegram notifications"
                      className="h-4 w-4 cursor-pointer rounded border-border accent-accent"
                    />
                    <span>{telegramEnabled ? 'Enabled' : 'Disabled'}</span>
                  </label>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                  <Badge
                    tone={serverConfig?.telegram_bot_configured ? 'ok' : 'neutral'}
                    showDot
                  >
                    {serverConfig?.telegram_bot_configured
                      ? 'Bot token configured on server'
                      : 'Bot token not set in backend/.env'}
                  </Badge>
                </div>

                <div>
                  <label
                    htmlFor="telegram-chat-id"
                    className="mb-1.5 block text-xs font-medium text-text-primary"
                  >
                    Telegram Chat ID
                  </label>
                  <input
                    id="telegram-chat-id"
                    name="telegram_chat_id"
                    type="text"
                    value={telegramChatId}
                    onChange={(event) => {
                      setTelegramChatId(event.target.value)
                      if (fieldErrors.telegram_chat_id) {
                        setFieldErrors((prev) => ({ ...prev, telegram_chat_id: [] }))
                      }
                    }}
                    placeholder="123456789"
                    aria-invalid={Boolean(fieldErrors.telegram_chat_id?.[0])}
                    className={cn(
                      'h-10 w-full rounded-xl border bg-bg-subtle px-3.5 font-mono text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface',
                      fieldErrors.telegram_chat_id?.[0]
                        ? 'border-status-error'
                        : 'border-border',
                    )}
                  />
                  {fieldErrors.telegram_chat_id?.[0] ? (
                    <p className="mt-1 text-xs text-status-error">
                      {fieldErrors.telegram_chat_id[0]}
                    </p>
                  ) : (
                    <p className="mt-1 text-xs text-text-muted">
                      Your <code>TELEGRAM_BOT_TOKEN</code> is kept server-side in{' '}
                      <code>backend/.env</code> and never requested in the browser.
                    </p>
                  )}
                </div>

                <div className="space-y-2 border-t border-border pt-3.5">
                  <label className="flex cursor-pointer items-center gap-2.5 text-xs text-text-primary">
                    <input
                      type="checkbox"
                      checked={telegramNotifyDown}
                      onChange={(event) => setTelegramNotifyDown(event.target.checked)}
                      className="h-4 w-4 cursor-pointer rounded border-border accent-accent"
                    />
                    <span>Send Telegram alert when a website goes DOWN</span>
                  </label>
                  <label className="flex cursor-pointer items-center gap-2.5 text-xs text-text-primary">
                    <input
                      type="checkbox"
                      checked={telegramNotifyRecovered}
                      onChange={(event) =>
                        setTelegramNotifyRecovered(event.target.checked)
                      }
                      className="h-4 w-4 cursor-pointer rounded border-border accent-accent"
                    />
                    <span>Send Telegram alert when a website RECOVERS</span>
                  </label>
                </div>

                <TelegramSetupGuide />
              </div>

              <div className="flex items-center justify-between border-t border-border pt-4">
                <span className="inline-flex items-center gap-1.5 text-xs text-text-muted">
                  <Shield className="h-3.5 w-3.5 text-accent" aria-hidden="true" />
                  Token server-side only
                </span>
                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => void handleSendTestTelegram()}
                  disabled={
                    !serverConfig?.telegram_bot_configured ||
                    testTelegramMutation.isPending ||
                    telegramTestCooldown
                  }
                  title={
                    !serverConfig?.telegram_bot_configured
                      ? 'Configure TELEGRAM_BOT_TOKEN in backend/.env first'
                      : 'Queue a test Telegram alert'
                  }
                >
                  {testTelegramMutation.isPending ? (
                    <Spinner className="h-3.5 w-3.5" />
                  ) : (
                    <Send className="h-3.5 w-3.5" aria-hidden="true" />
                  )}
                  <span>
                    {testTelegramMutation.isPending
                      ? 'Queuing…'
                      : telegramTestCooldown
                        ? 'Test queued'
                        : 'Send Test Telegram'}
                  </span>
                </Button>
              </div>
            </Card>
          </div>

          {/* Retry Policy & Save Bar */}
          <Card className="flex flex-col gap-4 p-5 sm:flex-row sm:items-end sm:justify-between">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label
                  htmlFor="max-retry-attempts"
                  className="mb-1 block text-xs font-medium text-text-primary"
                >
                  Max retry attempts (1–5)
                </label>
                <input
                  id="max-retry-attempts"
                  type="number"
                  min={1}
                  max={5}
                  value={maxRetryAttempts}
                  onChange={(event) => setMaxRetryAttempts(event.target.value)}
                  className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm tabular-nums text-text-primary focus:border-accent focus:bg-surface sm:w-32"
                />
                {fieldErrors.max_retry_attempts?.[0] && (
                  <p className="mt-1 text-xs text-status-error">
                    {fieldErrors.max_retry_attempts[0]}
                  </p>
                )}
              </div>

              <div>
                <label
                  htmlFor="retry-backoff-seconds"
                  className="mb-1 block text-xs font-medium text-text-primary"
                >
                  Initial retry backoff (seconds)
                </label>
                <input
                  id="retry-backoff-seconds"
                  type="number"
                  min={10}
                  max={600}
                  value={retryBackoffSeconds}
                  onChange={(event) => setRetryBackoffSeconds(event.target.value)}
                  className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm tabular-nums text-text-primary focus:border-accent focus:bg-surface sm:w-36"
                />
                {fieldErrors.retry_backoff_seconds?.[0] && (
                  <p className="mt-1 text-xs text-status-error">
                    {fieldErrors.retry_backoff_seconds[0]}
                  </p>
                )}
              </div>
            </div>

            <Button
              type="submit"
              variant="primary"
              size="sm"
              disabled={updateMutation.isPending}
              className="self-start sm:self-end"
            >
              {updateMutation.isPending ? (
                <Spinner className="h-3.5 w-3.5" />
              ) : (
                <Save className="h-3.5 w-3.5" aria-hidden="true" />
              )}
              <span>
                {updateMutation.isPending ? 'Saving…' : 'Save Notification Settings'}
              </span>
            </Button>
          </Card>
        </form>
      )}

      <NotificationLogsSection />

      <ConfirmDialog
        isOpen={pendingDisablePayload !== null}
        onClose={() => setPendingDisablePayload(null)}
        onConfirm={() => {
          if (pendingDisablePayload) {
            void persistSettings(pendingDisablePayload)
          }
        }}
        title="Disable notification channel?"
        description={`You are about to disable ${disabledChannelsList.join(' and ')} notifications.`}
        consequence="You will stop receiving automated downtime and recovery alerts on the disabled channel until you enable it again."
        confirmLabel={updateMutation.isPending ? 'Saving…' : 'Disable & Save'}
        isConfirming={updateMutation.isPending}
        destructive
      />
    </div>
  )
}
