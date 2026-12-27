import {
  Activity,
  AlertCircle,
  AlertTriangle,
  ArrowUpRight,
  CheckCircle2,
  Gauge,
  Globe,
  HeartPulse,
  Radar,
  X,
  XCircle,
} from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import {
  IncidentAnalyticsCard,
  ReportChartsSection,
  ReportFilterBar,
  SlaTrackingCard,
} from '../components/reports'
import { Badge, Card, EmptyState, ErrorState, Skeleton } from '../components/ui'
import { useMonitors, useReportOverview, useUpdateGlobalSla } from '../hooks'
import { downloadReportCsv, downloadReportPdf } from '../services'
import type { CsvExportType, ReportFilterParams, ReportRangePreset } from '../types'
import { cn, formatApiError, formatDurationSeconds } from '../utils'

function defaultDateString(daysAgo: number): string {
  const date = new Date(Date.now() - daysAgo * 86_400_000)
  return date.toISOString().slice(0, 10)
}

interface BannerState {
  tone: 'ok' | 'error'
  message: string
}

export function ReportsPage() {
  const [range, setRange] = useState<ReportRangePreset>('30d')
  const [fromDate, setFromDate] = useState<string>(() => defaultDateString(30))
  const [toDate, setToDate] = useState<string>(() => defaultDateString(0))
  const [selectedMonitorId, setSelectedMonitorId] = useState<number | null>(null)
  const [csvType, setCsvType] = useState<CsvExportType>('monitors')
  const [isExportingPdf, setIsExportingPdf] = useState(false)
  const [isExportingCsv, setIsExportingCsv] = useState(false)
  const [banner, setBanner] = useState<BannerState | null>(null)

  const dateError =
    range === 'custom' && (!fromDate || !toDate)
      ? 'Select both a start date and an end date.'
      : range === 'custom' && fromDate > toDate
        ? 'The start date must be before or equal to the end date.'
        : null

  const filterParams: ReportFilterParams = {
    range,
    ...(range === 'custom' ? { from: fromDate, to: toDate } : {}),
    monitorId: selectedMonitorId,
  }

  const { data: monitorsResponse } = useMonitors({ page: 1, perPage: 50, status: 'all' })
  const {
    data: reportResponse,
    isPending,
    isFetching,
    isError,
    error,
    refetch,
  } = useReportOverview(filterParams)

  const updateGlobalSlaMutation = useUpdateGlobalSla()

  const report = reportResponse?.data
  const monitorsList = monitorsResponse?.data ?? []
  const rangeLabel = report?.meta.range.label ?? 'selected period'

  async function handleExportPdf() {
    if (dateError || isExportingPdf) {
      return
    }
    setBanner(null)
    setIsExportingPdf(true)
    try {
      const result = await downloadReportPdf(filterParams)
      setBanner({
        tone: 'ok',
        message: `Downloaded PDF report (${result.filename}).`,
      })
    } catch (exportError: unknown) {
      setBanner({
        tone: 'error',
        message: formatApiError(exportError),
      })
    } finally {
      setIsExportingPdf(false)
    }
  }

  async function handleExportCsv() {
    if (dateError || isExportingCsv) {
      return
    }
    setBanner(null)
    setIsExportingCsv(true)
    try {
      const result = await downloadReportCsv(csvType, filterParams)
      setBanner({
        tone: 'ok',
        message: `Downloaded CSV export (${result.filename}).`,
      })
    } catch (exportError: unknown) {
      setBanner({
        tone: 'error',
        message: formatApiError(exportError),
      })
    } finally {
      setIsExportingCsv(false)
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-text-primary">Reports</h1>
          <p className="mt-1 text-sm text-text-secondary">
            Real-data availability analytics, latency percentiles, SLA tracking, and
            downloadable PDF &amp; CSV reports.
          </p>
        </div>

        {report && (
          <p className="text-xs text-text-muted">
            Window: {report.meta.range.from_display} → {report.meta.range.to_display}
          </p>
        )}
      </div>

      {banner && (
        <div
          role={banner.tone === 'error' ? 'alert' : 'status'}
          className={cn(
            'flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
            banner.tone === 'ok'
              ? 'border-status-ok-border bg-status-ok-bg text-status-ok'
              : 'border-status-error-border bg-status-error-bg text-status-error',
          )}
        >
          <div className="flex items-start gap-2.5">
            {banner.tone === 'ok' ? (
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            ) : (
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            )}
            <span>{banner.message}</span>
          </div>
          <button
            type="button"
            onClick={() => setBanner(null)}
            aria-label="Dismiss report message"
            className="shrink-0 cursor-pointer rounded-md p-0.5 opacity-75 hover:opacity-100"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
      )}

      <ReportFilterBar
        range={range}
        onRangeChange={setRange}
        fromDate={fromDate}
        toDate={toDate}
        onFromDateChange={setFromDate}
        onToDateChange={setToDate}
        dateError={dateError}
        monitors={monitorsList}
        selectedMonitorId={selectedMonitorId}
        onMonitorChange={setSelectedMonitorId}
        csvType={csvType}
        onCsvTypeChange={setCsvType}
        onExportPdf={() => void handleExportPdf()}
        onExportCsv={() => void handleExportCsv()}
        isExportingPdf={isExportingPdf}
        isExportingCsv={isExportingCsv}
      />

      {isError ? (
        <ErrorState
          title="Unable to load report analytics"
          message={formatApiError(error)}
          onRetry={() => void refetch()}
          isRetrying={isFetching}
        />
      ) : (
        <>
          {/* Section A: Report Summary Cards */}
          <section
            aria-label="Report summary metrics"
            className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6"
          >
            {isPending || !report ? (
              Array.from({ length: 6 }).map((_, index) => (
                <Card key={index} className="space-y-2 p-4">
                  <Skeleton className="h-3.5 w-24" />
                  <Skeleton className="h-7 w-20" />
                  <Skeleton className="h-3 w-28" />
                </Card>
              ))
            ) : (
              <>
                <Card className="p-4">
                  <div className="flex items-center justify-between text-xs text-text-muted">
                    <span>Overall Uptime</span>
                    <Activity className="h-3.5 w-3.5 text-accent" aria-hidden="true" />
                  </div>
                  <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {report.summary.overall_uptime_percent !== null
                      ? `${report.summary.overall_uptime_percent.toFixed(2)}%`
                      : '—'}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    {report.summary.total_checks > 0
                      ? `${report.summary.monitors_with_checks} monitor(s) checked`
                      : 'No checks in range'}
                  </p>
                </Card>

                <Card className="p-4">
                  <div className="flex items-center justify-between text-xs text-text-muted">
                    <span>Total Checks</span>
                    <Globe className="h-3.5 w-3.5 text-text-muted" aria-hidden="true" />
                  </div>
                  <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {report.summary.total_checks.toLocaleString()}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    {report.summary.monitors_in_scope} monitor(s) in scope
                  </p>
                </Card>

                <Card className="p-4">
                  <div className="flex items-center justify-between text-xs text-text-muted">
                    <span>Successful Checks</span>
                    <CheckCircle2
                      className="h-3.5 w-3.5 text-status-ok"
                      aria-hidden="true"
                    />
                  </div>
                  <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-status-ok">
                    {report.summary.successful_checks.toLocaleString()}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">Expected HTTP status</p>
                </Card>

                <Card className="p-4">
                  <div className="flex items-center justify-between text-xs text-text-muted">
                    <span>Failed Checks</span>
                    <XCircle
                      className="h-3.5 w-3.5 text-status-error"
                      aria-hidden="true"
                    />
                  </div>
                  <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {report.summary.failed_checks.toLocaleString()}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    Timeouts, DNS, or HTTP errors
                  </p>
                </Card>

                <Card className="p-4">
                  <div className="flex items-center justify-between text-xs text-text-muted">
                    <span>Avg Response Time</span>
                    <Gauge className="h-3.5 w-3.5 text-text-muted" aria-hidden="true" />
                  </div>
                  <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {report.summary.average_response_time_ms !== null
                      ? `${report.summary.average_response_time_ms} ms`
                      : '—'}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    {report.response_times.p95_ms !== null
                      ? `P95: ${report.response_times.p95_ms} ms`
                      : 'P95: needs ≥5 samples'}
                  </p>
                </Card>

                <Card className="p-4">
                  <div className="flex items-center justify-between text-xs text-text-muted">
                    <span>Total Incidents</span>
                    <AlertTriangle
                      className="h-3.5 w-3.5 text-status-error"
                      aria-hidden="true"
                    />
                  </div>
                  <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {report.summary.total_incidents.toLocaleString()}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    {formatDurationSeconds(report.summary.total_downtime_seconds)}{' '}
                    downtime
                  </p>
                </Card>
              </>
            )}
          </section>

          {/* Sections B & C: Uptime & Response-Time Charts */}
          <ReportChartsSection
            trends={report?.trends}
            responseTimes={report?.response_times}
            rangeLabel={rangeLabel}
            isLoading={isPending}
          />

          {/* Monitor Uptime Ranking & Slowest Monitors */}
          <div className="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <Card padded={false} className="overflow-hidden xl:col-span-2">
              <div className="border-b border-border px-5 py-4">
                <h2 className="text-base font-semibold text-text-primary">
                  Monitor Uptime Ranking
                </h2>
                <p className="mt-0.5 text-xs text-text-muted">
                  Click any monitor to open its detailed availability and incident report
                </p>
              </div>

              {isPending || !report ? (
                <div className="space-y-3 p-5">
                  <Skeleton className="h-10 w-full rounded-lg" />
                  <Skeleton className="h-10 w-full rounded-lg" />
                </div>
              ) : report.monitors.length === 0 ? (
                <div className="p-5">
                  <EmptyState
                    compact
                    icon={Globe}
                    title="No monitors registered"
                    description="Add websites on the Monitors page to generate availability rankings."
                  />
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full border-collapse text-left text-sm">
                    <thead>
                      <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                        <th scope="col" className="py-3 pr-3 pl-5">
                          Monitor
                        </th>
                        <th scope="col" className="px-3 py-3 text-right">
                          Uptime
                        </th>
                        <th scope="col" className="px-3 py-3 text-right">
                          Checks
                        </th>
                        <th scope="col" className="px-3 py-3 text-right">
                          Avg Latency
                        </th>
                        <th scope="col" className="px-3 py-3 text-right">
                          Incidents
                        </th>
                        <th scope="col" className="py-3 pr-5 pl-3 text-right">
                          Detail
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {report.monitors.map((row) => (
                        <tr
                          key={row.monitor_id}
                          className="transition-colors hover:bg-surface-hover"
                        >
                          <td className="py-3 pr-3 pl-5">
                            <p className="font-medium text-text-primary">
                              {row.name}
                              {!row.is_active && (
                                <span className="ml-1.5 rounded bg-bg-subtle px-1.5 py-0.5 text-[10px] text-text-muted">
                                  Paused
                                </span>
                              )}
                            </p>
                            <p className="max-w-[220px] truncate font-mono text-xs text-text-muted">
                              {row.url}
                            </p>
                          </td>
                          <td className="px-3 py-3 text-right font-mono text-xs font-semibold tabular-nums text-text-primary">
                            {row.uptime_percent !== null
                              ? `${row.uptime_percent.toFixed(2)}%`
                              : 'No data'}
                          </td>
                          <td className="px-3 py-3 text-right font-mono text-xs tabular-nums text-text-secondary">
                            {row.total_checks.toLocaleString()}
                          </td>
                          <td className="px-3 py-3 text-right font-mono text-xs tabular-nums text-text-secondary">
                            {row.average_response_time_ms !== null
                              ? `${row.average_response_time_ms} ms`
                              : '—'}
                          </td>
                          <td className="px-3 py-3 text-right font-mono text-xs tabular-nums text-text-secondary">
                            {row.incident_count}
                          </td>
                          <td className="py-3 pr-5 pl-3 text-right whitespace-nowrap">
                            <Link
                              to={`/reports/monitors/${row.monitor_id}`}
                              className="inline-flex items-center gap-1 text-xs font-medium text-accent hover:text-accent-hover"
                            >
                              <span>Report</span>
                              <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                            </Link>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </Card>

            <Card className="p-5">
              <h2 className="text-base font-semibold text-text-primary">
                Slowest Monitors
              </h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Ranked by average response time in {rangeLabel}
              </p>

              {isPending || !report ? (
                <div className="mt-4 space-y-3">
                  <Skeleton className="h-12 w-full rounded-lg" />
                  <Skeleton className="h-12 w-full rounded-lg" />
                </div>
              ) : report.response_times.slowest_monitors.length === 0 ? (
                <EmptyState
                  compact
                  icon={Gauge}
                  title="No latency data yet"
                  description="Average response times will rank here once monitors complete checks."
                  className="mt-4"
                />
              ) : (
                <ul className="mt-4 divide-y divide-border">
                  {report.response_times.slowest_monitors.slice(0, 6).map((item) => (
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
                        <p className="text-xs text-text-muted tabular-nums">
                          Min {item.min_ms ?? '—'} ms · Max {item.max_ms ?? '—'} ms
                        </p>
                      </div>
                      <Badge tone="neutral" className="shrink-0 font-mono">
                        {item.average_ms} ms
                      </Badge>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
          </div>

          {/* Section D: Incident Analytics */}
          <IncidentAnalyticsCard incidents={report?.incidents} isLoading={isPending} />

          {/* Section E: SLA Tracking */}
          <SlaTrackingCard
            sla={report?.sla}
            isLoading={isPending}
            onSaveGlobalTarget={async (target) => {
              await updateGlobalSlaMutation.mutateAsync(target)
            }}
            isSavingGlobalTarget={updateGlobalSlaMutation.isPending}
          />

          {/* Section F: External Heartbeat Analytics */}
          {report?.heartbeats && report.heartbeats.total_monitors > 0 && (
            <Card padded={false} className="overflow-hidden">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-4">
                <div>
                  <h2 className="inline-flex items-center gap-2 text-sm font-semibold text-text-primary">
                    <HeartPulse className="h-4 w-4 text-accent" aria-hidden="true" />
                    <span>External Heartbeat Analytics</span>
                  </h2>
                  <p className="mt-0.5 text-xs text-text-muted">
                    Duration-based availability &amp; missed-heartbeat incidents across{' '}
                    {rangeLabel}
                  </p>
                </div>
                <Link
                  to="/heartbeats"
                  className="inline-flex items-center gap-1 text-xs font-medium text-accent hover:text-accent-hover"
                >
                  <span>View Heartbeats</span>
                  <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                </Link>
              </div>

              <div className="grid grid-cols-2 gap-3 border-b border-border bg-bg-subtle/40 px-5 py-3.5 sm:grid-cols-4">
                <div>
                  <p className="text-[11px] font-medium text-text-muted">
                    Heartbeat Availability
                  </p>
                  <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
                    {report.heartbeats.availability_percent !== null
                      ? `${report.heartbeats.availability_percent.toFixed(2)}%`
                      : '—'}
                  </p>
                </div>
                <div>
                  <p className="text-[11px] font-medium text-text-muted">
                    Pings Received
                  </p>
                  <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
                    {report.heartbeats.events_received.toLocaleString()}
                  </p>
                </div>
                <div>
                  <p className="text-[11px] font-medium text-text-muted">
                    Missed Incidents
                  </p>
                  <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
                    {report.heartbeats.total_incidents.toLocaleString()}
                  </p>
                </div>
                <div>
                  <p className="text-[11px] font-medium text-text-muted">
                    Heartbeat Downtime
                  </p>
                  <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
                    {formatDurationSeconds(report.heartbeats.total_downtime_seconds)}
                  </p>
                </div>
              </div>

              <div className="overflow-x-auto">
                <table className="w-full min-w-[600px] border-collapse text-left text-xs">
                  <thead>
                    <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                      <th scope="col" className="px-5 py-2.5">
                        Heartbeat Monitor
                      </th>
                      <th scope="col" className="px-4 py-2.5">
                        Status
                      </th>
                      <th scope="col" className="px-4 py-2.5 text-right">
                        Pings
                      </th>
                      <th scope="col" className="px-4 py-2.5 text-right">
                        Incidents
                      </th>
                      <th scope="col" className="px-4 py-2.5 text-right">
                        Downtime
                      </th>
                      <th scope="col" className="px-5 py-2.5 text-right">
                        Availability
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {report.heartbeats.monitors.map((hb) => (
                      <tr key={hb.id}>
                        <td className="px-5 py-3 font-medium text-text-primary">
                          <Link to={`/heartbeats/${hb.id}`} className="hover:text-accent">
                            {hb.name}
                          </Link>
                        </td>
                        <td className="px-4 py-3">
                          <Badge
                            tone={
                              !hb.is_active
                                ? 'neutral'
                                : hb.current_status === 'up'
                                  ? 'ok'
                                  : hb.current_status === 'down'
                                    ? 'error'
                                    : 'pending'
                            }
                            showDot
                          >
                            {!hb.is_active
                              ? 'Paused'
                              : hb.current_status === 'up'
                                ? 'Healthy'
                                : hb.current_status === 'down'
                                  ? 'Down'
                                  : 'Pending'}
                          </Badge>
                        </td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums text-text-secondary">
                          {hb.events_received.toLocaleString()}
                        </td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums text-text-secondary">
                          {hb.incident_count}
                        </td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums text-text-secondary">
                          {formatDurationSeconds(hb.downtime_seconds)}
                        </td>
                        <td className="px-5 py-3 text-right font-mono font-semibold tabular-nums text-text-primary">
                          {hb.availability_percent !== null
                            ? `${hb.availability_percent.toFixed(2)}%`
                            : 'No data'}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Card>
          )}

          {/* Section G: Advanced Monitoring Summary */}
          {report?.advanced_monitoring && (
            <Card className="p-5">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
                <div>
                  <h2 className="inline-flex items-center gap-2 text-sm font-semibold text-text-primary">
                    <Radar className="h-4 w-4 text-accent" aria-hidden="true" />
                    <span>Advanced Monitoring &amp; Performance Intelligence</span>
                  </h2>
                  <p className="mt-0.5 text-xs text-text-muted">
                    SSL certificates, domain expiry, DNS integrity, content rules, and
                    slow websites.
                  </p>
                </div>
                <Link
                  to="/advanced-monitoring"
                  className="inline-flex items-center gap-1 text-xs font-medium text-accent hover:text-accent-hover"
                >
                  <span>Inspect details</span>
                  <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                </Link>
              </div>
              <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <div className="rounded-lg border border-border bg-bg-subtle p-3">
                  <p className="text-xs text-text-muted">SSL Certificates</p>
                  <p className="mt-1 text-lg font-semibold tabular-nums text-text-primary">
                    {report.advanced_monitoring.ssl.valid}/
                    {report.advanced_monitoring.ssl.total}
                  </p>
                  <p className="text-[11px] text-text-muted">
                    {report.advanced_monitoring.ssl.expiring_soon} expiring ·{' '}
                    {report.advanced_monitoring.ssl.expired} expired
                  </p>
                </div>
                <div className="rounded-lg border border-border bg-bg-subtle p-3">
                  <p className="text-xs text-text-muted">Domains</p>
                  <p className="mt-1 text-lg font-semibold tabular-nums text-text-primary">
                    {report.advanced_monitoring.domains.active}/
                    {report.advanced_monitoring.domains.total}
                  </p>
                  <p className="text-[11px] text-text-muted">
                    {report.advanced_monitoring.domains.expiring_soon} expiring ·{' '}
                    {report.advanced_monitoring.domains.unknown} unknown
                  </p>
                </div>
                <div className="rounded-lg border border-border bg-bg-subtle p-3">
                  <p className="text-xs text-text-muted">DNS Integrity</p>
                  <p className="mt-1 text-lg font-semibold tabular-nums text-text-primary">
                    {report.advanced_monitoring.dns.matched}/
                    {report.advanced_monitoring.dns.total}
                  </p>
                  <p className="text-[11px] text-text-muted">
                    {report.advanced_monitoring.dns.changes_detected} drift/missing
                  </p>
                </div>
                <div className="rounded-lg border border-border bg-bg-subtle p-3">
                  <p className="text-xs text-text-muted">Content Rules</p>
                  <p className="mt-1 text-lg font-semibold tabular-nums text-text-primary">
                    {report.advanced_monitoring.content.matched}/
                    {report.advanced_monitoring.content.total}
                  </p>
                  <p className="text-[11px] text-text-muted">
                    {report.advanced_monitoring.content.failures} failing
                  </p>
                </div>
                <div className="rounded-lg border border-border bg-bg-subtle p-3">
                  <p className="text-xs text-text-muted">Slow Websites</p>
                  <p className="mt-1 text-lg font-semibold tabular-nums text-text-primary">
                    {report.advanced_monitoring.slow_websites}
                  </p>
                  <p className="text-[11px] text-text-muted">
                    {report.advanced_monitoring.incidents_in_range} adv. incidents
                  </p>
                </div>
              </div>
            </Card>
          )}
        </>
      )}
    </div>
  )
}
