import {
  AlertCircle,
  ArrowLeft,
  CheckCircle2,
  ExternalLink,
  History,
  X,
} from 'lucide-react'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import {
  IncidentAnalyticsCard,
  ReportChartsSection,
  ReportFilterBar,
  SlaTrackingCard,
} from '../components/reports'
import {
  Badge,
  Card,
  EmptyState,
  ErrorState,
  PaginationControls,
  Skeleton,
} from '../components/ui'
import { useMonitorReportDetail } from '../hooks'
import { downloadReportCsv, downloadReportPdf } from '../services'
import type { CsvExportType, ReportFilterParams, ReportRangePreset } from '../types'
import { cn, formatApiError, formatDateTime, formatDurationSeconds } from '../utils'

function defaultDateString(daysAgo: number): string {
  const date = new Date(Date.now() - daysAgo * 86_400_000)
  return date.toISOString().slice(0, 10)
}

export function MonitorReportDetailPage() {
  const { id } = useParams<{ id: string }>()
  const monitorId = id && /^\d+$/.test(id) ? Number(id) : null

  const [range, setRange] = useState<ReportRangePreset>('30d')
  const [fromDate, setFromDate] = useState<string>(() => defaultDateString(30))
  const [toDate, setToDate] = useState<string>(() => defaultDateString(0))
  const [checksPage, setChecksPage] = useState(1)
  const [incidentsPage, setIncidentsPage] = useState(1)
  const [csvType, setCsvType] = useState<CsvExportType>('checks')
  const [isExportingPdf, setIsExportingPdf] = useState(false)
  const [isExportingCsv, setIsExportingCsv] = useState(false)
  const [banner, setBanner] = useState<{ tone: 'ok' | 'error'; message: string } | null>(
    null,
  )

  const dateError =
    range === 'custom' && (!fromDate || !toDate)
      ? 'Select both a start date and an end date.'
      : range === 'custom' && fromDate > toDate
        ? 'The start date must be before or equal to the end date.'
        : null

  const filterParams: ReportFilterParams = {
    range,
    ...(range === 'custom' ? { from: fromDate, to: toDate } : {}),
    monitorId,
    checksPage,
    incidentsPage,
  }

  const {
    data: detailResponse,
    isPending,
    isFetching,
    isError,
    error,
    refetch,
  } = useMonitorReportDetail(monitorId, filterParams)

  const detail = detailResponse?.data
  const rangeLabel = detail?.meta.range.label ?? 'selected period'

  async function handleExportPdf() {
    if (!monitorId || dateError || isExportingPdf) {
      return
    }
    setBanner(null)
    setIsExportingPdf(true)
    try {
      const result = await downloadReportPdf({ ...filterParams, monitorId })
      setBanner({ tone: 'ok', message: `Downloaded PDF report (${result.filename}).` })
    } catch (exportError: unknown) {
      setBanner({ tone: 'error', message: formatApiError(exportError) })
    } finally {
      setIsExportingPdf(false)
    }
  }

  async function handleExportCsv() {
    if (!monitorId || dateError || isExportingCsv) {
      return
    }
    setBanner(null)
    setIsExportingCsv(true)
    try {
      const result = await downloadReportCsv(csvType, { ...filterParams, monitorId })
      setBanner({ tone: 'ok', message: `Downloaded CSV export (${result.filename}).` })
    } catch (exportError: unknown) {
      setBanner({ tone: 'error', message: formatApiError(exportError) })
    } finally {
      setIsExportingCsv(false)
    }
  }

  if (monitorId === null) {
    return (
      <ErrorState
        title="Invalid monitor report"
        message="The requested monitor ID is not valid."
      />
    )
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <Link
            to="/reports"
            className="inline-flex items-center gap-1.5 text-xs font-medium text-text-secondary transition-colors hover:text-text-primary"
          >
            <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Back to Reports overview</span>
          </Link>

          <div className="mt-2 flex flex-wrap items-center gap-2.5">
            <h1 className="text-2xl font-bold tracking-tight text-text-primary">
              {detail?.monitor.name ?? `Monitor #${monitorId} Report`}
            </h1>
            {detail && (
              <Badge
                tone={
                  !detail.monitor.is_active
                    ? 'neutral'
                    : detail.monitor.current_status === 'up'
                      ? 'ok'
                      : detail.monitor.current_status === 'down'
                        ? 'error'
                        : 'pending'
                }
                showDot
              >
                {!detail.monitor.is_active
                  ? 'Paused'
                  : detail.monitor.current_status === 'up'
                    ? 'Operational'
                    : detail.monitor.current_status === 'down'
                      ? 'Down'
                      : 'Pending'}
              </Badge>
            )}
          </div>

          {detail && (
            <a
              href={detail.monitor.url}
              target="_blank"
              rel="noreferrer"
              className="mt-1 inline-flex items-center gap-1 font-mono text-xs text-text-muted hover:text-accent"
            >
              <span>{detail.monitor.url}</span>
              <ExternalLink className="h-3 w-3" aria-hidden="true" />
            </a>
          )}
        </div>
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
        onRangeChange={(next) => {
          setRange(next)
          setChecksPage(1)
          setIncidentsPage(1)
        }}
        fromDate={fromDate}
        toDate={toDate}
        onFromDateChange={setFromDate}
        onToDateChange={setToDate}
        dateError={dateError}
        hideMonitorSelector
        csvType={csvType}
        onCsvTypeChange={setCsvType}
        onExportPdf={() => void handleExportPdf()}
        onExportCsv={() => void handleExportCsv()}
        isExportingPdf={isExportingPdf}
        isExportingCsv={isExportingCsv}
      />

      {isError ? (
        <ErrorState
          title="Unable to load monitor report"
          message={formatApiError(error)}
          onRetry={() => void refetch()}
          isRetrying={isFetching}
        />
      ) : (
        <>
          <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
            {isPending || !detail ? (
              Array.from({ length: 4 }).map((_, index) => (
                <Card key={index} className="space-y-2 p-4">
                  <Skeleton className="h-3.5 w-24" />
                  <Skeleton className="h-7 w-20" />
                </Card>
              ))
            ) : (
              <>
                <Card className="p-4">
                  <p className="text-xs text-text-muted">Availability</p>
                  <p className="mt-1 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {detail.summary.overall_uptime_percent !== null
                      ? `${detail.summary.overall_uptime_percent.toFixed(2)}%`
                      : '—'}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    {detail.summary.successful_checks} / {detail.summary.total_checks}{' '}
                    passed
                  </p>
                </Card>

                <Card className="p-4">
                  <p className="text-xs text-text-muted">Avg Response Time</p>
                  <p className="mt-1 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {detail.response_times.average_ms !== null
                      ? `${detail.response_times.average_ms} ms`
                      : '—'}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    P95:{' '}
                    {detail.response_times.p95_ms !== null
                      ? `${detail.response_times.p95_ms} ms`
                      : '—'}
                  </p>
                </Card>

                <Card className="p-4">
                  <p className="text-xs text-text-muted">Incidents</p>
                  <p className="mt-1 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {detail.summary.total_incidents}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    {detail.summary.open_incidents} open ·{' '}
                    {detail.summary.resolved_incidents} resolved
                  </p>
                </Card>

                <Card className="p-4">
                  <p className="text-xs text-text-muted">Total Downtime</p>
                  <p className="mt-1 font-mono text-2xl font-bold tabular-nums text-text-primary">
                    {formatDurationSeconds(detail.summary.total_downtime_seconds)}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">Within {rangeLabel}</p>
                </Card>
              </>
            )}
          </div>

          <ReportChartsSection
            trends={detail?.trends}
            responseTimes={detail?.response_times}
            rangeLabel={rangeLabel}
            isLoading={isPending}
          />

          <SlaTrackingCard
            sla={detail?.sla}
            isLoading={isPending}
            showMonitorTable={false}
          />

          <IncidentAnalyticsCard
            incidents={detail?.incidents_summary}
            isLoading={isPending}
            showBreakdowns={false}
          />

          {/* Incident History Table */}
          <Card padded={false} className="overflow-hidden">
            <div className="border-b border-border px-5 py-4">
              <h2 className="text-base font-semibold text-text-primary">
                Incident History
              </h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Incidents overlapping {rangeLabel}
              </p>
            </div>
            {isPending || !detail ? (
              <div className="p-5">
                <Skeleton className="h-16 w-full rounded-xl" />
              </div>
            ) : detail.incident_history.data.length === 0 ? (
              <div className="p-5">
                <EmptyState
                  compact
                  icon={History}
                  title="No incidents in this period"
                  description="This monitor had zero recorded incidents during the selected window."
                />
              </div>
            ) : (
              <>
                <div className="overflow-x-auto">
                  <table className="w-full border-collapse text-left text-xs">
                    <thead>
                      <tr className="border-b border-border bg-bg-subtle text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                        <th scope="col" className="py-3 pr-3 pl-5">
                          Incident
                        </th>
                        <th scope="col" className="px-3 py-3">
                          Status
                        </th>
                        <th scope="col" className="px-3 py-3">
                          Started
                        </th>
                        <th scope="col" className="px-3 py-3">
                          Resolved
                        </th>
                        <th scope="col" className="py-3 pr-5 pl-3 text-right">
                          Window Downtime
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {detail.incident_history.data.map((incident) => (
                        <tr key={incident.id} className="hover:bg-surface-hover">
                          <td className="py-3 pr-3 pl-5">
                            <Link
                              to={`/incidents/${incident.id}`}
                              className="font-medium text-text-primary hover:text-accent"
                            >
                              {incident.title}
                            </Link>
                          </td>
                          <td className="px-3 py-3">
                            <Badge tone={incident.is_ongoing ? 'error' : 'ok'} showDot>
                              {incident.is_ongoing ? 'Ongoing' : 'Resolved'}
                            </Badge>
                          </td>
                          <td className="px-3 py-3 text-text-secondary">
                            {formatDateTime(incident.started_at)}
                          </td>
                          <td className="px-3 py-3 text-text-secondary">
                            {incident.resolved_at
                              ? formatDateTime(incident.resolved_at)
                              : 'Ongoing'}
                          </td>
                          <td className="py-3 pr-5 pl-3 text-right font-mono tabular-nums text-text-primary">
                            {formatDurationSeconds(incident.window_downtime_seconds)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <PaginationControls
                  currentPage={detail.incident_history.meta.current_page}
                  lastPage={detail.incident_history.meta.last_page}
                  total={detail.incident_history.meta.total}
                  from={detail.incident_history.meta.from}
                  to={detail.incident_history.meta.to}
                  onPageChange={setIncidentsPage}
                  itemLabel="incidents"
                />
              </>
            )}
          </Card>

          {/* Check History Table */}
          <Card padded={false} className="overflow-hidden">
            <div className="border-b border-border px-5 py-4">
              <h2 className="text-base font-semibold text-text-primary">Check History</h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Individual monitoring probes recorded in {rangeLabel}
              </p>
            </div>
            {isPending || !detail ? (
              <div className="p-5">
                <Skeleton className="h-16 w-full rounded-xl" />
              </div>
            ) : detail.recent_checks.data.length === 0 ? (
              <div className="p-5">
                <EmptyState
                  compact
                  icon={History}
                  title="No checks recorded"
                  description="No monitoring probes ran for this monitor during the selected window."
                />
              </div>
            ) : (
              <>
                <div className="overflow-x-auto">
                  <table className="w-full border-collapse text-left text-xs">
                    <thead>
                      <tr className="border-b border-border bg-bg-subtle text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                        <th scope="col" className="py-3 pr-3 pl-5">
                          Time
                        </th>
                        <th scope="col" className="px-3 py-3">
                          Status
                        </th>
                        <th scope="col" className="px-3 py-3">
                          HTTP
                        </th>
                        <th scope="col" className="px-3 py-3 text-right">
                          Response Time
                        </th>
                        <th scope="col" className="py-3 pr-5 pl-3">
                          Details
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {detail.recent_checks.data.map((check) => (
                        <tr key={check.id} className="hover:bg-surface-hover">
                          <td className="py-3 pr-3 pl-5 whitespace-nowrap text-text-secondary">
                            {formatDateTime(check.checked_at)}
                          </td>
                          <td className="px-3 py-3">
                            <Badge tone={check.status === 'up' ? 'ok' : 'error'} showDot>
                              {check.status === 'up' ? 'Up' : 'Down'}
                            </Badge>
                          </td>
                          <td className="px-3 py-3 font-mono text-text-primary">
                            {check.http_status_code ?? '—'}
                          </td>
                          <td className="px-3 py-3 text-right font-mono tabular-nums text-text-primary">
                            {check.response_time_ms !== null
                              ? `${check.response_time_ms} ms`
                              : '—'}
                          </td>
                          <td className="py-3 pr-5 pl-3 text-text-muted">
                            {check.error_message ?? 'OK'}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <PaginationControls
                  currentPage={detail.recent_checks.meta.current_page}
                  lastPage={detail.recent_checks.meta.last_page}
                  total={detail.recent_checks.meta.total}
                  from={detail.recent_checks.meta.from}
                  to={detail.recent_checks.meta.to}
                  onPageChange={setChecksPage}
                  itemLabel="checks"
                />
              </>
            )}
          </Card>
        </>
      )}
    </div>
  )
}
