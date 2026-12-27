import {
  ArrowUpRight,
  Bell,
  CheckCircle2,
  HeartPulse,
  Plus,
  Radar,
  RefreshCw,
} from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import {
  MonitorStatusTable,
  PerformanceCharts,
  RecentActivityCard,
  RecentIncidentsCard,
  SummaryCards,
} from '../components/dashboard'
import { Badge, Button, Card } from '../components/ui'
import { useDashboardOverview, useHealthStatus } from '../hooks'
import type { TimeRange } from '../types'
import { formatApiError } from '../utils'

export function DashboardOverviewPage() {
  const [range, setRange] = useState<TimeRange>('24h')
  const {
    data: overviewResult,
    isPending,
    isFetching,
    isError,
    error,
    refetch,
  } = useDashboardOverview(range)
  const { data: health } = useHealthStatus()

  const overview = overviewResult?.data
  const errorMessage = isError ? formatApiError(error) : undefined
  const showOnboardingCard =
    !isPending && !isError && (overview?.summary.totalMonitors ?? 0) === 0

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-text-primary">
            Overview
          </h1>
          <p className="mt-1 text-sm text-text-secondary">
            Monitor website availability, response latency, and downtime incidents from
            one workspace.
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

          <Link
            to="/monitors"
            className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-accent px-3.5 text-sm font-medium text-accent-contrast shadow-surface-sm transition-colors hover:bg-accent-hover"
          >
            <Plus className="h-4 w-4" aria-hidden="true" />
            <span>
              {(overview?.summary.totalMonitors ?? 0) === 0
                ? 'Add Your First Monitor'
                : 'Add Monitor'}
            </span>
          </Link>
        </div>
      </div>

      {showOnboardingCard && (
        <Card className="flex flex-col gap-4 border-accent-border bg-surface p-5 sm:flex-row sm:items-center sm:justify-between">
          <div className="space-y-1.5">
            <div className="flex flex-wrap items-center gap-2">
              <Badge tone="ok" showDot>
                Workspace Ready
              </Badge>
              {health?.status === 'ok' && (
                <span className="text-xs text-text-muted">
                  API v{health.version} connected
                </span>
              )}
            </div>
            <h2 className="text-sm font-semibold text-text-primary sm:text-base">
              Ready to start monitoring your websites
            </h2>
            <p className="max-w-2xl text-xs leading-relaxed text-text-secondary sm:text-sm">
              Your single-administrator session and backend API are active. No monitors
              are configured yet—once websites are added in the monitoring stage, live
              uptime charts, latency metrics, and incident alerts will populate here
              automatically.
            </p>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 pt-1 text-xs text-text-muted">
              <span className="inline-flex items-center gap-1.5">
                <CheckCircle2 className="h-3.5 w-3.5 text-status-ok" aria-hidden="true" />
                Administrator authenticated
              </span>
              <span className="inline-flex items-center gap-1.5">
                <CheckCircle2 className="h-3.5 w-3.5 text-status-ok" aria-hidden="true" />
                Health API verified
              </span>
            </div>
          </div>

          <Link
            to="/monitors"
            className="inline-flex h-10 shrink-0 items-center justify-center gap-2 self-start rounded-xl bg-accent px-4 text-sm font-medium text-accent-contrast shadow-surface-sm transition-colors hover:bg-accent-hover sm:self-center"
          >
            <Plus className="h-4 w-4" aria-hidden="true" />
            <span>Go to Monitors</span>
          </Link>
        </Card>
      )}

      <SummaryCards summary={overview?.summary} isLoading={isPending} isError={isError} />

      {overview?.heartbeats && (
        <Card className="flex flex-col gap-3 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex flex-wrap items-center gap-2.5 text-xs">
            <span className="inline-flex items-center gap-1.5 font-semibold text-text-primary">
              <HeartPulse className="h-3.5 w-3.5 text-accent" aria-hidden="true" />
              External Heartbeats
            </span>
            <Badge
              tone={
                overview.heartbeats.down > 0
                  ? 'error'
                  : overview.heartbeats.healthy > 0
                    ? 'ok'
                    : 'neutral'
              }
              showDot
            >
              {overview.heartbeats.total === 0
                ? 'None configured'
                : overview.heartbeats.down > 0
                  ? `${overview.heartbeats.down} missed`
                  : `${overview.heartbeats.healthy} healthy`}
            </Badge>
            <span className="text-text-muted tabular-nums">
              {overview.heartbeats.total} total
            </span>
            {overview.heartbeats.paused > 0 && (
              <span className="text-text-muted tabular-nums">
                · {overview.heartbeats.paused} paused
              </span>
            )}
          </div>

          <Link
            to="/heartbeats"
            className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-accent transition-colors hover:text-accent-hover"
          >
            <span>Manage heartbeats</span>
            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
          </Link>
        </Card>
      )}

      {overview?.advancedMonitoring && (
        <Card className="p-4 sm:px-5">
          <div className="flex flex-wrap items-center justify-between gap-2 pb-3">
            <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-text-primary">
              <Radar className="h-3.5 w-3.5 text-accent" aria-hidden="true" />
              Advanced Monitoring &amp; Performance Intelligence
            </span>
            <Link
              to="/advanced-monitoring"
              className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-accent transition-colors hover:text-accent-hover"
            >
              <span>Open intelligence hub</span>
              <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
            </Link>
          </div>
          <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
            <Link
              to="/advanced-monitoring/ssl"
              className="rounded-lg border border-border bg-bg-subtle px-3 py-2 transition-colors hover:border-border-strong"
            >
              <p className="text-[11px] text-text-muted">SSL Expiring Soon</p>
              <p className="mt-0.5 text-base font-semibold tabular-nums text-text-primary">
                {overview.advancedMonitoring.sslExpiringSoon}
              </p>
            </Link>
            <Link
              to="/advanced-monitoring/ssl"
              className="rounded-lg border border-border bg-bg-subtle px-3 py-2 transition-colors hover:border-border-strong"
            >
              <p className="text-[11px] text-text-muted">Expired SSL</p>
              <p className="mt-0.5 text-base font-semibold tabular-nums text-text-primary">
                {overview.advancedMonitoring.sslExpired}
              </p>
            </Link>
            <Link
              to="/advanced-monitoring/domains"
              className="rounded-lg border border-border bg-bg-subtle px-3 py-2 transition-colors hover:border-border-strong"
            >
              <p className="text-[11px] text-text-muted">Domains Expiring</p>
              <p className="mt-0.5 text-base font-semibold tabular-nums text-text-primary">
                {overview.advancedMonitoring.domainsExpiringSoon}
              </p>
            </Link>
            <Link
              to="/advanced-monitoring/dns"
              className="rounded-lg border border-border bg-bg-subtle px-3 py-2 transition-colors hover:border-border-strong"
            >
              <p className="text-[11px] text-text-muted">DNS Changes</p>
              <p className="mt-0.5 text-base font-semibold tabular-nums text-text-primary">
                {overview.advancedMonitoring.dnsChangesDetected}
              </p>
            </Link>
            <Link
              to="/advanced-monitoring/performance"
              className="rounded-lg border border-border bg-bg-subtle px-3 py-2 transition-colors hover:border-border-strong"
            >
              <p className="text-[11px] text-text-muted">Slow Websites</p>
              <p className="mt-0.5 text-base font-semibold tabular-nums text-text-primary">
                {overview.advancedMonitoring.slowWebsites}
              </p>
            </Link>
            <Link
              to="/advanced-monitoring/content"
              className="rounded-lg border border-border bg-bg-subtle px-3 py-2 transition-colors hover:border-border-strong"
            >
              <p className="text-[11px] text-text-muted">Content Failures</p>
              <p className="mt-0.5 text-base font-semibold tabular-nums text-text-primary">
                {overview.advancedMonitoring.contentFailures}
              </p>
            </Link>
          </div>
        </Card>
      )}

      {overview?.notifications && (
        <Card className="flex flex-col gap-3 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex flex-wrap items-center gap-2.5 text-xs">
            <span className="inline-flex items-center gap-1.5 font-semibold text-text-primary">
              <Bell className="h-3.5 w-3.5 text-accent" aria-hidden="true" />
              Notifications
            </span>
            <Badge
              tone={
                overview.notifications.emailEnabled ||
                overview.notifications.telegramEnabled
                  ? 'ok'
                  : 'neutral'
              }
              showDot
            >
              {overview.notifications.emailEnabled &&
              overview.notifications.telegramEnabled
                ? 'Email & Telegram active'
                : overview.notifications.emailEnabled
                  ? 'Email active'
                  : overview.notifications.telegramEnabled
                    ? 'Telegram active'
                    : 'No channels enabled'}
            </Badge>
            <span className="text-text-muted tabular-nums">
              {overview.notifications.sentCount} sent
            </span>
            {overview.notifications.failedCount > 0 && (
              <Link to="/notifications?status=failed">
                <Badge tone="error" showDot>
                  {overview.notifications.failedCount} failed
                </Badge>
              </Link>
            )}
          </div>

          <Link
            to="/notifications"
            className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-accent transition-colors hover:text-accent-hover"
          >
            <span>Manage alerts</span>
            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
          </Link>
        </Card>
      )}

      <PerformanceCharts
        range={range}
        onRangeChange={setRange}
        uptimeHistory={overview?.uptimeHistory ?? []}
        responseTimeHistory={overview?.responseTimeHistory ?? []}
        isLoading={isPending}
        isError={isError}
        errorMessage={errorMessage}
        onRetry={() => void refetch()}
        isRetrying={isFetching}
      />

      <MonitorStatusTable
        monitors={overview?.monitors ?? []}
        isLoading={isPending}
        isError={isError}
        errorMessage={errorMessage}
        onRetry={() => void refetch()}
        isRetrying={isFetching}
      />

      <section
        aria-label="Incidents and activity"
        className="grid grid-cols-1 gap-4 xl:grid-cols-2"
      >
        <RecentIncidentsCard
          incidents={overview?.recentIncidents ?? []}
          isLoading={isPending}
          isError={isError}
          errorMessage={errorMessage}
          onRetry={() => void refetch()}
          isRetrying={isFetching}
        />

        <RecentActivityCard
          activities={overview?.recentActivity ?? []}
          isLoading={isPending}
          isError={isError}
          errorMessage={errorMessage}
          onRetry={() => void refetch()}
          isRetrying={isFetching}
        />
      </section>
    </div>
  )
}
