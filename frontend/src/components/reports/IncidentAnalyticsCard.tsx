import { AlertTriangle } from 'lucide-react'
import { Link } from 'react-router'
import type { ReportIncidentAnalytics } from '../../types'
import { formatDurationSeconds } from '../../utils'
import { Badge, Card, EmptyState, Skeleton } from '../ui'

interface IncidentAnalyticsCardProps {
  incidents?: ReportIncidentAnalytics
  isLoading: boolean
  showBreakdowns?: boolean
}

export function IncidentAnalyticsCard({
  incidents,
  isLoading,
  showBreakdowns = true,
}: IncidentAnalyticsCardProps) {
  if (isLoading || !incidents) {
    return (
      <Card className="space-y-4 p-5">
        <Skeleton className="h-5 w-44" />
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
          <Skeleton className="h-16 w-full rounded-xl" />
          <Skeleton className="h-16 w-full rounded-xl" />
          <Skeleton className="h-16 w-full rounded-xl" />
          <Skeleton className="h-16 w-full rounded-xl" />
        </div>
      </Card>
    )
  }

  return (
    <Card className="space-y-5 p-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-base font-semibold text-text-primary">
            Incident Analytics
          </h2>
          <p className="mt-0.5 text-xs text-text-muted">
            Outage frequency, downtime duration, and reliability hotspots
          </p>
        </div>

        <div className="flex items-center gap-2">
          {incidents.open_incidents > 0 && (
            <Badge tone="error" showDot>
              {incidents.open_incidents} ongoing
            </Badge>
          )}
          <Badge tone="neutral">{incidents.resolved_incidents} resolved</Badge>
        </div>
      </div>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Total Downtime</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
            {formatDurationSeconds(incidents.total_downtime_seconds)}
          </p>
        </div>

        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Average Outage</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
            {formatDurationSeconds(incidents.average_downtime_seconds)}
          </p>
        </div>

        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Longest Outage</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
            {formatDurationSeconds(incidents.longest_downtime_seconds)}
          </p>
        </div>

        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Incident Frequency</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
            {incidents.incident_frequency_per_day.toFixed(2)}/day
          </p>
        </div>
      </div>

      {showBreakdowns && (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          <div className="rounded-xl border border-border p-4">
            <h3 className="text-xs font-semibold uppercase tracking-wider text-text-muted">
              Most Unreliable Monitors
            </h3>
            {incidents.most_unreliable_monitors.length === 0 ? (
              <EmptyState
                compact
                icon={AlertTriangle}
                title="No incidents in range"
                description="No monitors experienced downtime incidents during this window."
                className="mt-3"
              />
            ) : (
              <ul className="mt-3 divide-y divide-border">
                {incidents.most_unreliable_monitors.slice(0, 5).map((item) => (
                  <li
                    key={item.monitor_id}
                    className="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                  >
                    <div className="min-w-0">
                      <Link
                        to={`/reports/monitors/${item.monitor_id}`}
                        className="block truncate text-sm font-medium text-text-primary hover:text-accent"
                      >
                        {item.name}
                      </Link>
                      <p className="truncate text-xs text-text-muted">
                        {formatDurationSeconds(item.total_downtime_seconds)} downtime
                      </p>
                    </div>
                    <Badge tone="error" className="shrink-0">
                      {item.incident_count}{' '}
                      {item.incident_count === 1 ? 'incident' : 'incidents'}
                    </Badge>
                  </li>
                ))}
              </ul>
            )}
          </div>

          <div className="rounded-xl border border-border p-4">
            <h3 className="text-xs font-semibold uppercase tracking-wider text-text-muted">
              Highest Failure Counts
            </h3>
            {incidents.highest_failure_monitors.length === 0 ? (
              <EmptyState
                compact
                icon={AlertTriangle}
                title="Zero failed checks"
                description="No failed monitoring checks occurred during this window."
                className="mt-3"
              />
            ) : (
              <ul className="mt-3 divide-y divide-border">
                {incidents.highest_failure_monitors.slice(0, 5).map((item) => (
                  <li
                    key={item.monitor_id}
                    className="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                  >
                    <div className="min-w-0">
                      <Link
                        to={`/reports/monitors/${item.monitor_id}`}
                        className="block truncate text-sm font-medium text-text-primary hover:text-accent"
                      >
                        {item.name}
                      </Link>
                      <p className="truncate text-xs text-text-muted">
                        {item.failed_checks} failed of {item.total_checks} checks
                      </p>
                    </div>
                    <Badge tone="pending" className="shrink-0">
                      {item.failed_checks} fails
                    </Badge>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </div>
      )}
    </Card>
  )
}
