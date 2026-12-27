import {
  AlertCircle,
  AlertTriangle,
  ArrowLeft,
  CheckCircle2,
  ChevronRight,
  Clock,
  Edit3,
  HeartPulse,
  KeyRound,
  Pause,
  Play,
  RefreshCw,
  Trash2,
  X,
} from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { HeartbeatFormModal, HeartbeatTokenModal } from '../components/heartbeats'
import {
  Badge,
  Button,
  Card,
  EmptyState,
  ErrorState,
  PaginationControls,
  Skeleton,
  Spinner,
} from '../components/ui'
import {
  useHeartbeat,
  useHeartbeatEvents,
  useHeartbeatIncidents,
  useHeartbeatMutations,
} from '../hooks'
import type {
  HeartbeatDisplayStatus,
  HeartbeatPayload,
  HeartbeatSetupSecret,
} from '../types'
import {
  cn,
  formatApiError,
  formatDateTime,
  formatDurationSeconds,
  formatIntervalMinutes,
  formatRelativeTimestamp,
} from '../utils'

function statusBadge(status: HeartbeatDisplayStatus): {
  tone: 'ok' | 'error' | 'pending' | 'neutral'
  label: string
} {
  switch (status) {
    case 'healthy':
      return { tone: 'ok', label: 'Healthy' }
    case 'down':
      return { tone: 'error', label: 'Down' }
    case 'paused':
      return { tone: 'neutral', label: 'Paused' }
    default:
      return { tone: 'pending', label: 'Awaiting Ping' }
  }
}

