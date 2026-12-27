import { Bell, Mail, RefreshCw, Search, Send } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import { useNotificationLogs } from '../../hooks'
import type {
  NotificationChannel,
  NotificationDeliveryStatus,
  NotificationEventType,
} from '../../types'
import { cn, formatApiError, formatDateTime } from '../../utils'
import {
  Badge,
  Button,
  Card,
  EmptyState,
  ErrorState,
  PaginationControls,
  Skeleton,
} from '../ui'

const statusBadgeMap: Record<
  NotificationDeliveryStatus,
  { label: string; tone: 'ok' | 'pending' | 'error' }
> = {
  sent: { label: 'Sent', tone: 'ok' },
  pending: { label: 'Pending', tone: 'pending' },
  failed: { label: 'Failed', tone: 'error' },
}

const eventLabelMap: Record<NotificationEventType, string> = {
  monitor_down: 'Down Alert',
  monitor_recovered: 'Recovery',
  test: 'Test',
}

export function NotificationLogsSection() {
  const [searchParams] = useSearchParams()
  const initialStatusParam = searchParams.get('status')
  const initialStatus: 'all' | NotificationDeliveryStatus =
    initialStatusParam === 'sent' ||
    initialStatusParam === 'failed' ||
    initialStatusParam === 'pending'
      ? initialStatusParam
      : 'all'

  const [searchInput, setSearchInput] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [channel, setChannel] = useState<'all' | NotificationChannel>('all')
  const [status, setStatus] = useState<'all' | NotificationDeliveryStatus>(initialStatus)
  const [eventType, setEventType] = useState<'all' | NotificationEventType>('all')
  const [page, setPage] = useState(1)

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim())
      setPage(1)
    }, 250)

    return () => window.clearTimeout(timer)
  }, [searchInput])

  const {
    data: logsResponse,
    isPending,
    isFetching,
    isError,
    error,
    refetch,
  } = useNotificationLogs({
    page,
    perPage: 15,
    search: debouncedSearch,
    channel,
    status,
    eventType,
  })

  const logs = logsResponse?.data ?? []
  const meta = logsResponse?.meta

  return (
    <Card padded={false} className="overflow-hidden">
      <div className="flex flex-col gap-3 border-b border-border px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
        <div>
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="text-base font-semibold text-text-primary">
              Notification Logs
            </h2>
            {meta && (
              <>
                <Badge tone="ok">{meta.sent_count} sent</Badge>
                {meta.failed_count > 0 && (
                  <Badge tone="error">{meta.failed_count} failed</Badge>
                )}
                {meta.pending_count > 0 && (
                  <Badge tone="pending">{meta.pending_count} pending</Badge>
                )}
              </>
            )}
          </div>
          <p className="mt-0.5 text-xs text-text-muted">
            Audit trail of queued, delivered, and failed Email and Telegram alerts
          </p>
        </div>

        <Button
          variant="secondary"
          size="sm"
          onClick={() => void refetch()}
          disabled={isFetching}
          className="self-start sm:self-auto"
        >
          <RefreshCw
            className={isFetching ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'}
            aria-hidden="true"
          />
          <span>Refresh</span>
        </Button>
      </div>

      <div className="flex flex-col gap-3 border-b border-border p-4 lg:flex-row lg:items-center lg:justify-between">
        <div className="relative w-full lg:max-w-xs">
          <Search
            className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-text-muted"
            aria-hidden="true"
          />
          <input
            type="search"
            value={searchInput}
            onChange={(event) => setSearchInput(event.target.value)}
            placeholder="Search recipient, website, or message…"
            aria-label="Search notification logs"
            className="h-9 w-full rounded-lg border border-border bg-bg-subtle pr-3 pl-9 text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface"
          />
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <select
            aria-label="Filter logs by channel"
            value={channel}
            onChange={(event) => {
              setChannel(event.target.value as 'all' | NotificationChannel)
              setPage(1)
            }}
            className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs font-medium text-text-primary focus:border-accent focus:bg-surface"
          >
            <option value="all">All channels</option>
            <option value="email">Email</option>
            <option value="telegram">Telegram</option>
          </select>

          <select
            aria-label="Filter logs by status"
            value={status}
            onChange={(event) => {
              setStatus(event.target.value as 'all' | NotificationDeliveryStatus)
              setPage(1)
            }}
            className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs font-medium text-text-primary focus:border-accent focus:bg-surface"
          >
            <option value="all">All statuses</option>
            <option value="sent">Sent</option>
            <option value="pending">Pending</option>
            <option value="failed">Failed</option>
          </select>

          <select
            aria-label="Filter logs by event"
            value={eventType}
            onChange={(event) => {
              setEventType(event.target.value as 'all' | NotificationEventType)
              setPage(1)
            }}
            className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs font-medium text-text-primary focus:border-accent focus:bg-surface"
          >
            <option value="all">All events</option>
            <option value="monitor_down">Down Alert</option>
            <option value="monitor_recovered">Recovery</option>
            <option value="test">Test</option>
          </select>
        </div>
      </div>

      {isError ? (
        <div className="p-5">
          <ErrorState
            title="Unable to load notification logs"
            message={formatApiError(error)}
            onRetry={() => void refetch()}
            isRetrying={isFetching}
          />
        </div>
      ) : isPending ? (
        <div className="divide-y divide-border p-4 sm:p-5">
          {Array.from({ length: 3 }).map((_, index) => (
            <div
              key={index}
              className="flex items-center justify-between py-3.5 first:pt-0 last:pb-0"
            >
              <div className="space-y-2">
                <Skeleton className="h-4 w-44" />
                <Skeleton className="h-3 w-64" />
              </div>
              <Skeleton className="h-5 w-16 rounded-full" />
            </div>
          ))}
        </div>
      ) : logs.length === 0 ? (
        <div className="p-5">
          <EmptyState
            compact
            icon={Bell}
            title="No notification logs found"
            description="Queued, sent, and failed Email and Telegram alerts will appear here once test or incident notifications are triggered."
          />
        </div>
      ) : (
        <>
          <div className="hidden overflow-x-auto lg:block">
            <table className="w-full border-collapse text-left text-sm">
              <thead>
                <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                  <th scope="col" className="py-3 pr-3 pl-5">
                    Website / Event
                  </th>
                  <th scope="col" className="px-3 py-3">
                    Channel
                  </th>
                  <th scope="col" className="px-3 py-3">
                    Recipient
                  </th>
                  <th scope="col" className="px-3 py-3">
                    Status
                  </th>
                  <th scope="col" className="px-3 py-3 text-right">
                    Attempts
                  </th>
                  <th scope="col" className="py-3 pr-5 pl-3">
                    Time &amp; Details
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {logs.map((log) => {
                  const statusBadge = statusBadgeMap[log.status]
                  return (
                    <tr key={log.id} className="transition-colors hover:bg-surface-hover">
                      <td className="py-3.5 pr-3 pl-5 align-top">
                        <p className="font-medium text-text-primary">
                          {log.monitor?.name ?? 'System Test'}
                        </p>
                        <p className="mt-0.5 text-xs text-text-muted">
                          {eventLabelMap[log.event_type]}
                        </p>
                      </td>
                      <td className="px-3 py-3.5 align-top whitespace-nowrap">
                        <span className="inline-flex items-center gap-1.5 text-xs font-medium text-text-primary">
                          {log.channel === 'email' ? (
                            <Mail
                              className="h-3.5 w-3.5 text-text-muted"
                              aria-hidden="true"
                            />
                          ) : (
                            <Send
                              className="h-3.5 w-3.5 text-text-muted"
                              aria-hidden="true"
                            />
                          )}
                          {log.channel === 'email' ? 'Email' : 'Telegram'}
                        </span>
                      </td>
                      <td className="max-w-[180px] truncate px-3 py-3.5 align-top font-mono text-xs text-text-secondary">
                        {log.recipient}
                      </td>
                      <td className="px-3 py-3.5 align-top whitespace-nowrap">
                        <Badge tone={statusBadge.tone} showDot>
                          {statusBadge.label}
                        </Badge>
                      </td>
                      <td className="px-3 py-3.5 text-right align-top font-mono text-xs tabular-nums text-text-primary">
                        {log.attempts}
                      </td>
                      <td className="max-w-xs py-3.5 pr-5 pl-3 align-top text-xs">
                        <p className="text-text-secondary">
                          {formatDateTime(log.sent_at ?? log.created_at)}
                        </p>
                        {log.error_message ? (
                          <p
                            className={cn(
                              'mt-0.5 line-clamp-2',
                              log.status === 'failed'
                                ? 'text-status-error'
                                : 'text-text-muted',
                            )}
                          >
                            {log.error_message}
                          </p>
                        ) : log.provider_response ? (
                          <p className="mt-0.5 truncate text-text-muted">
                            {log.provider_response}
                          </p>
                        ) : null}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>

          <div className="divide-y divide-border lg:hidden">
            {logs.map((log) => {
              const statusBadge = statusBadgeMap[log.status]
              return (
                <article key={log.id} className="space-y-2 p-4">
                  <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                      <p className="truncate text-sm font-semibold text-text-primary">
                        {log.monitor?.name ?? 'System Test'}
                      </p>
                      <p className="text-xs text-text-muted">
                        {log.channel === 'email' ? 'Email' : 'Telegram'} ·{' '}
                        {eventLabelMap[log.event_type]}
                      </p>
                    </div>
                    <Badge tone={statusBadge.tone} showDot className="shrink-0">
                      {statusBadge.label}
                    </Badge>
                  </div>

                  <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-text-secondary">
                    <span className="truncate font-mono">{log.recipient}</span>
                    <span className="tabular-nums text-text-muted">
                      {log.attempts} {log.attempts === 1 ? 'attempt' : 'attempts'} ·{' '}
                      {formatDateTime(log.sent_at ?? log.created_at)}
                    </span>
                  </div>

                  {log.error_message && (
                    <p className="rounded-lg border border-status-error-border bg-status-error-bg px-3 py-2 text-xs text-status-error">
                      {log.error_message}
                    </p>
                  )}
                </article>
              )
            })}
          </div>

          {meta && (
            <PaginationControls
              currentPage={meta.current_page}
              lastPage={meta.last_page}
              total={meta.total}
              from={meta.from}
              to={meta.to}
              onPageChange={setPage}
              itemLabel="logs"
            />
          )}
        </>
      )}
    </Card>
  )
}
