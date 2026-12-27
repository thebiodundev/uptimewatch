import {
  Activity,
  AlertTriangle,
  CalendarClock,
  CheckCircle2,
  Clock,
  Info,
  PauseCircle,
  Wrench,
  XCircle,
} from 'lucide-react'
import { useState } from 'react'
import type {
  PublicHistoryDay,
  PublicIncidentItem,
  PublicIncidentsResponse,
  PublicMaintenanceData,
  PublicOverallStatusKey,
  PublicStatusHistoryData,
  PublicStatusPageData,
} from '../../types'
import { cn, formatDateTime, formatDurationSeconds } from '../../utils'
import { Badge, Card, EmptyState, PaginationControls, Skeleton, ThemeToggle } from '../ui'

interface PublicStatusViewProps {
  statusData: PublicStatusPageData
  historyData?: PublicStatusHistoryData
  incidentsData?: PublicIncidentsResponse
  maintenanceData?: PublicMaintenanceData
  days: 7 | 30
  onDaysChange: (days: 7 | 30) => void
  onIncidentsPageChange?: (page: number) => void
  isLoadingHistory?: boolean
}

function getReadableTextColor(hex: string): '#FFFFFF' | '#0F172A' {
  const cleaned = hex.replace('#', '')
  if (!/^[0-9A-Fa-f]{6}$/.test(cleaned)) {
    return '#FFFFFF'
  }
  const r = parseInt(cleaned.slice(0, 2), 16) / 255
  const g = parseInt(cleaned.slice(2, 4), 16) / 255
  const b = parseInt(cleaned.slice(4, 6), 16) / 255
  const toLinear = (c: number) =>
    c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4)
  const luminance = 0.2126 * toLinear(r) + 0.7152 * toLinear(g) + 0.0722 * toLinear(b)
  return luminance > 0.45 ? '#0F172A' : '#FFFFFF'
}

function statusMeta(status: PublicOverallStatusKey): {
  tone: 'ok' | 'pending' | 'error' | 'neutral'
  icon: typeof CheckCircle2
  bannerClass: string
} {
  switch (status) {
    case 'operational':
      return {
        tone: 'ok',
        icon: CheckCircle2,
        bannerClass: 'border-status-ok-border bg-status-ok-bg text-status-ok',
      }
    case 'degraded_performance':
    case 'partial_outage':
      return {
        tone: 'pending',
        icon: AlertTriangle,
        bannerClass:
          'border-status-pending-border bg-status-pending-bg text-status-pending',
      }
    case 'major_outage':
      return {
        tone: 'error',
        icon: XCircle,
        bannerClass: 'border-status-error-border bg-status-error-bg text-status-error',
      }
    case 'maintenance':
      return {
        tone: 'pending',
        icon: Wrench,
        bannerClass:
          'border-status-pending-border bg-status-pending-bg text-status-pending',
      }
    case 'paused':
      return {
        tone: 'neutral',
        icon: PauseCircle,
        bannerClass: 'border-border bg-bg-subtle text-text-secondary',
      }
    default:
      return {
        tone: 'neutral',
        icon: Info,
        bannerClass: 'border-border bg-bg-subtle text-text-secondary',
      }
  }
}

function barColorClass(day: PublicHistoryDay): string {
  if (day.status === 'operational') {
    return 'bg-status-ok'
  }
  if (day.status === 'degraded') {
    return 'bg-status-pending'
  }
  if (day.status === 'outage') {
    return 'bg-status-error'
  }
  return 'bg-border-strong/50'
}

