import { AlertTriangle, ArrowUpRight } from 'lucide-react'
import { Link } from 'react-router'
import type { IncidentSummary } from '../../types'
import { formatRelativeTimestamp } from '../../utils'
import { Badge, Card, EmptyState, ErrorState, Skeleton } from '../ui'

interface RecentIncidentsCardProps {
  incidents: IncidentSummary[]
  isLoading: boolean
  isError: boolean
  errorMessage?: string
  onRetry: () => void
  isRetrying: boolean
}

export function RecentIncidentsCard({
  incidents,
  isLoading,
  isError,
  errorMessage,
  onRetry,
  isRetrying,
}: RecentIncidentsCardProps) {
  return (
    <Card className="flex flex-col gap-4 p-5">
      <div className="flex items-center justify-between gap-3">
        <div>
          <h2 className="text-sm font-semibold text-text-primary">Recent Incidents</h2>
          <p className="mt-0.5 text-xs text-text-muted">
            Latest detected downtime and recovery events
          </p>
        </div>

        <Link
          to="/incidents"
          className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-accent transition-colors hover:text-accent-hover"
        >
          <span>View all</span>
          <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
        </Link>
      </div>

      {isLoading ? (
        <div className="space-y-3">
          {Array.from({ length: 3 }).map((_, index) => (
            <div
              key={index}
              className="flex items-center justify-between rounded-xl border border-border p-3.5"
            >
              <div className="space-y-2">
                <Skeleton className="h-4 w-36" />
                <Skeleton className="h-3 w-48" />
              </div>
              <Skeleton className="h-5 w-16 rounded-full" />
            </div>
          ))}
        </div>
      ) : isError ? (
        <ErrorState
          title="Unable to load recent incidents"
          message={errorMessage ?? 'An unexpected error occurred.'}
          onRetry={onRetry}
          isRetrying={isRetrying}
        />
      ) : incidents.length === 0 ? (
        <EmptyState
          compact
          icon={AlertTriangle}
          title="No incidents recorded"
          description="Downtime detections, outage durations, and automatic recovery events will appear here."
        />
      ) : (
        <ul className="divide-y divide-border rounded-xl border border-border">
          {incidents.map((incident) => (
            <li key={incident.id}>
              <Link
                to={`/incidents/${incident.id}`}
                className="flex flex-col gap-2 px-4 py-3 transition-colors hover:bg-surface-hover sm:flex-row sm:items-center sm:justify-between"
              >
                <div className="min-w-0">
                  <p className="truncate text-sm font-medium text-text-primary">
                    {incident.monitorName}
                  </p>
                  <p className="mt-0.5 truncate text-xs text-text-secondary">
                    {incident.summary}
                  </p>
                </div>
                <div className="flex shrink-0 items-center gap-2.5">
                  <span className="text-xs text-text-muted">
                    {formatRelativeTimestamp(incident.startedAt)}
                  </span>
                  <Badge tone={incident.status === 'ongoing' ? 'error' : 'ok'} showDot>
                    {incident.status === 'ongoing' ? 'Open' : 'Resolved'}
                  </Badge>
                </div>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}
