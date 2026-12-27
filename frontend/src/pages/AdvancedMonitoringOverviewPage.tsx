import {
  Activity,
  AlertTriangle,
  Bell,
  CheckCircle2,
  FileSearch,
  Globe2,
  Network,
  ShieldAlert,
  ShieldCheck,
} from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { AdvancedMonitoringNav } from '../components/advanced-monitoring/AdvancedMonitoringNav'
import { Button, Card, Skeleton } from '../components/ui'
import { useAdvancedMonitoringMutations, useAdvancedOverview } from '../hooks'
import type { AdvancedAlertPolicies } from '../types'
import {
  formatAdvancedStatusLabel,
  formatShortDateTime,
  getAdvancedStatusBadgeClass,
} from '../utils/advancedMonitoring'

const POLICY_ITEMS: Array<{
  key: keyof AdvancedAlertPolicies
  label: string
  description: string
}> = [
  {
    key: 'adv_notify_ssl_expiry',
    label: 'SSL Certificate Expiry Alerts',
    description:
      'Notify when certificates cross configured 30/14/7/3/1-day thresholds or expire.',
  },
  {
    key: 'adv_notify_ssl_errors',
    label: 'SSL & TLS Handshake Failures',
    description:
      'Notify on hostname mismatches, invalid certificates, or TLS handshake errors.',
  },
  {
    key: 'adv_notify_domain_expiry',
    label: 'Domain Registration Expiry Alerts',
    description:
      'Notify when RDAP or manually configured domain registrations approach expiration.',
  },
  {
    key: 'adv_notify_dns_changes',
    label: 'DNS Record Drift & Missing Records',
    description:
      'Notify when resolved DNS records deviate from expected values or disappear.',
  },
  {
    key: 'adv_notify_slow_response',
    label: 'Sustained Slow Response Alerts',
    description:
      'Notify when website latency exceeds configured thresholds across consecutive checks.',
  },
  {
    key: 'adv_notify_content_failures',
    label: 'Website Content Rule Failures',
    description:
      'Notify when keyword, page title, text fragment, or content-change checks fail.',
  },
]

