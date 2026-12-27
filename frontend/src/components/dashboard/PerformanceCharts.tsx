import { Activity, Gauge } from 'lucide-react'
import {
  Area,
  AreaChart,
  CartesianGrid,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import { TIME_RANGE_OPTIONS } from '../../services'
import type { ResponseTimeDataPoint, TimeRange, UptimeDataPoint } from '../../types'
import { Card, EmptyState, ErrorState, Skeleton, TimeRangeSelector } from '../ui'

interface PerformanceChartsProps {
  range: TimeRange
  onRangeChange: (range: TimeRange) => void
  uptimeHistory: UptimeDataPoint[]
  responseTimeHistory: ResponseTimeDataPoint[]
  isLoading: boolean
  isError: boolean
  errorMessage?: string
  onRetry: () => void
  isRetrying: boolean
}

function getRangeLabel(range: TimeRange): string {
  return TIME_RANGE_OPTIONS.find((item) => item.value === range)?.label ?? range
}

export function PerformanceCharts({
  range,
  onRangeChange,
  uptimeHistory,
  responseTimeHistory,
  isLoading,
  isError,
  errorMessage,
  onRetry,
  isRetrying,
}: PerformanceChartsProps) {
  const rangeLabel = getRangeLabel(range)

  return (
    <section aria-label="Performance metrics" className="space-y-4">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 className="text-base font-semibold tracking-tight text-text-primary">
            Performance Overview
          </h2>
          <p className="mt-0.5 text-xs text-text-secondary sm:text-sm">
            Historical availability and response latency across the last {rangeLabel}.
          </p>
        </div>

        <TimeRangeSelector value={range} onChange={onRangeChange} />
      </div>

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <Card className="flex flex-col gap-4 p-5">
          <div className="flex items-start justify-between gap-3">
            <div>
              <h3 className="text-sm font-semibold text-text-primary">Uptime History</h3>
              <p className="mt-0.5 text-xs text-text-muted">
                Percentage availability ({rangeLabel})
              </p>
            </div>
            <span className="rounded-lg border border-border bg-bg-subtle px-2 py-1 font-mono text-[11px] text-text-muted">
              %
            </span>
          </div>

          {isLoading ? (
            <div className="space-y-3 pt-2">
              <Skeleton className="h-52 w-full rounded-xl" />
              <div className="flex justify-between">
                <Skeleton className="h-3 w-14" />
                <Skeleton className="h-3 w-14" />
                <Skeleton className="h-3 w-14" />
              </div>
            </div>
          ) : isError ? (
            <ErrorState
              title="Unable to load uptime history"
              message={errorMessage ?? 'An unexpected error occurred.'}
              onRetry={onRetry}
              isRetrying={isRetrying}
            />
          ) : uptimeHistory.length === 0 ? (
            <EmptyState
              compact
              icon={Activity}
              title="No uptime history yet"
              description={`Availability data for the last ${rangeLabel} will render here once monitors begin recording checks.`}
              className="min-h-56"
            />
          ) : (
            <div className="h-56 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <AreaChart
                  data={uptimeHistory}
                  margin={{ top: 8, right: 8, left: -16, bottom: 0 }}
                >
                  <CartesianGrid
                    strokeDasharray="3 3"
                    stroke="var(--color-border)"
                    vertical={false}
                  />
                  <XAxis
                    dataKey="label"
                    tick={{ fill: 'var(--color-text-muted)', fontSize: 11 }}
                    axisLine={false}
                    tickLine={false}
                  />
                  <YAxis
                    domain={[0, 100]}
                    tick={{ fill: 'var(--color-text-muted)', fontSize: 11 }}
                    axisLine={false}
                    tickLine={false}
                    tickFormatter={(value: number) => `${value}%`}
                  />
                  <Tooltip
                    contentStyle={{
                      backgroundColor: 'var(--color-surface)',
                      borderColor: 'var(--color-border)',
                      borderRadius: '0.75rem',
                      color: 'var(--color-text-primary)',
                      fontSize: '0.75rem',
                    }}
                    formatter={(value) => [`${Number(value).toFixed(2)}%`, 'Uptime']}
                  />
                  <Area
                    type="monotone"
                    dataKey="uptimePercent"
                    stroke="var(--color-accent)"
                    strokeWidth={2}
                    fill="var(--color-accent-soft)"
                  />
                </AreaChart>
              </ResponsiveContainer>
            </div>
          )}
        </Card>

        <Card className="flex flex-col gap-4 p-5">
          <div className="flex items-start justify-between gap-3">
            <div>
              <h3 className="text-sm font-semibold text-text-primary">Response Time</h3>
              <p className="mt-0.5 text-xs text-text-muted">
                Average latency in milliseconds ({rangeLabel})
              </p>
            </div>
            <span className="rounded-lg border border-border bg-bg-subtle px-2 py-1 font-mono text-[11px] text-text-muted">
              ms
            </span>
          </div>

          {isLoading ? (
            <div className="space-y-3 pt-2">
              <Skeleton className="h-52 w-full rounded-xl" />
              <div className="flex justify-between">
                <Skeleton className="h-3 w-14" />
                <Skeleton className="h-3 w-14" />
                <Skeleton className="h-3 w-14" />
              </div>
            </div>
          ) : isError ? (
            <ErrorState
              title="Unable to load response time metrics"
              message={errorMessage ?? 'An unexpected error occurred.'}
              onRetry={onRetry}
              isRetrying={isRetrying}
            />
          ) : responseTimeHistory.length === 0 ? (
            <EmptyState
              compact
              icon={Gauge}
              title="No response time data yet"
              description={`Response latency measurements for the last ${rangeLabel} will appear here once checks run.`}
              className="min-h-56"
            />
          ) : (
            <div className="h-56 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <LineChart
                  data={responseTimeHistory}
                  margin={{ top: 8, right: 8, left: -12, bottom: 0 }}
                >
                  <CartesianGrid
                    strokeDasharray="3 3"
                    stroke="var(--color-border)"
                    vertical={false}
                  />
                  <XAxis
                    dataKey="label"
                    tick={{ fill: 'var(--color-text-muted)', fontSize: 11 }}
                    axisLine={false}
                    tickLine={false}
                  />
                  <YAxis
                    tick={{ fill: 'var(--color-text-muted)', fontSize: 11 }}
                    axisLine={false}
                    tickLine={false}
                    tickFormatter={(value: number) => `${value}ms`}
                  />
                  <Tooltip
                    contentStyle={{
                      backgroundColor: 'var(--color-surface)',
                      borderColor: 'var(--color-border)',
                      borderRadius: '0.75rem',
                      color: 'var(--color-text-primary)',
                      fontSize: '0.75rem',
                    }}
                    formatter={(value) => [`${Number(value)} ms`, 'Latency']}
                  />
                  <Line
                    type="monotone"
                    dataKey="responseTimeMs"
                    stroke="var(--color-accent)"
                    strokeWidth={2}
                    dot={false}
                  />
                </LineChart>
              </ResponsiveContainer>
            </div>
          )}
        </Card>
      </div>
    </section>
  )
}