export function HeartbeatDetailPage() {
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const heartbeatId = id && /^\d+$/.test(id) ? Number(id) : null

  const [eventsPage, setEventsPage] = useState(1)
  const [incidentsPage, setIncidentsPage] = useState(1)
  const [feedback, setFeedback] = useState<{
    tone: 'ok' | 'error'
    message: string
  } | null>(null)

  const [editOpen, setEditOpen] = useState(false)
  const [editServerError, setEditServerError] = useState<unknown>(null)
  const [confirmRegen, setConfirmRegen] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [regeneratedSetup, setRegeneratedSetup] = useState<HeartbeatSetupSecret | null>(
    null,
  )

  const detailQuery = useHeartbeat(heartbeatId)
  const eventsQuery = useHeartbeatEvents(heartbeatId, eventsPage)
  const incidentsQuery = useHeartbeatIncidents(heartbeatId, incidentsPage)
  const mutations = useHeartbeatMutations()

  const monitor = detailQuery.data?.data
  const events = eventsQuery.data?.data ?? []
  const eventsMeta = eventsQuery.data?.meta
  const incidents = incidentsQuery.data?.data ?? []
  const incidentsMeta = incidentsQuery.data?.meta

  async function handleUpdate(payload: HeartbeatPayload) {
    if (!monitor) return
    setEditServerError(null)
    setFeedback(null)
    try {
      const res = await mutations.updateHeartbeat.mutateAsync({
        id: monitor.id,
        payload,
      })
      setEditOpen(false)
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setEditServerError(err)
    }
  }

  async function handleTogglePause() {
    if (!monitor) return
    setFeedback(null)
    try {
      const res = monitor.is_active
        ? await mutations.pauseHeartbeat.mutateAsync(monitor.id)
        : await mutations.resumeHeartbeat.mutateAsync(monitor.id)
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleRegenerate() {
    if (!monitor) return
    setFeedback(null)
    try {
      const res = await mutations.regenerateToken.mutateAsync(monitor.id)
      setConfirmRegen(false)
      setRegeneratedSetup(res.setup)
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleDelete() {
    if (!monitor) return
    setFeedback(null)
    try {
      await mutations.deleteHeartbeat.mutateAsync(monitor.id)
      navigate('/heartbeats', { replace: true })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  return (
    <div className="space-y-6">
      <div>
        <Link
          to="/heartbeats"
          className="inline-flex items-center gap-1.5 text-xs font-medium text-text-secondary transition-colors hover:text-text-primary"
        >
          <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
          <span>Back to Heartbeats</span>
        </Link>
      </div>

      {feedback && (
        <div
          role={feedback.tone === 'error' ? 'alert' : 'status'}
          className={cn(
            'flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
            feedback.tone === 'ok'
              ? 'border-status-ok-border bg-status-ok-bg text-status-ok'
              : 'border-status-error-border bg-status-error-bg text-status-error',
          )}
        >
          <div className="flex items-start gap-2.5">
            {feedback.tone === 'ok' ? (
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            ) : (
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            )}
            <span>{feedback.message}</span>
          </div>
          <button
            type="button"
            onClick={() => setFeedback(null)}
            aria-label="Dismiss notification"
            className="shrink-0 cursor-pointer rounded-md p-0.5 opacity-75 hover:opacity-100"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
      )}

      {heartbeatId === null ? (
        <ErrorState
          title="Invalid heartbeat ID"
          message="The requested heartbeat monitor identifier is not valid."
        />
      ) : detailQuery.isError ? (
        <ErrorState
          title="Unable to load heartbeat monitor"
          message={formatApiError(detailQuery.error)}
          onRetry={() => void detailQuery.refetch()}
          isRetrying={detailQuery.isFetching}
        />
      ) : detailQuery.isPending || !monitor ? (
        <Card className="space-y-4 p-6">
          <Skeleton className="h-7 w-64" />
          <Skeleton className="h-4 w-96" />
          <div className="grid grid-cols-1 gap-4 pt-2 sm:grid-cols-4">
            <Skeleton className="h-20 w-full rounded-xl" />
            <Skeleton className="h-20 w-full rounded-xl" />
            <Skeleton className="h-20 w-full rounded-xl" />
            <Skeleton className="h-20 w-full rounded-xl" />
          </div>
        </Card>
      ) : (
        <>
          <Card className="space-y-5 p-6">
            <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
              <div className="space-y-1.5">
                <div className="flex flex-wrap items-center gap-2.5">
                  <Badge tone={statusBadge(monitor.display_status).tone} showDot>
                    {statusBadge(monitor.display_status).label}
                  </Badge>
                  <span className="font-mono text-xs text-text-muted">
                    {monitor.public_id}
                  </span>
                  <span className="font-mono text-xs text-text-muted">
                    Token: {monitor.token_prefix}••••••••
                  </span>
                </div>
                <h1 className="text-xl font-bold tracking-tight text-text-primary sm:text-2xl">
                  {monitor.name}
                </h1>
                {monitor.description && (
                  <p className="text-sm text-text-secondary">{monitor.description}</p>
                )}
              </div>

              <div className="flex flex-wrap items-center gap-2">
                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => {
                    void detailQuery.refetch()
                    void eventsQuery.refetch()
                    void incidentsQuery.refetch()
                  }}
                  disabled={detailQuery.isFetching}
                >
                  <RefreshCw
                    className={
                      detailQuery.isFetching ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'
                    }
                    aria-hidden="true"
                  />
                  <span>Refresh</span>
                </Button>

                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => {
                    setEditServerError(null)
                    setEditOpen(true)
                  }}
                >
                  <Edit3 className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Edit</span>
                </Button>

                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => void handleTogglePause()}
                  disabled={
                    mutations.pauseHeartbeat.isPending ||
                    mutations.resumeHeartbeat.isPending
                  }
                >
                  {monitor.is_active ? (
                    <>
                      <Pause className="h-3.5 w-3.5" aria-hidden="true" />
                      <span>Pause</span>
                    </>
                  ) : (
                    <>
                      <Play className="h-3.5 w-3.5" aria-hidden="true" />
                      <span>Resume</span>
                    </>
                  )}
                </Button>

                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => setConfirmRegen(true)}
                >
                  <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Regenerate Token</span>
                </Button>

                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => setConfirmDelete(true)}
                  className="border-status-error-border text-status-error hover:bg-status-error-bg"
                >
                  <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Delete</span>
                </Button>
              </div>
            </div>

            <dl className="grid grid-cols-1 gap-3 border-t border-border pt-5 sm:grid-cols-2 lg:grid-cols-4">
              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                  Last Heartbeat
                </dt>
                <dd className="mt-1 text-sm font-semibold text-text-primary">
                  {monitor.last_heartbeat_at
                    ? formatDateTime(monitor.last_heartbeat_at)
                    : 'Not yet received'}
                </dd>
                {monitor.last_heartbeat_at && (
                  <p className="mt-0.5 text-xs text-text-muted">
                    {formatRelativeTimestamp(monitor.last_heartbeat_at)}
                  </p>
                )}
              </div>

              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                  Expected Interval
                </dt>
                <dd className="mt-1 text-sm font-semibold text-text-primary">
                  Every {formatIntervalMinutes(monitor.expected_interval_minutes)}
                </dd>
                <p className="mt-0.5 text-xs text-text-muted">
                  {monitor.expected_interval_minutes} min
                </p>
              </div>

              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                  Grace Period
                </dt>
                <dd className="mt-1 text-sm font-semibold text-text-primary">
                  +{formatIntervalMinutes(monitor.grace_period_minutes)}
                </dd>
                <p className="mt-0.5 text-xs text-text-muted">
                  Tolerance before alerting
                </p>
              </div>

              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                  Next Expected
                </dt>
                <dd className="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold text-text-primary">
                  <Clock className="h-3.5 w-3.5 text-text-muted" aria-hidden="true" />
                  <span>
                    {monitor.next_expected_at
                      ? formatDateTime(monitor.next_expected_at)
                      : 'Waiting for ping'}
                  </span>
                </dd>
                {monitor.deadline_at && (
                  <p className="mt-0.5 text-xs text-text-muted">
                    Alert after {formatDateTime(monitor.deadline_at)}
                  </p>
                )}
              </div>
            </dl>

            <p className="text-xs text-text-muted">
              Secret tokens are hashed with SHA-256 and never displayed after initial
              setup. If you lost the endpoint URL, use{' '}
              <strong className="text-text-secondary">Regenerate Token</strong> to issue a
              new secret and revoke the old one.
            </p>
          </Card>

          {/* Heartbeat History & Incident History */}
          <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
            {/* Heartbeat Event Timeline */}
            <Card padded={false} className="overflow-hidden">
              <div className="border-b border-border px-5 py-4">
                <h2 className="text-sm font-semibold text-text-primary">
                  Heartbeat History Timeline
                </h2>
                <p className="mt-0.5 text-xs text-text-muted">
                  Incoming heartbeat pings recorded for this monitor (
                  {monitor.events_count ?? eventsMeta?.total ?? 0} total)
                </p>
              </div>

              {eventsQuery.isError ? (
                <div className="p-5">
                  <ErrorState
                    title="Unable to load heartbeat history"
                    message={formatApiError(eventsQuery.error)}
                    onRetry={() => void eventsQuery.refetch()}
                  />
                </div>
              ) : eventsQuery.isPending ? (
                <div className="space-y-3 p-5">
                  <Skeleton className="h-12 w-full rounded-lg" />
                  <Skeleton className="h-12 w-full rounded-lg" />
                </div>
              ) : events.length === 0 ? (
                <div className="p-5">
                  <EmptyState
                    compact
                    icon={HeartPulse}
                    title="No heartbeats received yet"
                    description="Send an HTTP POST request to this monitor's secret endpoint from your script or cron job."
                  />
                </div>
              ) : (
                <>
                  <ul className="divide-y divide-border">
                    {events.map((ev) => (
                      <li
                        key={ev.id}
                        className="flex flex-col gap-1.5 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                      >
                        <div className="min-w-0 space-y-1">
                          <div className="flex flex-wrap items-center gap-2">
                            <Badge tone="ok" showDot>
                              Received
                            </Badge>
                            <span className="text-xs font-medium text-text-primary">
                              {formatDateTime(ev.received_at)}
                            </span>
                          </div>
                          {ev.user_agent && (
                            <p className="truncate font-mono text-[11px] text-text-muted">
                              {ev.user_agent}
                            </p>
                          )}
                          {ev.metadata && Object.keys(ev.metadata).length > 0 && (
                            <div className="flex flex-wrap gap-1.5 pt-0.5">
                              {Object.entries(ev.metadata).map(([k, v]) => (
                                <span
                                  key={k}
                                  className="rounded-md border border-border bg-bg-subtle px-1.5 py-0.5 font-mono text-[10px] text-text-secondary"
                                >
                                  {k}: {v}
                                </span>
                              ))}
                            </div>
                          )}
                        </div>
                        <span className="shrink-0 text-xs text-text-muted">
                          {formatRelativeTimestamp(ev.received_at)}
                        </span>
                      </li>
                    ))}
                  </ul>
                  {eventsMeta && eventsMeta.last_page > 1 && (
                    <PaginationControls
                      currentPage={eventsMeta.current_page}
                      lastPage={eventsMeta.last_page}
                      total={eventsMeta.total}
                      from={eventsMeta.from}
                      to={eventsMeta.to}
                      onPageChange={setEventsPage}
                      itemLabel="events"
                    />
                  )}
                </>
              )}
            </Card>

            {/* Missed Heartbeat Incidents */}
            <Card padded={false} className="overflow-hidden">
              <div className="border-b border-border px-5 py-4">
                <h2 className="text-sm font-semibold text-text-primary">
                  Incident History
                </h2>
                <p className="mt-0.5 text-xs text-text-muted">
                  Missed heartbeat outages and automatic recoveries
                </p>
              </div>

              {incidentsQuery.isError ? (
                <div className="p-5">
                  <ErrorState
                    title="Unable to load heartbeat incidents"
                    message={formatApiError(incidentsQuery.error)}
                    onRetry={() => void incidentsQuery.refetch()}
                  />
                </div>
              ) : incidentsQuery.isPending ? (
                <div className="space-y-3 p-5">
                  <Skeleton className="h-12 w-full rounded-lg" />
                  <Skeleton className="h-12 w-full rounded-lg" />
                </div>
              ) : incidents.length === 0 ? (
                <div className="p-5">
                  <EmptyState
                    compact
                    icon={AlertTriangle}
                    title="No missed heartbeat incidents"
                    description="If a heartbeat fails to arrive before the expected deadline + grace period, an incident will open here."
                  />
                </div>
              ) : (
                <>
                  <ul className="divide-y divide-border">
                    {incidents.map((inc) => (
                      <li key={inc.id}>
                        <Link
                          to={`/incidents/${inc.id}`}
                          className="flex items-center justify-between gap-3 px-5 py-3.5 transition-colors hover:bg-surface-hover"
                        >
                          <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                              <Badge
                                tone={inc.status === 'open' ? 'error' : 'ok'}
                                showDot
                              >
                                {inc.status === 'open' ? 'Open' : 'Resolved'}
                              </Badge>
                              <p className="truncate text-xs font-semibold text-text-primary">
                                {inc.title}
                              </p>
                            </div>
                            <p className="text-xs text-text-muted">
                              Started {formatDateTime(inc.started_at)} · Duration{' '}
                              {formatDurationSeconds(inc.duration_seconds)}
                            </p>
                          </div>
                          <ChevronRight
                            className="h-4 w-4 shrink-0 text-text-muted"
                            aria-hidden="true"
                          />
                        </Link>
                      </li>
                    ))}
                  </ul>
                  {incidentsMeta && incidentsMeta.last_page > 1 && (
                    <PaginationControls
                      currentPage={incidentsMeta.current_page}
                      lastPage={incidentsMeta.last_page}
                      total={incidentsMeta.total}
                      from={incidentsMeta.from}
                      to={incidentsMeta.to}
                      onPageChange={setIncidentsPage}
                      itemLabel="incidents"
                    />
                  )}
                </>
              )}
            </Card>
          </div>

          <HeartbeatFormModal
            isOpen={editOpen}
            mode="edit"
            initialMonitor={monitor}
            isSubmitting={mutations.updateHeartbeat.isPending}
            serverError={editServerError}
            onClose={() => setEditOpen(false)}
            onSubmit={handleUpdate}
          />

          <HeartbeatTokenModal
            isOpen={regeneratedSetup !== null}
            monitorName={monitor.name}
            setup={regeneratedSetup}
            reason="regenerated"
            onClose={() => setRegeneratedSetup(null)}
          />

          {confirmRegen && (
            <div
              role="dialog"
              aria-modal="true"
              aria-labelledby="detail-regen-title"
              className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            >
              <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-6 shadow-xl">
                <h2
                  id="detail-regen-title"
                  className="text-base font-semibold text-text-primary"
                >
                  Regenerate Heartbeat Token?
                </h2>
                <p className="mt-2 text-xs leading-relaxed text-text-secondary">
                  The existing token for{' '}
                  <strong className="text-text-primary">{monitor.name}</strong> will be
                  revoked immediately and return HTTP 404 for any external script still
                  using it.
                </p>
                <div className="mt-5 flex justify-end gap-2">
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => setConfirmRegen(false)}
                    disabled={mutations.regenerateToken.isPending}
                  >
                    Cancel
                  </Button>
                  <Button
                    variant="primary"
                    size="sm"
                    onClick={() => void handleRegenerate()}
                    disabled={mutations.regenerateToken.isPending}
                  >
                    {mutations.regenerateToken.isPending && (
                      <Spinner className="h-3.5 w-3.5" />
                    )}
                    <span>Revoke &amp; Regenerate</span>
                  </Button>
                </div>
              </div>
            </div>
          )}

          {confirmDelete && (
            <div
              role="dialog"
              aria-modal="true"
              aria-labelledby="detail-delete-title"
              className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            >
              <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-6 shadow-xl">
                <h2
                  id="detail-delete-title"
                  className="text-base font-semibold text-text-primary"
                >
                  Delete Heartbeat Monitor?
                </h2>
                <p className="mt-2 text-xs leading-relaxed text-text-secondary">
                  Are you sure you want to delete{' '}
                  <strong className="text-text-primary">{monitor.name}</strong>? Its
                  heartbeat endpoint will immediately stop accepting pings.
                </p>
                <div className="mt-5 flex justify-end gap-2">
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => setConfirmDelete(false)}
                    disabled={mutations.deleteHeartbeat.isPending}
                  >
                    Cancel
                  </Button>
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => void handleDelete()}
                    disabled={mutations.deleteHeartbeat.isPending}
                    className="border-status-error-border bg-status-error-bg text-status-error hover:opacity-90"
                  >
                    {mutations.deleteHeartbeat.isPending && (
                      <Spinner className="h-3.5 w-3.5" />
                    )}
                    <span>Delete Monitor</span>
                  </Button>
                </div>
              </div>
            </div>
          )}
        </>
      )}
    </div>
  )
}
