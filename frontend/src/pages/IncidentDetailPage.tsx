import { ArrowLeft, Clock, ExternalLink, Globe, HeartPulse } from 'lucide-react'
import { Link, useParams } from 'react-router'
import { Badge, Card, ErrorState, Skeleton } from '../components/ui'
import { useIncidentDetail } from '../hooks'
import { formatApiError, formatDateTime, formatDurationSeconds } from '../utils'

export function IncidentDetailPage() {
  const { id } = useParams<{ id: string }>()
  const incidentId = id && /^\d+$/.test(id) ? Number(id) : null

  const { data, isPending, isFetching, isError, error, refetch } =
    useIncidentDetail(incidentId)

  const incident = data?.data
  const checks = data?.checks ?? []

  return (
    <div className="space-y-6">
      <div>
        <Link
          to="/incidents"
          className="inline-flex items-center gap-1.5 text-xs font-medium text-text-secondary transition-colors hover:text-text-primary"
        >
          <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
          <span>Back to Incidents</span>
        </Link>
      </div>

      {incidentId === null ? (
        <ErrorState
          title="Invalid incident ID"
          message="The requested incident identifier is not valid."
        />
      ) : isError ? (
        <ErrorState
          title="Unable to load incident details"
          message={formatApiError(error)}
          onRetry={() => void refetch()}
          isRetrying={isFetching}
        />
      ) : isPending || !incident ? (
        <Card className="space-y-4 p-6">
          <Skeleton className="h-6 w-64" />
          <Skeleton className="h-4 w-96" />
          <div className="grid grid-cols-1 gap-4 pt-2 sm:grid-cols-3">
            <Skeleton className="h-20 w-full rounded-xl" />
            <Skeleton className="h-20 w-full rounded-xl" />
            <Skeleton className="h-20 w-full rounded-xl" />
          </div>
        </Card>
      ) : (
        <>
          <Card className="space-y-5 p-6">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
              <div className="space-y-1.5">
                <div className="flex flex-wrap items-center gap-2.5">
                  <Badge tone={incident.status === 'open' ? 'error' : 'ok'} showDot>
                    {incident.status === 'open' ? 'Open Incident' : 'Resolved'}
                  </Badge>
                  {incident.source_type === 'heartbeat' && (
                    <Badge tone="neutral">Heartbeat Monitor</Badge>
                  )}
                  <span className="font-mono text-xs text-text-muted">
                    Incident #{incident.id}
                  </span>
                </div>
                <h1 className="text-xl font-bold tracking-tight text-text-primary sm:text-2xl">
                  {incident.title}
                </h1>
                {incident.description && (
                  <p className="text-sm text-text-secondary">{incident.description}</p>
                )}
              </div>

              {incident.monitor && (
                <div className="rounded-xl border border-border bg-bg-subtle px-3.5 py-2.5 text-xs">
                  <p className="inline-flex items-center gap-1.5 font-semibold text-text-primary">
                    <Globe className="h-3.5 w-3.5 text-text-muted" aria-hidden="true" />
                    {incident.monitor.name}
                  </p>
                  <a
                    href={incident.monitor.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="mt-1 flex items-center gap-1 font-mono text-text-secondary hover:text-accent"
                  >
                    <span className="truncate">{incident.monitor.url}</span>
                    <ExternalLink className="h-3 w-3 shrink-0" aria-hidden="true" />
                  </a>
                </div>
              )}

              {incident.heartbeat_monitor && (
                <div className="rounded-xl border border-border bg-bg-subtle px-3.5 py-2.5 text-xs">
                  <p className="inline-flex items-center gap-1.5 font-semibold text-text-primary">
                    <HeartPulse className="h-3.5 w-3.5 text-accent" aria-hidden="true" />
                    {incident.heartbeat_monitor.name}
                  </p>
                  <Link
                    to={`/heartbeats/${incident.heartbeat_monitor.id}`}
                    className="mt-1 flex items-center gap-1 font-mono text-accent hover:text-accent-hover"
                  >
                    <span>View Heartbeat Monitor</span>
                    <ExternalLink className="h-3 w-3 shrink-0" aria-hidden="true" />
                  </Link>
                </div>
              )}
            </div>

            <dl className="grid grid-cols-1 gap-3 border-t border-border pt-5 sm:grid-cols-3">
              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                  Started At
                </dt>
                <dd className="mt-1 text-sm font-semibold text-text-primary">
                  {formatDateTime(incident.started_at)}
                </dd>
              </div>
              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                  Resolved At
                </dt>
                <dd className="mt-1 text-sm font-semibold text-text-primary">
                  {incident.resolved_at
                    ? formatDateTime(incident.resolved_at)
                    : 'Ongoing'}
                </dd>
              </div>
              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                  Outage Duration
                </dt>
                <dd className="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold tabular-nums text-text-primary">
                  <Clock className="h-3.5 w-3.5 text-text-muted" aria-hidden="true" />
                  {formatDurationSeconds(incident.duration_seconds)}
                </dd>
              </div>
            </dl>
          </Card>

          <Card padded={false} className="overflow-hidden">
            <div className="border-b border-border px-5 py-4">
              <h2 className="text-sm font-semibold text-text-primary">
                Surrounding Check Results
              </h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Recorded checks around this incident window
              </p>
            </div>

            {checks.length === 0 ? (
              <p className="px-5 py-6 text-sm text-text-secondary">
                {incident.source_type === 'heartbeat'
                  ? 'External heartbeat incidents are driven by missed push pings rather than outbound HTTP checks.'
                  : 'No check logs recorded for this incident window.'}
              </p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full min-w-[540px] border-collapse text-left text-sm">
                  <thead>
                    <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                      <th scope="col" className="px-5 py-3">
                        Checked At
                      </th>
                      <th scope="col" className="px-4 py-3">
                        Status
                      </th>
                      <th scope="col" className="px-4 py-3">
                        HTTP Code
                      </th>
                      <th scope="col" className="px-4 py-3 text-right">
                        Latency
                      </th>
                      <th scope="col" className="px-5 py-3">
                        Error / Result
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {checks.map((check) => (
                      <tr key={check.id}>
                        <td className="px-5 py-3 text-xs whitespace-nowrap text-text-secondary">
                          {formatDateTime(check.checked_at)}
                        </td>
                        <td className="px-4 py-3">
                          <Badge tone={check.status === 'up' ? 'ok' : 'error'} showDot>
                            {check.status === 'up' ? 'Up' : 'Down'}
                          </Badge>
                        </td>
                        <td className="px-4 py-3 font-mono text-xs text-text-primary">
                          {check.http_status_code ?? '—'}
                        </td>
                        <td className="px-4 py-3 text-right font-mono text-xs tabular-nums text-text-primary">
                          {check.response_time_ms !== null
                            ? `${check.response_time_ms} ms`
                            : '—'}
                        </td>
                        <td className="px-5 py-3 text-xs text-text-secondary">
                          {check.error_message ?? 'Check passed'}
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
    </div>
  )
}