function UptimeBarStrip({ days }: { days: PublicHistoryDay[] }) {
  const [hoveredDay, setHoveredDay] = useState<PublicHistoryDay | null>(null)

  return (
    <div className="space-y-1.5">
      <div
        className="flex h-8 w-full items-stretch gap-[2px] sm:gap-[3px]"
        role="list"
        aria-label="Daily availability history"
      >
        {days.map((day) => {
          const tooltipText =
            day.uptime_percent !== null
              ? `${day.date}: ${day.uptime_percent.toFixed(2)}% (${day.successful_checks}/${day.total_checks} checks)`
              : `${day.date}: No monitoring checks recorded`

          return (
            <button
              key={day.date}
              type="button"
              role="listitem"
              title={tooltipText}
              aria-label={tooltipText}
              onMouseEnter={() => setHoveredDay(day)}
              onFocus={() => setHoveredDay(day)}
              onMouseLeave={() => setHoveredDay(null)}
              onBlur={() => setHoveredDay(null)}
              className={cn(
                'h-full flex-1 cursor-pointer rounded-[3px] transition-opacity hover:opacity-80 focus:outline-2 focus:outline-offset-1 focus:outline-accent',
                barColorClass(day),
              )}
            />
          )
        })}
      </div>

      <div className="flex items-center justify-between text-[11px] text-text-muted">
        <span>{days[0]?.date ?? ''}</span>
        <span className="truncate px-2 font-mono text-[11px] text-text-secondary">
          {hoveredDay
            ? hoveredDay.uptime_percent !== null
              ? `${hoveredDay.date} · ${hoveredDay.uptime_percent.toFixed(2)}% (${hoveredDay.successful_checks}/${hoveredDay.total_checks} checks)`
              : `${hoveredDay.date} · No checks recorded`
            : 'Hover or focus a bar for daily check details'}
        </span>
        <span>{days[days.length - 1]?.date ?? ''}</span>
      </div>
    </div>
  )
}

function PublicIncidentCard({ incident }: { incident: PublicIncidentItem }) {
  const isOpen = incident.status === 'open'

  return (
    <article className="space-y-3 rounded-xl border border-border bg-surface p-4 sm:p-5">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone={isOpen ? 'error' : 'ok'} showDot>
              {isOpen ? 'Active Incident' : 'Resolved'}
            </Badge>
            <span className="text-xs font-medium text-text-muted">
              {incident.service_name}
            </span>
          </div>
          <h3 className="mt-1.5 text-sm font-semibold text-text-primary sm:text-base">
            {incident.title}
          </h3>
        </div>
        <span className="text-xs text-text-muted tabular-nums">
          {formatDateTime(incident.started_at)}
        </span>
      </div>

      {incident.description && (
        <p className="text-sm text-text-secondary">{incident.description}</p>
      )}

      {incident.resolution_message && (
        <div className="rounded-lg border border-status-ok-border bg-status-ok-bg px-3 py-2 text-xs text-status-ok">
          <span className="font-semibold">Resolution:</span> {incident.resolution_message}
        </div>
      )}

      {incident.updates.length > 0 && (
        <ol className="space-y-2 border-l-2 border-border pl-3.5">
          {incident.updates.map((update) => (
            <li key={update.id} className="space-y-0.5 text-xs">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold uppercase tracking-wide text-text-primary">
                  {update.status}
                </span>
                {update.created_at && (
                  <span className="text-text-muted">
                    {formatDateTime(update.created_at)}
                  </span>
                )}
              </div>
              <p className="text-text-secondary">{update.message}</p>
            </li>
          ))}
        </ol>
      )}

      <div className="flex flex-wrap items-center gap-4 text-[11px] text-text-muted">
        <span>Duration: {formatDurationSeconds(incident.duration_seconds)}</span>
        {incident.resolved_at && (
          <span>Resolved: {formatDateTime(incident.resolved_at)}</span>
        )}
      </div>
    </article>
  )
}

