import { History, RefreshCw } from 'lucide-react'
import { useState } from 'react'
import { useSearchParams } from 'react-router'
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
import { useAllChecks, useMonitors } from '../hooks'
import { TIME_RANGE_OPTIONS } from '../services'
import type { TimeRange } from '../types'
import { cn, formatApiError, formatDateTime } from '../utils'

type CheckStatusFilter = 'all' | 'up' | 'down'

const statusFilters: ReadonlyArray<{ value: CheckStatusFilter; label: string }> = [
  { value: 'all', label: 'All' },
  { value: 'up', label: 'Up' },
  { value: 'down', label: 'Down' },
]

export function HistoryPage() {
  const [searchParams, setSearchParams] = useSearchParams()
  const initialMonitorParam = searchParams.get('monitor_id')
  const initialMonitorId =
    initialMonitorParam && /^\d+$/.test(initialMonitorParam)
      ? Number(initialMonitorParam)
      : null

  const [range, setRange] = useState<TimeRange>('24h')
  const [statusFilter, setStatusFilter] = useState<CheckStatusFilter>('all')
  const [monitorId, setMonitorId] = useState<number | null>(initialMonitorId)
  const [page, setPage] = useState(1)

  const { data: monitorsData } = useMonitors({ page: 1, perPage: 50 })
  const {
    data: checksResponse,
    isPending,
    isFetching,
    isError,
    error,
    refetch,
  } = useAllChecks({
    page,
    perPage: 20,
    monitorId,
    status: statusFilter,
    range,
  })

  const checks = checksResponse?.data ?? []
  const meta = checksResponse?.meta
  const rangeLabel =
    TIME_RANGE_OPTIONS.find((item) => item.value === range)?.label ?? range

  function handleMonitorChange(value: string) {
    const parsed = value === '' ? null : Number(value)
    setMonitorId(parsed)
    setPage(1)

    const nextParams = new URLSearchParams(searchParams)
    if (parsed !== null) {
      nextParams.set('monitor_id', String(parsed))
    } else {
      nextParams.delete('monitor_id')
    }
    setSearchParams(nextParams, { replace: true })
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-text-primary">
            Monitoring History
          </h1>
          <p className="mt-1 text-sm text-text-secondary">
            Inspect recorded HTTP check executions, status codes, latency, and errors.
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
        <div className="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="w-full sm:max-w-xs">
            <select
              aria-label="Filter history by monitor"
              value={monitorId ?? ''}
              onChange={(event) => handleMonitorChange(event.target.value)}
              className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary transition-colors focus:border-accent focus:bg-surface"
            >
              <option value="">All monitors</option>
              {(monitorsData?.data ?? []).map((monitor) => (
                <option key={monitor.id} value={monitor.id}>
                  {monitor.name}
                </option>
              ))}
            </select>
          </div>

          <div
            role="group"
            aria-label="Filter checks by status"
            className="inline-flex flex-wrap items-center gap-1 self-start rounded-xl border border-border bg-bg-subtle p-1 sm:self-auto"
          >
            {statusFilters.map((option) => {
              const isActive = statusFilter === option.value
              return (
                <button
                  key={option.value}
                  type="button"
                  onClick={() => {
                    setStatusFilter(option.value)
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
                  {option.label}
                </button>
              )
            })}
          </div>
        </div>

        {isError ? (
          <div className="p-5">
            <ErrorState
              title="Unable to load monitoring history"
              message={formatApiError(error)}
              onRetry={() => void refetch()}
              isRetrying={isFetching}
            />
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full min-w-[640px] border-collapse text-left text-sm">
                <thead>
                  <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                    <th scope="col" className="px-5 py-3">
                      Timestamp
                    </th>
                    <th scope="col" className="px-4 py-3">
                      Monitor
                    </th>
                    <th scope="col" className="px-4 py-3">
                      Status
                    </th>
                    <th scope="col" className="px-4 py-3">
                      HTTP Code
                    </th>
                    <th scope="col" className="px-4 py-3 text-right">
                      Response Time
                    </th>
                    <th scope="col" className="px-5 py-3">
                      Details
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {isPending ? (
                    Array.from({ length: 4 }).map((_, index) => (
                      <tr key={index}>
                        <td className="px-5 py-3.5">
                          <Skeleton className="h-4 w-32" />
                        </td>
                        <td className="px-4 py-3.5">
                          <Skeleton className="h-4 w-36" />
                        </td>
                        <td className="px-4 py-3.5">
                          <Skeleton className="h-5 w-16 rounded-full" />
                        </td>
                        <td className="px-4 py-3.5">
                          <Skeleton className="h-4 w-12" />
                        </td>
                        <td className="px-4 py-3.5">
                          <Skeleton className="ml-auto h-4 w-14" />
                        </td>
                        <td className="px-5 py-3.5">
                          <Skeleton className="h-4 w-40" />
                        </td>
                      </tr>
                    ))
                  ) : checks.length === 0 ? (
                    <tr>
                      <td colSpan={6} className="p-5">
                        <EmptyState
                          icon={History}
                          title="No check history yet"
                          description={`No check executions were recorded in the last ${rangeLabel} matching your filters.`}
                        />
                      </td>
                    </tr>
                  ) : (
                    checks.map((check) => (
                      <tr
                        key={check.id}
                        className="transition-colors hover:bg-surface-hover"
                      >
                        <td className="px-5 py-3.5 text-xs whitespace-nowrap text-text-secondary">
                          {formatDateTime(check.checked_at)}
                        </td>
                        <td className="px-4 py-3.5">
                          <p className="font-medium text-text-primary">
                            {check.monitor?.name ?? `Monitor #${check.monitor_id}`}
                          </p>
                          {check.monitor?.url && (
                            <p className="font-mono text-[11px] text-text-muted">
                              {check.monitor.url}
                            </p>
                          )}
                        </td>
                        <td className="px-4 py-3.5 whitespace-nowrap">
                          <Badge tone={check.status === 'up' ? 'ok' : 'error'} showDot>
                            {check.status === 'up' ? 'Up' : 'Down'}
                          </Badge>
                        </td>
                        <td className="px-4 py-3.5 font-mono text-xs text-text-primary">
                          {check.http_status_code ?? '—'}
                        </td>
                        <td className="px-4 py-3.5 text-right font-mono text-xs tabular-nums text-text-primary">
                          {check.response_time_ms !== null
                            ? `${check.response_time_ms} ms`
                            : '—'}
                        </td>
                        <td className="max-w-xs px-5 py-3.5 text-xs text-text-secondary">
                          <span className="line-clamp-2">
                            {check.error_message ??
                              'Response matched expected status codes'}
                          </span>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>

            {meta && (
              <PaginationControls
                currentPage={meta.current_page}
                lastPage={meta.last_page}
                total={meta.total}
                from={meta.from}
                to={meta.to}
                onPageChange={setPage}
                itemLabel="checks"
              />
            )}
          </>
        )}
      </Card>
    </div>
  )
}
