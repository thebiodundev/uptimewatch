import {
  AlertCircle,
  CheckCircle2,
  Laptop,
  LogOut,
  MonitorSmartphone,
  RefreshCw,
  Trash2,
  X,
} from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router'
import { useActiveSessions, useAuth, useSecurityMutations } from '../../hooks'
import { cn, formatApiError, formatDateTime, formatRelativeTimestamp } from '../../utils'
import { Badge, Button, Card, ErrorState, Skeleton, Spinner } from '../ui'

export function ActiveSessionsCard() {
  const { refreshSession } = useAuth()
  const navigate = useNavigate()
  const sessionsQuery = useActiveSessions()
  const mutations = useSecurityMutations()

  const [feedback, setFeedback] = useState<{
    tone: 'ok' | 'error'
    message: string
  } | null>(null)
  const [confirmScope, setConfirmScope] = useState<'others' | 'all' | null>(null)

  const sessions = sessionsQuery.data?.data ?? []
  const otherSessionsCount = sessions.filter((s) => !s.is_current).length

  async function handleRevokeSingle(sessionId: string) {
    setFeedback(null)
    try {
      const res = await mutations.revokeSession.mutateAsync(sessionId)
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleConfirmBulk() {
    setFeedback(null)
    try {
      if (confirmScope === 'others') {
        const res = await mutations.revokeOtherSessions.mutateAsync()
        setConfirmScope(null)
        setFeedback({ tone: 'ok', message: res.message })
      } else if (confirmScope === 'all') {
        await mutations.revokeAllSessions.mutateAsync()
        setConfirmScope(null)
        await refreshSession()
        navigate('/login', { replace: true })
      }
    } catch (err: unknown) {
      setConfirmScope(null)
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  return (
    <Card className="space-y-4 p-5">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
            <MonitorSmartphone className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <h2 className="text-sm font-semibold text-text-primary">Active Sessions</h2>
            <p className="mt-0.5 text-xs text-text-muted">
              Manage authenticated browsers signed into your administrator account.
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant="secondary"
            size="sm"
            onClick={() => void sessionsQuery.refetch()}
            disabled={sessionsQuery.isFetching}
          >
            <RefreshCw
              className={
                sessionsQuery.isFetching ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'
              }
              aria-hidden="true"
            />
            <span>Refresh</span>
          </Button>
          <Button
            variant="secondary"
            size="sm"
            disabled={otherSessionsCount === 0 || mutations.revokeOtherSessions.isPending}
            onClick={() => setConfirmScope('others')}
          >
            <LogOut className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Revoke Other Sessions</span>
          </Button>
          <Button
            variant="secondary"
            size="sm"
            onClick={() => setConfirmScope('all')}
            className="border-status-error-border text-status-error hover:bg-status-error-bg"
          >
            <span>Revoke All</span>
          </Button>
        </div>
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
            aria-label="Dismiss sessions message"
            className="cursor-pointer opacity-75 hover:opacity-100"
          >
            <X className="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        </div>
      )}

      {sessionsQuery.isError ? (
        <ErrorState
          title="Unable to load active sessions"
          message={formatApiError(sessionsQuery.error)}
          onRetry={() => void sessionsQuery.refetch()}
        />
      ) : sessionsQuery.isPending ? (
        <div className="space-y-2.5">
          <Skeleton className="h-14 w-full rounded-xl" />
          <Skeleton className="h-14 w-full rounded-xl" />
        </div>
      ) : (
        <ul className="divide-y divide-border rounded-xl border border-border">
          {sessions.map((session) => (
            <li
              key={session.id}
              className="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between"
            >
              <div className="flex items-start gap-3 min-w-0">
                <Laptop
                  className="mt-0.5 h-4 w-4 shrink-0 text-text-muted"
                  aria-hidden="true"
                />
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm font-medium text-text-primary">
                      {session.device_label}
                    </span>
                    {session.is_current && (
                      <Badge tone="ok" showDot>
                        Current Session
                      </Badge>
                    )}
                  </div>
                  <p className="mt-0.5 text-xs text-text-muted">
                    IP: <span className="font-mono">{session.ip_address ?? '—'}</span> ·
                    Last active{' '}
                    <span title={formatDateTime(session.last_activity_at)}>
                      {formatRelativeTimestamp(session.last_activity_at)}
                    </span>
                  </p>
                </div>
              </div>

              {!session.is_current && (
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => void handleRevokeSingle(session.id)}
                  disabled={mutations.revokeSession.isPending}
                  aria-label={`Revoke session ${session.device_label}`}
                  className="self-start text-status-error hover:bg-status-error-bg sm:self-center"
                >
                  <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Revoke</span>
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}

      {confirmScope && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="revoke-sessions-title"
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
          <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-6 shadow-xl">
            <h3
              id="revoke-sessions-title"
              className="text-base font-semibold text-text-primary"
            >
              {confirmScope === 'all'
                ? 'Revoke All Active Sessions?'
                : 'Sign Out All Other Sessions?'}
            </h3>
            <p className="mt-2 text-xs leading-relaxed text-text-secondary">
              {confirmScope === 'all'
                ? 'This will immediately invalidate every active session including this browser. You will be redirected to sign in again.'
                : 'All other browsers and API tokens will be signed out immediately. Your current browser session will remain active.'}
            </p>
            <div className="mt-5 flex justify-end gap-2">
              <Button
                variant="secondary"
                size="sm"
                onClick={() => setConfirmScope(null)}
                disabled={
                  mutations.revokeOtherSessions.isPending ||
                  mutations.revokeAllSessions.isPending
                }
              >
                Cancel
              </Button>
              <Button
                variant="secondary"
                size="sm"
                onClick={() => void handleConfirmBulk()}
                disabled={
                  mutations.revokeOtherSessions.isPending ||
                  mutations.revokeAllSessions.isPending
                }
                className="border-status-error-border bg-status-error-bg text-status-error hover:opacity-90"
              >
                {(mutations.revokeOtherSessions.isPending ||
                  mutations.revokeAllSessions.isPending) && (
                  <Spinner className="h-3.5 w-3.5" />
                )}
                <span>
                  {confirmScope === 'all' ? 'Revoke All & Sign Out' : 'Revoke Others'}
                </span>
              </Button>
            </div>
          </div>
        </div>
      )}
    </Card>
  )
}
