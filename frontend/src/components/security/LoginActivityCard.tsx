import { History, RefreshCw } from 'lucide-react'
import { useState } from 'react'
import { useAuthActivity } from '../../hooks'
import { cn, formatApiError, formatDateTime, formatRelativeTimestamp } from '../../utils'
import {
  Badge,
  Button,
  Card,
  EmptyState,
  ErrorState,
  PaginationControls,
  Skeleton,
} from '../ui'

const ACTIVITY_FILTERS = [
  { value: 'all', label: 'All Events' },
  { value: 'login_succeeded', label: 'Sign-ins' },
  { value: 'login_failed', label: 'Failed Logins' },
  { value: 'mfa', label: 'MFA & Recovery' },
  { value: 'session_revoked', label: 'Sessions' },
  { value: 'password_changed', label: 'Password' },
] as const

function toneForEvent(eventType: string): 'ok' | 'error' | 'pending' | 'neutral' {
  if (
    eventType === 'login_failed' ||
    eventType === 'mfa_failed' ||
    eventType === 'mfa_disabled'
  ) {
    return 'error'
  }
  if (
    eventType === 'login_succeeded' ||
    eventType === 'mfa_verified' ||
    eventType === 'mfa_enabled'
  ) {
    return 'ok'
  }
  if (eventType === 'mfa_challenge_issued' || eventType === 'recovery_code_used') {
    return 'pending'
  }
  return 'neutral'
}

export function LoginActivityCard() {
  const [eventType, setEventType] = useState<string>('all')
  const [page, setPage] = useState(1)

  const activityQuery = useAuthActivity({
    page,
    perPage: 10,
    eventType,
  })

  const items = activityQuery.data?.data ?? []
  const meta = activityQuery.data?.meta

  return (
    <Card padded={false} className="overflow-hidden">
      <div className="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 className="text-sm font-semibold text-text-primary">
            Authentication &amp; Security Activity
          </h2>
          <p className="mt-0.5 text-xs text-text-muted">
            Audit trail of logins, MFA checks, recovery codes, session revocations, and
            password changes.
          </p>
        </div>

        <Button
          variant="secondary"
          size="sm"
          onClick={() => void activityQuery.refetch()}
          disabled={activityQuery.isFetching}
        >
          <RefreshCw
            className={
              activityQuery.isFetching ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'
            }
            aria-hidden="true"
          />
          <span>Refresh</span>
        </Button>
      </div>

      <div className="border-b border-border px-5 py-3">
        <div
          role="group"
          aria-label="Filter authentication activity"
          className="inline-flex flex-wrap gap-1 rounded-xl border border-border bg-bg-subtle p-1"
        >
          {ACTIVITY_FILTERS.map((opt) => {
            const active = eventType === opt.value
            return (
              <button
                key={opt.value}
                type="button"
                aria-pressed={active}
                onClick={() => {
                  setEventType(opt.value)
                  setPage(1)
                }}
                className={cn(
                  'cursor-pointer rounded-lg px-2.5 py-1 text-xs font-medium transition-colors',
                  active
                    ? 'bg-surface text-text-primary shadow-surface-sm'
                    : 'text-text-secondary hover:text-text-primary',
                )}
              >
                {opt.label}
              </button>
            )
          })}
        </div>
      </div>

      {activityQuery.isError ? (
        <div className="p-5">
          <ErrorState
            title="Unable to load authentication activity"
            message={formatApiError(activityQuery.error)}
            onRetry={() => void activityQuery.refetch()}
          />
        </div>
      ) : activityQuery.isPending ? (
        <div className="space-y-3 p-5">
          <Skeleton className="h-12 w-full rounded-lg" />
          <Skeleton className="h-12 w-full rounded-lg" />
          <Skeleton className="h-12 w-full rounded-lg" />
        </div>
      ) : items.length === 0 ? (
        <div className="p-5">
          <EmptyState
            compact
            icon={History}
            title="No security activity recorded"
            description="Sign-ins, MFA verifications, password changes, and session revocations will appear here."
          />
        </div>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full min-w-[600px] border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                  <th scope="col" className="px-5 py-2.5">
                    Event
                  </th>
                  <th scope="col" className="px-4 py-2.5">
                    Device / Browser
                  </th>
                  <th scope="col" className="px-4 py-2.5">
                    IP Address
                  </th>
                  <th scope="col" className="px-5 py-2.5 text-right">
                    Timestamp
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {items.map((item) => (
                  <tr key={item.id}>
                    <td className="px-5 py-3">
                      <Badge tone={toneForEvent(item.event_type)} showDot>
                        {item.event_label}
                      </Badge>
                    </td>
                    <td className="px-4 py-3 text-text-primary">{item.device_label}</td>
                    <td className="px-4 py-3 font-mono text-text-secondary">
                      {item.ip_address ?? '—'}
                    </td>
                    <td
                      className="px-5 py-3 text-right whitespace-nowrap text-text-muted"
                      title={
                        item.created_at ? formatDateTime(item.created_at) : undefined
                      }
                    >
                      {item.created_at ? formatRelativeTimestamp(item.created_at) : '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {meta && meta.last_page > 1 && (
            <PaginationControls
              currentPage={meta.current_page}
              lastPage={meta.last_page}
              total={meta.total}
              from={meta.from}
              to={meta.to}
              onPageChange={setPage}
              itemLabel="events"
            />
          )}
        </>
      )}
    </Card>
  )
}
