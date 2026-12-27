import { AlertTriangle, ChevronRight, RefreshCw } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import {
  Badge,
  Button,
  Card,
  EmptyState,
  ErrorState,
  PaginationControls,
  Skeleton,
  TimeRangeSelector,
} from '../components/ui'
import { useIncidents } from '../hooks'
import type { TimeRange } from '../types'
import { cn, formatApiError, formatDateTime, formatDurationSeconds } from '../utils'

type IncidentFilter = 'all' | 'open' | 'resolved'

const incidentFilters: ReadonlyArray<{ value: IncidentFilter; label: string }> = [
  { value: 'all', label: 'All' },
  { value: 'open', label: 'Open' },
  { value: 'resolved', label: 'Resolved' },
]

export function IncidentsPage() {
  const [filter, setFilter] = useState<IncidentFilter>('all')
  const [range, setRange] = useState<TimeRange>('30d')
  const [page, setPage] = useState(1)

  const {
    data: incidentsResponse,
    isPending,
    isFetching,
    isError,
    error,
    refetch,
  } = useIncidents({
    page,
    perPage: 20,
    status: filter,
    range,
  })

  const incidents = incidentsResponse?.data ?? []
  const meta = incidentsResponse?.meta
  const openCount = meta?.open_incidents ?? 0

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <div className="flex flex-wrap items-center gap-2.5">
            <h1 className="text-2xl font-bold tracking-tight text-text-primary">
              Incidents
            </h1>
            <Badge tone={openCount > 0 ? 'error' : 'neutral'} showDot={openCount > 0}>
              {openCount} open
            </Badge>
          </div>
          <p className="mt-1 text-sm text-text-secondary">
            Review detected outages, failure causes, and recovery durations across all
            monitors.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2.5">
          <Button
            variant="secondary"
            size="sm"
            onClick={() => void refetch()}
            disabled={isFetching}
          >
            <RefreshCw
              className={isFetching ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'}
              aria-hidden="true"
            />
            <span>Refresh</span>
          </Button>
          <TimeRangeSelector
            value={range}
            onChange={(nextRange) => {
              setRange(nextRange)
              setPage(1)
            }}
          />
        </div>
      </div>

      <Card padded={false} className="overflow-hidden">
        <div className="flex items-center justify-between border-b border-border px-4 py-3.5 sm:px-5">
          <div
            role="group"
            aria-label="Filter incidents by status"
            className="inline-flex flex-wrap items-center gap-1 rounded-xl border border-border bg-bg-subtle p-1"
          >
            {incidentFilters.map((option) => {
              const isActive = filter === option.value
              const count =
                option.value === 'open'
                  ? meta?.open_incidents
                  : option.value === 'resolved'
                    ? meta?.resolved_incidents
                    : meta
                      ? meta.open_incidents + meta.resolved_incidents
                      : undefined

              return (
                <button
                  key={option.value}
                  type="button"
                  onClick={() => {
                    setFilter(option.value)
                    setPage(1)
                  }}
                  aria-pressed={isActive}
                  className={cn(
                    'cursor-pointer rounded-lg px-2.5 py-1 text-xs font-medium transition-colors',
                    isActive
                      ? 'bg-surface text-text-primary shadow-surface-sm'
                      : 'text-text-secondary hover:text-text-primary',
                  )}
                >
                  <span>{option.label}</span>
                  {typeof count === 'number' && (
                    <span className="ml-1.5 tabular-nums text-text-muted">{count}</span>
                  )}
                </button>
              )
            })}
          </div>
        </div>

        {isError ? (
          <div className="p-5">
            <ErrorState
              title="Unable to load incidents"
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
                className="flex items-center justify-between py-4 first:pt-0 last:pb-0"
              >
                <div className="space-y-2">
                  <Skeleton className="h-4 w-48" />
                  <Skeleton className="h-3.5 w-64" />
                </div>
                <Skeleton className="h-5 w-20 rounded-full" />
              </div>
            ))}
          </div>
        ) : incidents.length === 0 ? (
          <div className="p-5">
            <EmptyState
              icon={AlertTriangle}
              title="No incidents recorded"
              description="When a monitored website fails two consecutive checks, an incident timeline with start time, error details, and recovery duration will appear here."
            />
          </div>
        ) : (
          <>
            <ul className="divide-y divide-border">
              {incidents.map((incident) => (
                <li key={incident.id}>
                  <Link
                    to={`/incidents/${incident.id}`}
                    className="flex flex-col gap-3 px-4 py-4 transition-colors hover:bg-surface-hover sm:flex-row sm:items-center sm:justify-between sm:px-5"
                  >
                    <div className="min-w-0 space-y-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <Badge tone={incident.status === 'open' ? 'error' : 'ok'} showDot>
                          {incident.status === 'open' ? 'Open' : 'Resolved'}
                        </Badge>
                        {incident.source_type === 'heartbeat' && (
                          <Badge tone="neutral">Heartbeat</Badge>
                        )}
                        <p className="truncate text-sm font-semibold text-text-primary">
                          {incident.title}
                        </p>
                      </div>
                      <p className="truncate text-xs text-text-secondary">
                        {incident.description ??
                          (incident.source_type === 'heartbeat'
                            ? 'Expected external heartbeat was missed.'
                            : 'Consecutive monitoring checks failed.')}
                      </p>
                      {incident.monitor?.url && (
                        <p className="truncate font-mono text-[11px] text-text-muted">
                          {incident.monitor.url}
                        </p>
                      )}
                      {incident.heartbeat_monitor && (
                        <p className="truncate font-mono text-[11px] text-text-muted">
                          Heartbeat: {incident.heartbeat_monitor.name} (
                          {incident.heartbeat_monitor.public_id})
                        </p>
                      )}
                    </div>

                    <div className="flex shrink-0 items-center justify-between gap-4 sm:justify-end">
                      <div className="space-y-0.5 text-left text-xs sm:text-right">
                        <p className="font-medium tabular-nums text-text-primary">
                          Duration: {formatDurationSeconds(incident.duration_seconds)}
                        </p>
                        <p className="text-text-muted">
                          Started {formatDateTime(incident.started_at)}
                        </p>
                      </div>
                      <ChevronRight
                        className="h-4 w-4 shrink-0 text-text-muted"
                        aria-hidden="true"
                      />
                    </div>
                  </Link>
                </li>
              ))}
            </ul>

            {meta && (
              <PaginationControls
                currentPage={meta.current_page}
                lastPage={meta.last_page}
                total={meta.total}
                from={meta.from}
                to={meta.to}
                onPageChange={setPage}
                itemLabel="incidents"
              />
            )}
          </>
        )}
      </Card>
    </div>
  )
}