export function AdvancedMonitoringOverviewPage() {
  const { data, isLoading, isError, refetch } = useAdvancedOverview()
  const { updateAlertPolicies } = useAdvancedMonitoringMutations()

  const [draftPolicies, setDraftPolicies] = useState<AdvancedAlertPolicies | null>(null)
  const [feedback, setFeedback] = useState<string | null>(null)

  const policies = draftPolicies ?? data?.alert_policies ?? null

  const handleSavePolicies = async () => {
    if (!policies) return
    setFeedback(null)
    try {
      const res = await updateAlertPolicies.mutateAsync(policies)
      setDraftPolicies(null)
      setFeedback(res.message)
    } catch {
      setFeedback('Failed to save advanced alert policies.')
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 className="text-lg font-semibold text-text-primary">
            Advanced Monitoring &amp; Performance Intelligence
          </h2>
          <p className="text-sm text-text-muted">
            Monitor SSL certificates, domain expiry, DNS integrity, latency percentiles,
            and website content rules.
          </p>
        </div>
      </div>

      <AdvancedMonitoringNav />

      {isError && (
        <Card className="p-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-sm text-status-error">
              Unable to load advanced monitoring overview.
            </p>
            <Button variant="secondary" size="sm" onClick={() => void refetch()}>
              Retry
            </Button>
          </div>
        </Card>
      )}

      {isLoading || !data ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {Array.from({ length: 6 }).map((_, idx) => (
            <Card key={idx} className="p-5">
              <Skeleton className="h-4 w-28" />
              <Skeleton className="mt-3 h-8 w-16" />
              <Skeleton className="mt-2 h-3 w-40" />
            </Card>
          ))}
        </div>
      ) : (
        <>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link to="/advanced-monitoring/ssl" className="block">
              <Card className="h-full p-5 transition-colors hover:border-border-strong">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                    SSL Expiring Soon
                  </span>
                  <ShieldCheck className="h-4 w-4 text-status-pending" />
                </div>
                <p className="mt-2 text-2xl font-semibold text-text-primary">
                  {data.summary.ssl_expiring_soon}
                </p>
                <p className="mt-1 text-xs text-text-muted">
                  {data.summary.ssl_valid} valid · {data.summary.ssl_total} total
                  monitored
                </p>
              </Card>
            </Link>

            <Link to="/advanced-monitoring/ssl" className="block">
              <Card className="h-full p-5 transition-colors hover:border-border-strong">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                    Expired / Invalid SSL
                  </span>
                  <ShieldAlert className="h-4 w-4 text-status-error" />
                </div>
                <p className="mt-2 text-2xl font-semibold text-text-primary">
                  {data.summary.ssl_expired + data.summary.ssl_errors}
                </p>
                <p className="mt-1 text-xs text-text-muted">
                  {data.summary.ssl_expired} expired · {data.summary.ssl_errors}{' '}
                  invalid/error
                </p>
              </Card>
            </Link>

            <Link to="/advanced-monitoring/domains" className="block">
              <Card className="h-full p-5 transition-colors hover:border-border-strong">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                    Domains Expiring Soon
                  </span>
                  <Globe2 className="h-4 w-4 text-status-pending" />
                </div>
                <p className="mt-2 text-2xl font-semibold text-text-primary">
                  {data.summary.domain_expiring_soon}
                </p>
                <p className="mt-1 text-xs text-text-muted">
                  {data.summary.domain_active} active · {data.summary.domain_expired}{' '}
                  expired · {data.summary.domain_unknown} unknown
                </p>
              </Card>
            </Link>

            <Link to="/advanced-monitoring/dns" className="block">
              <Card className="h-full p-5 transition-colors hover:border-border-strong">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                    DNS Changes Detected
                  </span>
                  <Network className="h-4 w-4 text-status-pending" />
                </div>
                <p className="mt-2 text-2xl font-semibold text-text-primary">
                  {data.summary.dns_changes_detected}
                </p>
                <p className="mt-1 text-xs text-text-muted">
                  {data.summary.dns_matched} matched · {data.summary.dns_total} total
                  checks
                </p>
              </Card>
            </Link>

            <Link to="/advanced-monitoring/performance" className="block">
              <Card className="h-full p-5 transition-colors hover:border-border-strong">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                    Slow Websites
                  </span>
                  <Activity className="h-4 w-4 text-status-pending" />
                </div>
                <p className="mt-2 text-2xl font-semibold text-text-primary">
                  {data.summary.slow_websites}
                </p>
                <p className="mt-1 text-xs text-text-muted">
                  Sustained latency degradation above monitor thresholds
                </p>
              </Card>
            </Link>

            <Link to="/advanced-monitoring/content" className="block">
              <Card className="h-full p-5 transition-colors hover:border-border-strong">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-medium uppercase tracking-wide text-text-muted">
                    Content Failures
                  </span>
                  <FileSearch className="h-4 w-4 text-status-error" />
                </div>
                <p className="mt-2 text-2xl font-semibold text-text-primary">
                  {data.summary.content_failures}
                </p>
                <p className="mt-1 text-xs text-text-muted">
                  {data.summary.content_matched} matched · {data.summary.content_total}{' '}
                  rules configured
                </p>
              </Card>
            </Link>
          </div>

          <div className="grid gap-6 lg:grid-cols-2">
            {/* Recent Advanced Incidents */}
            <Card className="p-5">
              <div className="flex items-center justify-between gap-3 border-b border-border pb-3">
                <div className="flex items-center gap-2">
                  <AlertTriangle className="h-4 w-4 text-text-muted" />
                  <h3 className="text-sm font-semibold text-text-primary">
                    Recent Advanced Incidents
                  </h3>
                </div>
                <span className="text-xs text-text-muted">
                  {data.summary.open_incidents} open
                </span>
              </div>

              {data.recent_incidents.length === 0 ? (
                <div className="flex flex-col items-center justify-center py-10 text-center">
                  <CheckCircle2 className="h-8 w-8 text-status-ok" />
                  <p className="mt-2 text-sm font-medium text-text-primary">
                    No advanced monitoring incidents
                  </p>
                  <p className="mt-1 text-xs text-text-muted">
                    SSL, Domain, DNS, Performance, and Content alerts will appear here
                    when triggered.
                  </p>
                </div>
              ) : (
                <div className="mt-3 divide-y divide-border">
                  {data.recent_incidents.map((inc) => (
                    <div key={inc.id} className="py-3 first:pt-1 last:pb-0">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-sm font-medium text-text-primary">
                          {inc.title}
                        </p>
                        <div className="flex items-center gap-1.5">
                          {inc.suppressed_by_maintenance && (
                            <span className="rounded-full border border-border bg-bg-subtle px-2 py-0.5 text-[11px] font-medium text-text-muted">
                              Maintenance
                            </span>
                          )}
                          <span
                            className={`rounded-full border px-2 py-0.5 text-[11px] font-medium ${getAdvancedStatusBadgeClass(inc.status)}`}
                          >
                            {formatAdvancedStatusLabel(inc.status)}
                          </span>
                        </div>
                      </div>
                      {inc.description && (
                        <p className="mt-1 text-xs text-text-muted">{inc.description}</p>
                      )}
                      <p className="mt-1 text-[11px] text-text-muted">
                        {inc.category.toUpperCase()} · {inc.subject_name} · Started{' '}
                        {formatShortDateTime(inc.started_at)}
                      </p>
                    </div>
                  ))}
                </div>
              )}
            </Card>

            {/* Configurable Advanced Alert Policies */}
            <Card className="p-5">
              <div className="flex items-center justify-between gap-3 border-b border-border pb-3">
                <div className="flex items-center gap-2">
                  <Bell className="h-4 w-4 text-text-muted" />
                  <h3 className="text-sm font-semibold text-text-primary">
                    Advanced Alert Policies
                  </h3>
                </div>
                <Link
                  to="/notifications"
                  className="text-xs font-medium text-text-muted underline-offset-2 hover:text-text-primary hover:underline"
                >
                  Channel Settings
                </Link>
              </div>

              <p className="mt-3 text-xs text-text-muted">
                Alerts reuse your configured Email and Telegram channels and are
                automatically suppressed during active maintenance windows.
              </p>

              {policies && (
                <div className="mt-4 space-y-3">
                  {POLICY_ITEMS.map(({ key, label, description }) => (
                    <label
                      key={key}
                      className="flex cursor-pointer items-start justify-between gap-3 rounded-lg border border-border bg-bg-subtle p-3"
                    >
                      <div>
                        <p className="text-xs font-medium text-text-primary">{label}</p>
                        <p className="mt-0.5 text-[11px] text-text-muted">
                          {description}
                        </p>
                      </div>
                      <input
                        type="checkbox"
                        checked={policies[key]}
                        onChange={(e) =>
                          setDraftPolicies((prev) => {
                            const base = prev ?? data?.alert_policies
                            return base ? { ...base, [key]: e.target.checked } : null
                          })
                        }
                        className="mt-0.5 h-4 w-4 rounded border-border accent-accent"
                      />
                    </label>
                  ))}

                  <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                    <span className="text-xs text-text-muted">
                      {feedback ?? 'Changes apply immediately to future checks.'}
                    </span>
                    <Button
                      size="sm"
                      onClick={() => void handleSavePolicies()}
                      disabled={updateAlertPolicies.isPending}
                    >
                      {updateAlertPolicies.isPending
                        ? 'Saving...'
                        : 'Save Alert Policies'}
                    </Button>
                  </div>
                </div>
              )}
            </Card>
          </div>
        </>
      )}
    </div>
  )
}
