import { Activity, Gauge, TrendingDown, TrendingUp } from 'lucide-react'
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
import type { ReportResponseTimeMetrics, ReportTrends } from '../../types'
import { Badge, Card, EmptyState, Skeleton } from '../ui'

interface ReportChartsSectionProps {
  trends?: ReportTrends
  responseTimes?: ReportResponseTimeMetrics
  rangeLabel: string
  isLoading: boolean
}

export function ReportChartsSection({
  trends,
  responseTimes,
  rangeLabel,
  isLoading,
}: ReportChartsSectionProps) {
  const uptimePoints = trends?.uptime ?? []
  const latencyPoints = trends?.response_times ?? []
  const granularity = trends?.granularity ?? 'daily'

  return (
    <section aria-label="Availability and response time charts" className="space-y-4">
      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        {/* Uptime Trend Chart */}
        <Card className="flex flex-col gap-4 p-5">
          <div className="flex items-start justify-between gap-3">
            <div>
              <h2 className="text-sm font-semibold text-text-primary">Uptime Trend</h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Observed {granularity} availability ({rangeLabel}) — missing buckets are
                never fabricated
              </p>
            </div>
            <span className="rounded-lg border border-border bg-bg-subtle px-2 py-1 font-mono text-[11px] text-text-muted">
              {granularity}
            </span>
          </div>

          {isLoading ? (
            <Skeleton className="h-56 w-full rounded-xl" />
          ) : uptimePoints.length === 0 ? (
            <EmptyState
              compact
              icon={Activity}
              title="No uptime trend data"
              description={`No monitoring checks were recorded during ${rangeLabel}.`}
              className="min-h-56"
            />
          ) : (
            <div className="h-56 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <AreaChart
                  data={uptimePoints}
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
                    dataKey="uptime_percent"
                    stroke="var(--color-accent)"
                    strokeWidth={2}
                    fill="var(--color-accent-soft)"
                  />
                </AreaChart>
              </ResponsiveContainer>
            </div>
          )}
        </Card>

        {/* Response Time Trend & Percentiles */}
        <Card className="flex flex-col gap-4 p-5">
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div>
              <h2 className="text-sm font-semibold text-text-primary">
                Response-Time Analytics
              </h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Average latency ({granularity}) &amp; distribution percentiles
              </p>
            </div>

            {responseTimes && responseTimes.comparison.delta_ms !== null && (
              <Badge
                tone={
                  responseTimes.comparison.direction === 'improved'
                    ? 'ok'
                    : responseTimes.comparison.direction === 'degraded'
                      ? 'error'
                      : 'neutral'
                }
              >
                {responseTimes.comparison.direction === 'improved' ? (
                  <TrendingDown className="h-3 w-3" aria-hidden="true" />
                ) : (
                  <TrendingUp className="h-3 w-3" aria-hidden="true" />
                )}
                <span>
                  {responseTimes.comparison.delta_ms > 0 ? '+' : ''}
                  {responseTimes.comparison.delta_ms} ms vs prior period
                </span>
              </Badge>
            )}
          </div>

          {isLoading ? (
            <Skeleton className="h-56 w-full rounded-xl" />
          ) : latencyPoints.length === 0 ? (
            <EmptyState
              compact
              icon={Gauge}
              title="No response-time measurements"
              description={`Latency statistics will populate once checks with response times complete in ${rangeLabel}.`}
              className="min-h-56"
            />
          ) : (
            <div className="h-56 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <LineChart
                  data={latencyPoints}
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
                    formatter={(value) => [`${Number(value)} ms`, 'Avg Latency']}
                  />
                  <Line
                    type="monotone"
                    dataKey="average_ms"
                    stroke="var(--color-accent)"
                    strokeWidth={2}
                    dot={false}
                  />
                </LineChart>
              </ResponsiveContainer>
            </div>
          )}

          {responseTimes && !isLoading && (
            <div className="grid grid-cols-3 gap-2 border-t border-border pt-3 sm:grid-cols-6">
              {[
                { label: 'Average', value: responseTimes.average_ms },
                { label: 'Min', value: responseTimes.min_ms },
                { label: 'Median', value: responseTimes.median_ms },
                {
                  label: 'P95',
                  value: responseTimes.p95_ms,
                  hint:
                    responseTimes.p95_ms === null
                      ? `Needs ≥${responseTimes.p95_min_samples} samples`
                      : undefined,
                },
                {
                  label: 'P99',
                  value: responseTimes.p99_ms,
                  hint:
                    responseTimes.p99_ms === null
                      ? `Needs ≥${responseTimes.p99_min_samples} samples`
                      : undefined,
                },
                { label: 'Max', value: responseTimes.max_ms },
              ].map((stat) => (
                <div
                  key={stat.label}
                  className="rounded-lg border border-border bg-bg-subtle px-2.5 py-2"
                  title={stat.hint}
                >
                  <p className="text-[11px] text-text-muted">{stat.label}</p>
                  <p className="mt-0.5 font-mono text-xs font-semibold tabular-nums text-text-primary">
                    {stat.value !== null ? `${stat.value} ms` : '—'}
                  </p>
                </div>
              ))}
            </div>
          )}
        </Card>
      </div>
    </section>
  )
}
