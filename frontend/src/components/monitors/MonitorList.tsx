import {
  Clock,
  ExternalLink,
  History,
  Pause,
  Pencil,
  Play,
  RefreshCw,
  Trash2,
} from 'lucide-react'
import { Link } from 'react-router'
import type { Monitor } from '../../types'
import {
  formatExpectedStatusCodes,
  formatMonitorDate,
  formatRelativeTimestamp,
} from '../../utils'
import { Badge, Button, Skeleton, Spinner } from '../ui'

interface MonitorListProps {
  monitors: Monitor[]
  isLoading: boolean
  togglingMonitorId: number | null
  checkingMonitorIds: ReadonlySet<number>
  onEdit: (monitor: Monitor) => void
  onPause: (monitor: Monitor) => void
  onResume: (monitor: Monitor) => void
  onDelete: (monitor: Monitor) => void
  onCheckNow: (monitor: Monitor) => void
}

function getMonitorStatusDisplay(monitor: Monitor): {
  label: string
  tone: 'ok' | 'error' | 'pending' | 'neutral'
  sublabel: string
} {
  if (!monitor.is_active) {
    return {
      label: 'Paused',
      tone: 'neutral',
      sublabel: 'Checks paused',
    }
  }

  if (monitor.current_status === 'up') {
    const latency =
      monitor.last_response_time_ms !== null &&
      monitor.last_response_time_ms !== undefined
        ? `${monitor.last_response_time_ms} ms`
        : null
    const http = monitor.last_http_status ? `HTTP ${monitor.last_http_status}` : null
    const detail = [http, latency].filter(Boolean).join(' · ')

    return {
      label: 'Operational',
      tone: 'ok',
      sublabel: detail || formatRelativeTimestamp(monitor.last_checked_at),
    }
  }

  if (monitor.current_status === 'down') {
    return {
      label: 'Down',
      tone: 'error',
      sublabel: monitor.last_error ?? 'Check failed',
    }
  }

  return {
    label: 'Unknown',
    tone: 'pending',
    sublabel: monitor.last_checked_at
      ? formatRelativeTimestamp(monitor.last_checked_at)
      : 'Not checked yet',
  }
}

