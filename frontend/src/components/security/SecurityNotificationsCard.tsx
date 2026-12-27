import { AlertCircle, BellRing, CheckCircle2, Save, X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { useSecurityMutations, useSecurityNotifications } from '../../hooks'
import type { UpdateSecurityNotificationsPayload } from '../../types'
import { cn, formatApiError } from '../../utils'
import { Badge, Button, Card, ErrorState, Skeleton, Spinner } from '../ui'

export function SecurityNotificationsCard() {
  const query = useSecurityNotifications()
  const mutations = useSecurityMutations()

  const [draft, setDraft] = useState<UpdateSecurityNotificationsPayload | null>(null)
  const [feedback, setFeedback] = useState<{
    tone: 'ok' | 'error'
    message: string
  } | null>(null)

  const serverData = query.data?.data
  const current: UpdateSecurityNotificationsPayload = draft ?? {
    security_notify_new_device: serverData?.security_notify_new_device ?? true,
    security_notify_failed_logins: serverData?.security_notify_failed_logins ?? true,
    security_notify_mfa_changes: serverData?.security_notify_mfa_changes ?? true,
    security_notify_password_changed:
      serverData?.security_notify_password_changed ?? true,
  }

  function toggleField(key: keyof UpdateSecurityNotificationsPayload) {
    setDraft({
      ...current,
      [key]: !current[key],
    })
  }

  async function handleSave(event: FormEvent) {
    event.preventDefault()
    setFeedback(null)
    try {
      const res = await mutations.updateSecurityNotifications.mutateAsync(current)
      setDraft(null)
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  return (
    <Card className="space-y-4 p-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
            <BellRing className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <h2 className="text-sm font-semibold text-text-primary">
              Security Notifications
            </h2>
            <p className="mt-0.5 text-xs text-text-muted">
              Deliver queued Email and Telegram alerts for sensitive account activity.
            </p>
          </div>
        </div>

        {serverData && (
          <Badge
            tone={
              serverData.email_channel_active || serverData.telegram_channel_active
                ? 'ok'
                : 'neutral'
            }
            showDot
          >
            {serverData.email_channel_active || serverData.telegram_channel_active
              ? 'Alert channel connected'
              : 'No channel enabled'}
          </Badge>
        )}
      </div>

      {feedback && (
        <div
          role={feedback.tone === 'error' ? 'alert' : 'status'}
          className={cn(
            'flex items-start justify-between gap-3 rounded-xl border px-3.5 py-2.5 text-xs',
            feedback.tone === 'ok'
              ? 'border-status-ok-border bg-status-ok-bg text-status-ok'
              : 'border-status-error-border bg-status-error-bg text-status-error',
          )}
        >
          <div className="flex items-start gap-2">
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
            aria-label="Dismiss security alert settings message"
            className="cursor-pointer opacity-75 hover:opacity-100"
          >
            <X className="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        </div>
      )}

      {query.isError ? (
        <ErrorState
          title="Unable to load security notification settings"
          message={formatApiError(query.error)}
          onRetry={() => void query.refetch()}
        />
      ) : query.isPending ? (
        <Skeleton className="h-28 w-full rounded-xl" />
      ) : (
        <form onSubmit={(event) => void handleSave(event)} className="space-y-3">
          {(
            [
              {
                key: 'security_notify_new_device',
                label: 'New browser or device sign-in',
                desc: 'Notify when your account signs in from an unfamiliar browser or OS.',
              },
              {
                key: 'security_notify_failed_logins',
                label: 'Suspicious failed sign-in attempts',
                desc: 'Notify when repeated failed password or MFA attempts occur.',
              },
              {
                key: 'security_notify_mfa_changes',
                label: 'MFA enabled or disabled',
                desc: 'Notify immediately whenever authenticator protection changes.',
              },
              {
                key: 'security_notify_password_changed',
                label: 'Administrator password changed',
                desc: 'Notify whenever the administrator password is updated.',
              },
            ] as const
          ).map((item) => (
            <label
              key={item.key}
              className="flex cursor-pointer items-start justify-between gap-3 rounded-xl border border-border bg-bg-subtle px-4 py-3"
            >
              <div>
                <span className="block text-xs font-semibold text-text-primary">
                  {item.label}
                </span>
                <span className="block text-xs text-text-muted">{item.desc}</span>
              </div>
              <input
                type="checkbox"
                checked={current[item.key]}
                onChange={() => toggleField(item.key)}
                className="mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded border-border accent-accent"
              />
            </label>
          ))}

          <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
            <Button
              type="submit"
              variant="primary"
              size="sm"
              disabled={mutations.updateSecurityNotifications.isPending}
            >
              {mutations.updateSecurityNotifications.isPending ? (
                <Spinner className="h-3.5 w-3.5" />
              ) : (
                <Save className="h-3.5 w-3.5" aria-hidden="true" />
              )}
              <span>Save Security Alert Preferences</span>
            </Button>

            <Link
              to="/notifications"
              className="text-xs font-medium text-accent hover:text-accent-hover"
            >
              Configure Email &amp; Telegram channels
            </Link>
          </div>
        </form>
      )}
    </Card>
  )
}
