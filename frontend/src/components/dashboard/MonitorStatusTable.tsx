import { ArrowUpRight, Globe, Plus } from 'lucide-react'
import { Link } from 'react-router'
import type { MonitorHealthStatus, MonitorSummary } from '../../types'
import { formatRelativeTimestamp } from '../../utils'
import { Badge, Card, EmptyState, ErrorState, Skeleton } from '../ui'

interface MonitorStatusTableProps {
  monitors: MonitorSummary[]
  isLoading: boolean
  isError: boolean
  errorMessage?: string
  onRetry: () => void
  isRetrying: boolean
}

const statusConfig: Record<
  MonitorHealthStatus,
  { label: string; tone: 'ok' | 'error' | 'pending' | 'neutral' }
> = {
  operational: { label: 'Operational', tone: 'ok' },
  down: { label: 'Down', tone: 'error' },
  paused: { label: 'Paused', tone: 'neutral' },
  pending: { label: 'Not checked yet', tone: 'pending' },
}

export function MonitorStatusTable({
  monitors,
  isLoading,
  isError,
  errorMessage,
  onRetry,
  isRetrying,
}: MonitorStatusTableProps) {
  return (
    <section aria-label="Monitor status">
      <Card padded={false} className="overflow-hidden">
        <div className="flex flex-col gap-3 border-b border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 className="text-base font-semibold tracking-tight text-text-primary">
              Monitor Status
            </h2>
            <p className="mt-0.5 text-xs text-text-secondary">
              Live status, response latency, and availability per monitored website.
            </p>
          </div>

          <Link
            to="/monitors"
            className="inline-flex items-center gap-1.5 text-xs font-medium text-accent transition-colors hover:text-accent-hover"
          >
            <span>View all monitors</span>
            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
          </Link>
        </div>

        {isError ? (
          <div className="p-5">
            <ErrorState
              title="Unable to load monitors"
              message={errorMessage ?? 'An unexpected error occurred.'}
              onRetry={onRetry}
              isRetrying={isRetrying}
            />
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[640px] border-collapse text-left text-sm">
              <thead>
                <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                  <th scope="col" className="px-5 py-3">
                    Website
                  </th>
                  <th scope="col" className="px-4 py-3">
                    URL
                  </th>
                  <th scope="col" className="px-4 py-3">
                    Current Status
                  </th>
                  <th scope="col" className="px-4 py-3 text-right">
                    Response Time
                  </th>
                  <th scope="col" className="px-4 py-3">
                    Last Checked
                  </th>
                  <th scope="col" className="px-5 py-3 text-right">
                    Uptime
                  </th>
                </tr>
              </thead>

              <tbody className="divide-y divide-border">
                {isLoading ? (
                  Array.from({ length: 3 }).map((_, rowIndex) => (
                    <tr key={rowIndex}>
                      <td className="px-5 py-3.5">
                        <Skeleton className="h-4 w-28" />
                      </td>
                      <td className="px-4 py-3.5">
                        <Skeleton className="h-4 w-44" />
                      </td>
                      <td className="px-4 py-3.5">
                        <Skeleton className="h-5 w-24 rounded-full" />
                      </td>
                      <td className="px-4 py-3.5">
                        <Skeleton className="ml-auto h-4 w-16" />
                      </td>
                      <td className="px-4 py-3.5">
                        <Skeleton className="h-4 w-24" />
                      </td>
                      <td className="px-5 py-3.5">
                        <Skeleton className="ml-auto h-4 w-14" />
                      </td>
                    </tr>
                  ))
                ) : monitors.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="p-5">
                      <EmptyState
                        icon={Globe}
                        title="No websites monitored yet"
                        description="Add your first website to begin tracking uptime, HTTP status, response times, and downtime incidents."
                        action={
                          <Link
                            to="/monitors"
                            className="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-accent px-4 text-sm font-medium text-accent-contrast shadow-surface-sm transition-colors hover:bg-accent-hover"
                          >
                            <Plus className="h-4 w-4" aria-hidden="true" />
                            <span>Add Your First Monitor</span>
                          </Link>
                        }
                      />
                    </td>
                  </tr>
                ) : (
                  monitors.map((monitor) => {
                    const status = statusConfig[monitor.status]
                    return (
                      <tr
                        key={monitor.id}
                        className="transition-colors hover:bg-surface-hover"
                      >
                        <td className="px-5 py-3.5 font-medium text-text-primary">
                          {monitor.name}
                        </td>
                        <td className="px-4 py-3.5 font-mono text-xs text-text-secondary">
                          {monitor.url}
                        </td>
                        <td className="px-4 py-3.5">
                          <Badge tone={status.tone} showDot>
                            {status.label}
                          </Badge>
                        </td>
                        <td className="px-4 py-3.5 text-right font-mono text-xs tabular-nums text-text-primary">
                          {monitor.responseTimeMs === null
                            ? '—'
                            : `${monitor.responseTimeMs} ms`}
                        </td>
                        <td className="px-4 py-3.5 text-xs text-text-secondary">
                          {formatRelativeTimestamp(monitor.lastCheckedAt)}
                        </td>
                        <td className="px-5 py-3.5 text-right font-mono text-xs font-medium tabular-nums text-text-primary">
                          {monitor.uptimePercent === null
                            ? '—'
                            : `${monitor.uptimePercent.toFixed(2)}%`}
                        </td>
                      </tr>
                    )
                  })
                )}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </section>
  )
}