export function MonitorList({
  monitors,
  isLoading,
  togglingMonitorId,
  checkingMonitorIds,
  onEdit,
  onPause,
  onResume,
  onDelete,
  onCheckNow,
}: MonitorListProps) {
  if (isLoading) {
    return (
      <div className="divide-y divide-border p-4 sm:p-5">
        {Array.from({ length: 3 }).map((_, index) => (
          <div
            key={index}
            className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
          >
            <div className="space-y-2">
              <Skeleton className="h-4 w-40" />
              <Skeleton className="h-3.5 w-60" />
            </div>
            <div className="flex items-center gap-2">
              <Skeleton className="h-6 w-20 rounded-full" />
              <Skeleton className="h-8 w-24 rounded-lg" />
            </div>
          </div>
        ))}
      </div>
    )
  }

  return (
    <>
      {/* Desktop Table */}
      <div className="hidden overflow-x-auto lg:block">
        <table className="w-full border-collapse text-left text-sm">
          <thead>
            <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
              <th scope="col" className="py-3 pr-3 pl-5">
                Website
              </th>
              <th scope="col" className="px-3 py-3 whitespace-nowrap">
                Status
              </th>
              <th scope="col" className="px-3 py-3 whitespace-nowrap">
                Interval &amp; Timeout
              </th>
              <th scope="col" className="px-3 py-3 whitespace-nowrap">
                Expected Codes
              </th>
              <th scope="col" className="px-3 py-3 whitespace-nowrap">
                Last Checked
              </th>
              <th scope="col" className="py-3 pr-5 pl-3 text-right whitespace-nowrap">
                Actions
              </th>
            </tr>
          </thead>

          <tbody className="divide-y divide-border">
            {monitors.map((monitor) => {
              const isToggling = togglingMonitorId === monitor.id
              const isChecking =
                checkingMonitorIds.has(monitor.id) || Boolean(monitor.check_in_progress)
              const status = getMonitorStatusDisplay(monitor)

              return (
                <tr key={monitor.id} className="transition-colors hover:bg-surface-hover">
                  <td className="py-4 pr-3 pl-5 align-top">
                    <div className="max-w-[230px] space-y-1 xl:max-w-xs">
                      <p className="truncate font-semibold text-text-primary">
                        {monitor.name}
                      </p>
                      <a
                        href={monitor.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex max-w-full items-center gap-1 font-mono text-xs text-text-secondary transition-colors hover:text-accent"
                      >
                        <span className="truncate">{monitor.url}</span>
                        <ExternalLink className="h-3 w-3 shrink-0" aria-hidden="true" />
                      </a>
                      {monitor.description && (
                        <p className="line-clamp-1 text-xs text-text-muted">
                          {monitor.description}
                        </p>
                      )}
                    </div>
                  </td>

                  <td className="px-3 py-4 align-top">
                    <div className="max-w-[180px] space-y-1">
                      <div className="flex items-center gap-1.5">
                        <Badge tone={status.tone} showDot>
                          {status.label}
                        </Badge>
                        {isChecking && <Badge tone="pending">Checking…</Badge>}
                      </div>
                      <p
                        title={status.sublabel}
                        className="truncate text-[11px] text-text-muted"
                      >
                        {status.sublabel}
                      </p>
                    </div>
                  </td>

                  <td className="px-3 py-4 align-top whitespace-nowrap">
                    <div className="space-y-0.5 text-xs">
                      <p className="font-medium tabular-nums text-text-primary">
                        Every {monitor.check_interval}{' '}
                        {monitor.check_interval === 1 ? 'min' : 'mins'}
                      </p>
                      <p className="tabular-nums text-text-muted">
                        {monitor.timeout}s timeout
                      </p>
                    </div>
                  </td>

                  <td className="px-3 py-4 align-top whitespace-nowrap">
                    <span className="inline-flex rounded-md border border-border bg-bg-subtle px-2 py-0.5 font-mono text-xs text-text-primary">
                      {formatExpectedStatusCodes(monitor.expected_status_codes)}
                    </span>
                  </td>

                  <td className="px-3 py-4 align-top whitespace-nowrap">
                    <div className="space-y-0.5 text-xs">
                      <p className="text-text-primary">
                        {formatRelativeTimestamp(monitor.last_checked_at)}
                      </p>
                      <p className="text-[11px] text-text-muted">
                        Added {formatMonitorDate(monitor.created_at)}
                      </p>
                    </div>
                  </td>

                  <td className="py-4 pr-5 pl-3 align-top whitespace-nowrap">
                    <div className="flex items-center justify-end gap-1.5">
                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => onCheckNow(monitor)}
                        disabled={!monitor.is_active || isChecking}
                        title={
                          !monitor.is_active
                            ? 'Resume monitor to run checks'
                            : isChecking
                              ? 'Check queued or in progress'
                              : 'Queue an immediate check'
                        }
                        aria-label={`Check ${monitor.name} now`}
                        className="h-8 w-8 shrink-0 px-0 text-xs xl:w-auto xl:px-2.5"
                      >
                        <RefreshCw
                          className={
                            isChecking
                              ? 'h-3.5 w-3.5 shrink-0 animate-spin'
                              : 'h-3.5 w-3.5 shrink-0'
                          }
                          aria-hidden="true"
                        />
                        <span className="hidden xl:inline">
                          {isChecking ? 'Checking…' : 'Check Now'}
                        </span>
                      </Button>

                      <Link
                        to={`/history?monitor_id=${monitor.id}`}
                        title="View check history"
                        aria-label={`View history for ${monitor.name}`}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary shadow-surface-sm transition-colors hover:border-border-strong hover:bg-surface-hover hover:text-text-primary"
                      >
                        <History className="h-3.5 w-3.5" aria-hidden="true" />
                      </Link>

                      {monitor.is_active ? (
                        <Button
                          variant="secondary"
                          size="sm"
                          onClick={() => onPause(monitor)}
                          disabled={isToggling}
                          aria-label={`Pause ${monitor.name}`}
                          className="h-8 shrink-0 px-2.5 text-xs"
                        >
                          {isToggling ? (
                            <Spinner className="h-3.5 w-3.5" />
                          ) : (
                            <Pause className="h-3.5 w-3.5" aria-hidden="true" />
                          )}
                          <span>Pause</span>
                        </Button>
                      ) : (
                        <Button
                          variant="secondary"
                          size="sm"
                          onClick={() => onResume(monitor)}
                          disabled={isToggling}
                          aria-label={`Resume ${monitor.name}`}
                          className="h-8 shrink-0 px-2.5 text-xs"
                        >
                          {isToggling ? (
                            <Spinner className="h-3.5 w-3.5" />
                          ) : (
                            <Play className="h-3.5 w-3.5" aria-hidden="true" />
                          )}
                          <span>Resume</span>
                        </Button>
                      )}

                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => onEdit(monitor)}
                        aria-label={`Edit ${monitor.name}`}
                        className="h-8 w-8 shrink-0 px-0"
                        title="Edit monitor"
                      >
                        <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>

                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => onDelete(monitor)}
                        aria-label={`Delete ${monitor.name}`}
                        className="h-8 w-8 shrink-0 px-0 text-status-error hover:bg-status-error-bg hover:text-status-error"
                        title="Delete monitor"
                      >
                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                    </div>
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>

      {/* Mobile & Tablet Cards */}
      <div className="divide-y divide-border lg:hidden">
        {monitors.map((monitor) => {
          const isToggling = togglingMonitorId === monitor.id
          const isChecking =
            checkingMonitorIds.has(monitor.id) || Boolean(monitor.check_in_progress)
          const status = getMonitorStatusDisplay(monitor)

          return (
            <article key={monitor.id} className="space-y-3.5 p-4">
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                  <h3 className="truncate text-sm font-semibold text-text-primary">
                    {monitor.name}
                  </h3>
                  <a
                    href={monitor.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex max-w-full items-center gap-1 font-mono text-xs text-text-secondary hover:text-accent"
                  >
                    <span className="truncate">{monitor.url}</span>
                    <ExternalLink className="h-3 w-3 shrink-0" aria-hidden="true" />
                  </a>
                </div>
                <Badge tone={status.tone} showDot className="shrink-0">
                  {status.label}
                </Badge>
              </div>

              {monitor.last_error && monitor.current_status === 'down' && (
                <p className="rounded-lg border border-status-error-border bg-status-error-bg px-3 py-2 text-xs text-status-error">
                  {monitor.last_error}
                </p>
              )}

              {monitor.description && (
                <p className="text-xs leading-relaxed text-text-secondary">
                  {monitor.description}
                </p>
              )}

              <dl className="grid grid-cols-2 gap-2 rounded-xl border border-border bg-bg-subtle p-3 text-xs">
                <div>
                  <dt className="text-text-muted">Interval &amp; Timeout</dt>
                  <dd className="mt-0.5 font-medium tabular-nums text-text-primary">
                    {monitor.check_interval}m / {monitor.timeout}s
                  </dd>
                </div>
                <div>
                  <dt className="text-text-muted">Last Latency</dt>
                  <dd className="mt-0.5 font-mono tabular-nums text-text-primary">
                    {monitor.last_response_time_ms !== null &&
                    monitor.last_response_time_ms !== undefined
                      ? `${monitor.last_response_time_ms} ms`
                      : '—'}
                  </dd>
                </div>
                <div>
                  <dt className="text-text-muted">Expected codes</dt>
                  <dd className="mt-0.5 font-mono text-text-primary">
                    {formatExpectedStatusCodes(monitor.expected_status_codes)}
                  </dd>
                </div>
                <div>
                  <dt className="text-text-muted">Last checked</dt>
                  <dd className="mt-0.5 inline-flex items-center gap-1 text-text-primary">
                    <Clock className="h-3 w-3 text-text-muted" aria-hidden="true" />
                    {formatRelativeTimestamp(monitor.last_checked_at)}
                  </dd>
                </div>
              </dl>

              <div className="flex flex-wrap items-center gap-2 pt-1">
                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => onCheckNow(monitor)}
                  disabled={!monitor.is_active || isChecking}
                  className="h-8 px-2.5 text-xs"
                >
                  <RefreshCw
                    className={isChecking ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'}
                    aria-hidden="true"
                  />
                  <span>{isChecking ? 'Checking…' : 'Check Now'}</span>
                </Button>

                <Link
                  to={`/history?monitor_id=${monitor.id}`}
                  className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-surface px-2.5 text-xs font-medium text-text-primary shadow-surface-sm transition-colors hover:bg-surface-hover"
                >
                  <History className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>History</span>
                </Link>

                {monitor.is_active ? (
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => onPause(monitor)}
                    disabled={isToggling}
                    className="h-8 px-2.5 text-xs"
                  >
                    {isToggling ? (
                      <Spinner className="h-3.5 w-3.5" />
                    ) : (
                      <Pause className="h-3.5 w-3.5" aria-hidden="true" />
                    )}
                    <span>Pause</span>
                  </Button>
                ) : (
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => onResume(monitor)}
                    disabled={isToggling}
                    className="h-8 px-2.5 text-xs"
                  >
                    {isToggling ? (
                      <Spinner className="h-3.5 w-3.5" />
                    ) : (
                      <Play className="h-3.5 w-3.5" aria-hidden="true" />
                    )}
                    <span>Resume</span>
                  </Button>
                )}

                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => onEdit(monitor)}
                  className="h-8 px-2.5 text-xs"
                >
                  <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Edit</span>
                </Button>

                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => onDelete(monitor)}
                  className="h-8 px-2.5 text-xs text-status-error hover:bg-status-error-bg hover:text-status-error"
                >
                  <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Delete</span>
                </Button>
              </div>
            </article>
          )
        })}
      </div>
    </>
  )
}
