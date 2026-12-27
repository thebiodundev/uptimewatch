import {
  Activity,
  AlertTriangle,
  Gauge,
  SlidersHorizontal,
  TrendingUp,
  X,
} from 'lucide-react'
import { useState } from 'react'
import {
  CartesianGrid,
  Legend,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import { AdvancedMonitoringNav } from '../components/advanced-monitoring/AdvancedMonitoringNav'
import { Button, Card, Skeleton } from '../components/ui'
import { useAdvancedMonitoringMutations, usePerformanceIntelligence } from '../hooks'
import type { PerformanceMonitorRow } from '../types'

const RANGE_OPTIONS: Array<{ value: '24h' | '7d' | '30d'; label: string }> = [
  { value: '24h', label: 'Last 24h' },
  { value: '7d', label: 'Last 7d' },
  { value: '30d', label: 'Last 30d' },
]

export function PerformanceIntelligencePage() {
  const [range, setRange] = useState<'24h' | '7d' | '30d'>('24h')
  const [monitorId, setMonitorId] = useState<number | null>(null)
  const [editingMonitor, setEditingMonitor] = useState<PerformanceMonitorRow | null>(null)
  const [thresholdMs, setThresholdMs] = useState('2000')
  const [consecutiveSamples, setConsecutiveSamples] = useState('3')
  const [feedback, setFeedback] = useState<string | null>(null)

  const { data, isLoading, isError, refetch } = usePerformanceIntelligence({
    range,
    monitor_id: monitorId,
  })
  const { updateLatencyThresholds } = useAdvancedMonitoringMutations()

  const openThresholdEditor = (row: PerformanceMonitorRow) => {
    setEditingMonitor(row)
    setThresholdMs(String(row.latency_threshold_ms))
    setConsecutiveSamples(String(row.latency_consecutive_threshold))
  }

  const handleSaveThresholds = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!editingMonitor) return
    setFeedback(null)
    try {
      const res = await updateLatencyThresholds.mutateAsync({
        monitorId: editingMonitor.monitor_id,
        latency_threshold_ms: Number.parseInt(thresholdMs, 10) || 2000,
        latency_consecutive_threshold: Number.parseInt(consecutiveSamples, 10) || 3,
      })
      setFeedback(`${editingMonitor.name}: ${res.message}`)
      setEditingMonitor(null)
    } catch {
      setFeedback('Failed to update latency thresholds.')
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 className="text-lg font-semibold text-text-primary">
            Response-Time Intelligence
          </h2>
          <p className="text-sm text-text-muted">
            Analyze P50, P95, and P99 latency trends, period deltas, sudden spikes, and
            sustained degradation thresholds.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <div className="inline-flex rounded-lg border border-border bg-surface p-0.5">
            {RANGE_OPTIONS.map((opt) => (
              <button
                key={opt.value}
                type="button"
                onClick={() => setRange(opt.value)}
                className={`rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                  range === opt.value
                    ? 'bg-accent text-accent-contrast'
                    : 'text-text-muted hover:text-text-primary'
                }`}
              >
                {opt.label}
              </button>
            ))}
          </div>
          {monitorId !== null && (
            <Button variant="secondary" size="sm" onClick={() => setMonitorId(null)}>
              All Monitors
            </Button>
          )}
        </div>
      </div>

      <AdvancedMonitoringNav />

      {feedback && (
        <div className="flex items-center justify-between rounded-lg border border-border bg-bg-subtle px-4 py-2.5 text-xs text-text-primary">
          <span>{feedback}</span>
          <button
            type="button"
            onClick={() => setFeedback(null)}
            aria-label="Dismiss message"
          >
            <X className="h-3.5 w-3.5 text-text-muted" />
          </button>
        </div>
      )}

      {isError && (
        <Card className="p-5">
          <div className="flex items-center justify-between gap-3">
            <p className="text-sm text-status-error">
              Failed to load response-time intelligence data.
            </p>
            <Button variant="secondary" size="sm" onClick={() => void refetch()}>
              Retry
            </Button>
          </div>
        </Card>
      )}

      {isLoading || !data ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {Array.from({ length: 4 }).map((_, i) => (
            <Card key={i} className="p-5">
              <Skeleton className="h-4 w-24" />
              <Skeleton className="mt-3 h-8 w-20" />
            </Card>
          ))}
        </div>
      ) : (
        <>
          {/* KPI Summary */}
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card className="p-5">
              <div className="flex items-center justify-between">
                <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                  Average / P50
                </span>
                <Gauge className="h-4 w-4 text-text-muted" />
              </div>
              <p className="mt-2 text-2xl font-semibold text-text-primary">
                {data.summary.avg_ms !== null ? `${data.summary.avg_ms} ms` : 'No data'}
              </p>
              <p className="mt-1 text-xs text-text-muted">
                P50: {data.summary.p50_ms !== null ? `${data.summary.p50_ms} ms` : '—'} ·{' '}
                {data.summary.samples} samples
              </p>
            </Card>

            <Card className="p-5">
              <div className="flex items-center justify-between">
                <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                  P95 / P99 Tail
                </span>
                <Activity className="h-4 w-4 text-text-muted" />
              </div>
              <p className="mt-2 text-2xl font-semibold text-text-primary">
                {data.summary.p95_ms !== null ? `${data.summary.p95_ms} ms` : '—'}
              </p>
              <p className="mt-1 text-xs text-text-muted">
                P99:{' '}
                {data.summary.p99_ms !== null
                  ? `${data.summary.p99_ms} ms`
                  : 'Need ≥5 samples'}{' '}
                · Max: {data.summary.max_ms !== null ? `${data.summary.max_ms} ms` : '—'}
              </p>
            </Card>

            <Card className="p-5">
              <div className="flex items-center justify-between">
                <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                  vs Previous Period
                </span>
                <TrendingUp className="h-4 w-4 text-text-muted" />
              </div>
              <p className="mt-2 text-2xl font-semibold text-text-primary">
                {data.summary.delta_percent !== null
                  ? `${data.summary.delta_percent > 0 ? '+' : ''}${data.summary.delta_percent}%`
                  : '—'}
              </p>
              <p className="mt-1 text-xs text-text-muted">
                Prev avg:{' '}
                {data.summary.previous_avg_ms !== null
                  ? `${data.summary.previous_avg_ms} ms`
                  : 'No baseline'}
              </p>
            </Card>

            <Card className="p-5">
              <div className="flex items-center justify-between">
                <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                  Degraded / Spikes
                </span>
                <AlertTriangle className="h-4 w-4 text-status-pending" />
              </div>
              <p className="mt-2 text-2xl font-semibold text-text-primary">
                {data.summary.slow_monitors_count} / {data.summary.spike_monitors_count}
              </p>
              <p className="mt-1 text-xs text-text-muted">
                Slow monitors · Sudden latency spikes
              </p>
            </Card>
          </div>

          {/* Historical Latency Percentiles Chart */}
          <Card className="p-5">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
              <div>
                <h3 className="text-sm font-semibold text-text-primary">
                  Latency Percentile Trend (Avg, P50, P95, P99)
                </h3>
                <p className="text-xs text-text-muted">
                  Computed from real monitoring checks without interpolating missing
                  intervals.
                </p>
              </div>
            </div>

            {data.series.length === 0 ? (
              <div className="flex flex-col items-center justify-center py-14 text-center">
                <Activity className="h-8 w-8 text-text-muted" />
                <p className="mt-2 text-sm font-medium text-text-primary">
                  No response-time samples in this window
                </p>
                <p className="mt-1 text-xs text-text-muted">
                  Run website checks to populate real latency percentiles and historical
                  charts.
                </p>
              </div>
            ) : (
              <div className="mt-4 h-72 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={data.series}>
                    <CartesianGrid strokeDasharray="3 3" stroke="var(--color-border)" />
                    <XAxis dataKey="label" tick={{ fontSize: 11 }} />
                    <YAxis unit="ms" tick={{ fontSize: 11 }} />
                    <Tooltip />
                    <Legend />
                    <Line
                      type="monotone"
                      dataKey="avg_ms"
                      name="Avg (ms)"
                      stroke="#3b82f6"
                      strokeWidth={2}
                      dot={false}
                    />
                    <Line
                      type="monotone"
                      dataKey="p50_ms"
                      name="P50 (ms)"
                      stroke="#10b981"
                      strokeWidth={1.5}
                      dot={false}
                    />
                    <Line
                      type="monotone"
                      dataKey="p95_ms"
                      name="P95 (ms)"
                      stroke="#f59e0b"
                      strokeWidth={1.5}
                      dot={false}
                    />
                    <Line
                      type="monotone"
                      dataKey="p99_ms"
                      name="P99 (ms)"
                      stroke="#ef4444"
                      strokeWidth={1.5}
                      dot={false}
                    />
                  </LineChart>
                </ResponsiveContainer>
              </div>
            )}
          </Card>

          {/* Per-Monitor Latency Intelligence & Threshold Controls */}
          <Card className="overflow-hidden">
            <div className="border-b border-border px-5 py-3.5">
              <h3 className="text-sm font-semibold text-text-primary">
                Monitor Latency Breakdown &amp; Alert Thresholds
              </h3>
            </div>
            {data.monitors.length === 0 ? (
              <div className="p-8 text-center text-xs text-text-muted">
                No website monitors configured yet.
              </div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full min-w-[820px] text-left text-sm">
                  <thead className="border-b border-border bg-bg-subtle text-xs font-medium text-text-muted">
                    <tr>
                      <th className="px-4 py-3">Monitor</th>
                      <th className="px-4 py-3">Avg / Min / Max</th>
                      <th className="px-4 py-3">P50 / P95 / P99</th>
                      <th className="px-4 py-3">Threshold Rule</th>
                      <th className="px-4 py-3">Condition</th>
                      <th className="px-4 py-3 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {data.monitors.map((m) => (
                      <tr key={m.monitor_id} className="hover:bg-surface-hover">
                        <td className="px-4 py-3">
                          <button
                            type="button"
                            onClick={() =>
                              setMonitorId((prev) =>
                                prev === m.monitor_id ? null : m.monitor_id,
                              )
                            }
                            className="text-left font-medium text-text-primary hover:underline"
                          >
                            {m.name}
                          </button>
                          <p className="text-xs text-text-muted">{m.url}</p>
                        </td>
                        <td className="px-4 py-3 text-xs">
                          <p className="font-medium text-text-primary">
                            {m.avg_ms !== null ? `${m.avg_ms} ms` : 'No checks'}
                          </p>
                          <p className="text-text-muted">
                            {m.min_ms !== null ? `${m.min_ms}–${m.max_ms} ms` : '—'}
                          </p>
                        </td>
                        <td className="px-4 py-3 font-mono text-xs text-text-primary">
                          {m.p50_ms ?? '—'} / {m.p95_ms ?? '—'} / {m.p99_ms ?? '—'} ms
                        </td>
                        <td className="px-4 py-3 text-xs text-text-muted">
                          &ge; {m.latency_threshold_ms} ms ×{' '}
                          {m.latency_consecutive_threshold} checks
                        </td>
                        <td className="px-4 py-3">
                          <div className="flex flex-wrap gap-1.5">
                            {m.is_performance_degraded ? (
                              <span className="rounded-full border border-status-error-border bg-status-error-bg px-2.5 py-0.5 text-[11px] font-medium text-status-error">
                                Sustained Slow
                              </span>
                            ) : m.is_slow ? (
                              <span className="rounded-full border border-status-pending-border bg-status-pending-bg px-2.5 py-0.5 text-[11px] font-medium text-status-pending">
                                Slow Avg
                              </span>
                            ) : (
                              <span className="rounded-full border border-status-ok-border bg-status-ok-bg px-2.5 py-0.5 text-[11px] font-medium text-status-ok">
                                Normal
                              </span>
                            )}
                            {m.has_spike && (
                              <span className="rounded-full border border-status-pending-border bg-status-pending-bg px-2.5 py-0.5 text-[11px] font-medium text-status-pending">
                                Spike
                              </span>
                            )}
                          </div>
                        </td>
                        <td className="px-4 py-3 text-right">
                          <Button
                            variant="secondary"
                            size="sm"
                            onClick={() => openThresholdEditor(m)}
                          >
                            <SlidersHorizontal className="h-3.5 w-3.5" />
                            Threshold
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>
        </>
      )}

      {editingMonitor && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <Card className="w-full max-w-md p-6">
            <div className="flex items-center justify-between border-b border-border pb-3">
              <h3 className="text-base font-semibold text-text-primary">
                Latency Threshold · {editingMonitor.name}
              </h3>
              <button
                type="button"
                onClick={() => setEditingMonitor(null)}
                aria-label="Close modal"
              >
                <X className="h-4 w-4 text-text-muted" />
              </button>
            </div>
            <form
              onSubmit={(e) => void handleSaveThresholds(e)}
              className="mt-4 space-y-4"
            >
              <div>
                <label className="block text-xs font-medium text-text-primary">
                  Slow Latency Threshold (ms)
                </label>
                <input
                  type="number"
                  min={100}
                  max={30000}
                  required
                  value={thresholdMs}
                  onChange={(e) => setThresholdMs(e.target.value)}
                  className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-text-primary">
                  Consecutive Slow Checks Before Alerting
                </label>
                <input
                  type="number"
                  min={1}
                  max={20}
                  required
                  value={consecutiveSamples}
                  onChange={(e) => setConsecutiveSamples(e.target.value)}
                  className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                />
                <p className="mt-1 text-[11px] text-text-muted">
                  Prevents noisy alerts caused by isolated one-off latency spikes.
                </p>
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button
                  variant="secondary"
                  type="button"
                  onClick={() => setEditingMonitor(null)}
                >
                  Cancel
                </Button>
                <Button type="submit" disabled={updateLatencyThresholds.isPending}>
                  Save Threshold
                </Button>
              </div>
            </form>
          </Card>
        </div>
      )}
    </div>
  )
}