export function PublicStatusView({
  statusData,
  historyData,
  incidentsData,
  maintenanceData,
  days,
  onDaysChange,
  onIncidentsPageChange,
  isLoadingHistory = false,
}: PublicStatusViewProps) {
  const { page, overall, service_groups: groups } = statusData
  const primaryColor = page.brand_primary_color || '#10B981'
  const accentColor = page.brand_accent_color || '#059669'
  const primaryContrast = getReadableTextColor(primaryColor)
  const accentContrast = getReadableTextColor(accentColor)

  const overallMeta = statusMeta(overall.status)
  const OverallIcon = overallMeta.icon

  const inProgressMaint = maintenanceData?.in_progress ?? statusData.active_maintenance
  const upcomingMaint = maintenanceData?.upcoming ?? statusData.upcoming_maintenance
  const completedMaint = maintenanceData?.completed ?? []

  const allPublicIncidents = incidentsData?.data ?? statusData.active_incidents
  const activeIncidents = statusData.active_incidents
  const resolvedIncidents = allPublicIncidents.filter((inc) => inc.status === 'resolved')

  return (
    <div className="min-h-screen bg-bg text-text-primary">
      {/* Branded Header */}
      <header
        className="border-b border-border"
        style={{
          backgroundColor: primaryColor,
          color: primaryContrast,
        }}
      >
        <div className="mx-auto flex max-w-4xl items-center justify-between gap-4 px-4 py-6 sm:px-6 sm:py-8">
          <div className="flex min-w-0 items-center gap-3.5">
            {page.logo_url ? (
              <img
                src={page.logo_url}
                alt={page.organization_name || page.name}
                className="h-11 w-11 shrink-0 rounded-xl bg-white/95 object-contain p-1.5 shadow-sm"
              />
            ) : (
              <div
                className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl shadow-sm"
                style={{
                  backgroundColor: accentColor,
                  color: accentContrast,
                }}
              >
                <Activity className="h-5 w-5" aria-hidden="true" />
              </div>
            )}

            <div className="min-w-0">
              {page.organization_name && (
                <p className="truncate text-xs font-semibold uppercase tracking-wider opacity-85">
                  {page.organization_name}
                </p>
              )}
              <h1 className="truncate text-xl font-bold tracking-tight sm:text-2xl">
                {page.name}
              </h1>
              {page.description && (
                <p className="mt-0.5 line-clamp-2 text-xs opacity-90 sm:text-sm">
                  {page.description}
                </p>
              )}
            </div>
          </div>

          <div className="shrink-0">
            <ThemeToggle />
          </div>
        </div>
      </header>

      <main className="mx-auto max-w-4xl space-y-8 px-4 py-8 sm:px-6">
        {/* Overall Status Banner */}
        <section aria-label="Overall system status">
          <div
            className={cn(
              'flex flex-col gap-3 rounded-2xl border px-5 py-5 sm:flex-row sm:items-center sm:justify-between',
              overallMeta.bannerClass,
            )}
          >
            <div className="flex items-start gap-3">
              <OverallIcon className="mt-0.5 h-6 w-6 shrink-0" aria-hidden="true" />
              <div>
                <h2 className="text-lg font-bold tracking-tight sm:text-xl">
                  {overall.label}
                </h2>
                <p className="mt-0.5 text-xs opacity-90 sm:text-sm">{overall.summary}</p>
              </div>
            </div>
            <div className="inline-flex shrink-0 items-center gap-1.5 text-xs opacity-85">
              <Clock className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Updated {formatDateTime(statusData.last_updated_at)}</span>
            </div>
          </div>
        </section>

        {/* Active & Upcoming Maintenance */}
        {(inProgressMaint.length > 0 || upcomingMaint.length > 0) && (
          <section aria-label="Scheduled maintenance" className="space-y-3">
            <h2 className="text-base font-semibold text-text-primary">
              Scheduled Maintenance
            </h2>

            {[...inProgressMaint, ...upcomingMaint].map((window) => (
              <Card key={window.id} className="space-y-2 p-4 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div className="flex flex-wrap items-center gap-2">
                    <Badge
                      tone={window.status === 'in_progress' ? 'pending' : 'neutral'}
                      showDot
                    >
                      {window.status === 'in_progress' ? 'In Progress' : 'Scheduled'}
                    </Badge>
                    <h3 className="text-sm font-semibold text-text-primary">
                      {window.title}
                    </h3>
                  </div>
                  <span className="inline-flex items-center gap-1 text-xs text-text-muted">
                    <CalendarClock className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>
                      {window.scheduled_start_display} – {window.scheduled_end_display}
                    </span>
                  </span>
                </div>

                {window.description && (
                  <p className="text-sm text-text-secondary">{window.description}</p>
                )}

                {window.affected_services.length > 0 && (
                  <div className="flex flex-wrap items-center gap-1.5 pt-1">
                    <span className="text-xs text-text-muted">Affected services:</span>
                    {window.affected_services.map((svc) => (
                      <Badge key={svc.id} tone="neutral">
                        {svc.name}
                      </Badge>
                    ))}
                  </div>
                )}
              </Card>
            ))}
          </section>
        )}

        {/* Active Public Incidents */}
        {activeIncidents.length > 0 && (
          <section aria-label="Active incidents" className="space-y-3">
            <h2 className="text-base font-semibold text-text-primary">
              Active Incidents
            </h2>
            <div className="space-y-3">
              {activeIncidents.map((incident) => (
                <PublicIncidentCard key={incident.id} incident={incident} />
              ))}
            </div>
          </section>
        )}

        {/* Services by Group */}
        <section aria-label="Service status" className="space-y-4">
          <h2 className="text-base font-semibold text-text-primary">Current Status</h2>

          {groups.length === 0 ? (
            <Card className="p-5">
              <EmptyState
                compact
                icon={Activity}
                title="No services published yet"
                description="Services will appear here once configured by the status page administrator."
              />
            </Card>
          ) : (
            <div className="space-y-4">
              {groups.map((group) => (
                <Card key={group.id} padded={false} className="overflow-hidden">
                  <div className="border-b border-border bg-bg-subtle/60 px-5 py-3.5">
                    <h3 className="text-sm font-semibold text-text-primary">
                      {group.name}
                    </h3>
                    {group.description && (
                      <p className="mt-0.5 text-xs text-text-muted">
                        {group.description}
                      </p>
                    )}
                  </div>

                  <ul className="divide-y divide-border">
                    {group.services.map((service) => {
                      const svcMeta = statusMeta(service.status)
                      return (
                        <li
                          key={service.id}
                          className="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                        >
                          <div className="min-w-0">
                            <p className="text-sm font-medium text-text-primary">
                              {service.name}
                            </p>
                            {service.description && (
                              <p className="mt-0.5 text-xs text-text-muted">
                                {service.description}
                              </p>
                            )}
                          </div>
                          <Badge
                            tone={svcMeta.tone}
                            showDot
                            className="self-start sm:self-auto"
                          >
                            {service.status_label}
                          </Badge>
                        </li>
                      )
                    })}
                  </ul>
                </Card>
              ))}
            </div>
          )}
        </section>

        {/* Sanitized Advanced Health Signals (opt-in only; never exposes private URLs/TXT/errors) */}
        {statusData.advanced_services && statusData.advanced_services.length > 0 && (
          <section aria-label="Security and infrastructure checks" className="space-y-3">
            <h2 className="text-base font-semibold text-text-primary">
              Infrastructure &amp; Security Checks
            </h2>
            <Card padded={false} className="overflow-hidden">
              <ul className="divide-y divide-border">
                {statusData.advanced_services.map((svc) => {
                  const tone =
                    svc.status === 'operational'
                      ? 'ok'
                      : svc.status === 'degraded_performance'
                        ? 'pending'
                        : svc.status === 'partial_outage'
                          ? 'error'
                          : 'neutral'
                  return (
                    <li
                      key={svc.id}
                      className="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                    >
                      <div className="min-w-0">
                        <p className="text-sm font-medium text-text-primary">
                          {svc.name}
                        </p>
                        <p className="mt-0.5 text-xs uppercase tracking-wide text-text-muted">
                          {svc.category}
                        </p>
                      </div>
                      <Badge tone={tone} showDot className="self-start sm:self-auto">
                        {svc.status_label}
                      </Badge>
                    </li>
                  )
                })}
              </ul>
            </Card>
          </section>
        )}

        {/* Uptime History (7-day & 30-day Check-Based) */}
        <section aria-label="Uptime history" className="space-y-4">
          <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h2 className="text-base font-semibold text-text-primary">
                Uptime History
              </h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Check-based availability (successful checks / total checks)
              </p>
            </div>

            <div
              className="inline-flex self-start rounded-xl border border-border bg-surface p-1 sm:self-auto"
              role="group"
              aria-label="Uptime history range"
            >
              {([7, 30] as const).map((option) => (
                <button
                  key={option}
                  type="button"
                  onClick={() => onDaysChange(option)}
                  aria-pressed={days === option}
                  className={cn(
                    'cursor-pointer rounded-lg px-3 py-1.5 text-xs font-medium transition-colors',
                    days === option
                      ? 'shadow-sm'
                      : 'text-text-secondary hover:text-text-primary',
                  )}
                  style={
                    days === option
                      ? { backgroundColor: accentColor, color: accentContrast }
                      : undefined
                  }
                >
                  {option} days
                </button>
              ))}
            </div>
          </div>

          <Card className="space-y-5 p-5">
            {isLoadingHistory || !historyData ? (
              <div className="space-y-3">
                <Skeleton className="h-5 w-48" />
                <Skeleton className="h-10 w-full rounded-lg" />
              </div>
            ) : (
              <>
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                  <div>
                    <p className="text-xs font-medium text-text-muted">
                      Overall ({historyData.days}-day check-based availability)
                    </p>
                    <p className="mt-0.5 font-mono text-xl font-bold tabular-nums text-text-primary">
                      {historyData.overall_uptime_percent !== null
                        ? `${historyData.overall_uptime_percent.toFixed(2)}%`
                        : 'No check data yet'}
                    </p>
                  </div>
                  <p className="text-xs text-text-muted tabular-nums">
                    {historyData.total_checks > 0
                      ? `${historyData.successful_checks.toLocaleString()} / ${historyData.total_checks.toLocaleString()} checks passed`
                      : '0 checks recorded in this window'}
                  </p>
                </div>

                <UptimeBarStrip days={historyData.daily} />

                {historyData.services.length > 0 && (
                  <div className="space-y-4 border-t border-border pt-4">
                    {historyData.services.map((svc) => (
                      <div key={svc.service_id} className="space-y-1.5">
                        <div className="flex items-center justify-between gap-2 text-xs">
                          <span className="font-medium text-text-primary">
                            {svc.name}
                          </span>
                          <span className="font-mono font-semibold tabular-nums text-text-secondary">
                            {svc.uptime_percent !== null
                              ? `${svc.uptime_percent.toFixed(2)}%`
                              : 'No data'}
                          </span>
                        </div>
                        <UptimeBarStrip days={svc.days} />
                      </div>
                    ))}
                  </div>
                )}
              </>
            )}
          </Card>
        </section>

        {/* Past / Resolved Incidents */}
        <section aria-label="Incident history" className="space-y-3">
          <h2 className="text-base font-semibold text-text-primary">Past Incidents</h2>

          {resolvedIncidents.length === 0 ? (
            <Card className="p-5">
              <p className="text-sm text-text-muted">
                No resolved public incidents recorded.
              </p>
            </Card>
          ) : (
            <div className="space-y-3">
              {resolvedIncidents.map((incident) => (
                <PublicIncidentCard key={incident.id} incident={incident} />
              ))}
              {incidentsData &&
                incidentsData.meta.last_page > 1 &&
                onIncidentsPageChange && (
                  <Card padded={false}>
                    <PaginationControls
                      currentPage={incidentsData.meta.current_page}
                      lastPage={incidentsData.meta.last_page}
                      total={incidentsData.meta.total}
                      from={incidentsData.meta.from}
                      to={incidentsData.meta.to}
                      onPageChange={onIncidentsPageChange}
                      itemLabel="incidents"
                    />
                  </Card>
                )}
            </div>
          )}
        </section>

        {/* Completed Maintenance History */}
        {completedMaint.length > 0 && (
          <section aria-label="Completed maintenance history" className="space-y-3">
            <h2 className="text-base font-semibold text-text-primary">
              Completed Maintenance
            </h2>
            <div className="space-y-3">
              {completedMaint.map((window) => (
                <Card key={window.id} className="space-y-1.5 p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <Badge tone="ok">Completed</Badge>
                      <h3 className="text-sm font-semibold text-text-primary">
                        {window.title}
                      </h3>
                    </div>
                    <span className="text-xs text-text-muted">
                      {window.scheduled_start_display} – {window.scheduled_end_display}
                    </span>
                  </div>
                  {window.description && (
                    <p className="text-xs text-text-secondary">{window.description}</p>
                  )}
                </Card>
              ))}
            </div>
          </section>
        )}
      </main>

      <footer className="mt-12 border-t border-border bg-surface/60">
        <div className="mx-auto flex max-w-4xl flex-col items-center justify-between gap-2 px-4 py-5 text-xs text-text-muted sm:flex-row sm:px-6">
          <span>Powered by UptimeWatch</span>
          <span>Last refreshed: {formatDateTime(statusData.refreshed_at)}</span>
        </div>
      </footer>
    </div>
  )
}
