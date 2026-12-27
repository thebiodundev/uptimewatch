import {
  AlertCircle,
  CheckCircle2,
  Clock,
  Edit3,
  HeartPulse,
  KeyRound,
  Pause,
  Play,
  Plus,
  RefreshCw,
  Search,
  Trash2,
  X,
} from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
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
import { useHeartbeatMutations, useHeartbeats } from '../hooks'
import type {
  HeartbeatDisplayStatus,
  HeartbeatFilterStatus,
  HeartbeatMonitor,
  HeartbeatPayload,
  HeartbeatSetupSecret,
} from '../types'
import {
  cn,
  formatApiError,
  formatDateTime,
  formatIntervalMinutes,
  formatRelativeTimestamp,
} from '../utils'

const STATUS_FILTERS: ReadonlyArray<{ value: HeartbeatFilterStatus; label: string }> = [
  { value: 'all', label: 'All' },
  { value: 'healthy', label: 'Healthy' },
  { value: 'down', label: 'Down' },
  { value: 'pending', label: 'Awaiting Ping' },
  { value: 'paused', label: 'Paused' },
]

function statusBadgeProps(status: HeartbeatDisplayStatus): {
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

export function HeartbeatsPage() {
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState<HeartbeatFilterStatus>('all')
  const [page, setPage] = useState(1)
  const [feedback, setFeedback] = useState<{
    tone: 'ok' | 'error'
    message: string
  } | null>(null)

  // Modals state
  const [formOpen, setFormOpen] = useState(false)
  const [editingMonitor, setEditingMonitor] = useState<HeartbeatMonitor | null>(null)
  const [formServerError, setFormServerError] = useState<unknown>(null)

  const [oneTimeSetup, setOneTimeSetup] = useState<{
    monitorName: string
    setup: HeartbeatSetupSecret
    reason: 'created' | 'regenerated'
  } | null>(null)

  const [confirmRegen, setConfirmRegen] = useState<HeartbeatMonitor | null>(null)
  const [confirmDelete, setConfirmDelete] = useState<HeartbeatMonitor | null>(null)

  const listQuery = useHeartbeats({
    page,
    perPage: 15,
    search,
    status: statusFilter,
  })
  const mutations = useHeartbeatMutations()

  const heartbeats = listQuery.data?.data ?? []
  const meta = listQuery.data?.meta
  const summary = listQuery.data?.summary

  function openCreateModal() {
    setEditingMonitor(null)
    setFormServerError(null)
    setFormOpen(true)
  }

  function openEditModal(monitor: HeartbeatMonitor) {
    setEditingMonitor(monitor)
    setFormServerError(null)
    setFormOpen(true)
  }

  async function handleFormSubmit(payload: HeartbeatPayload) {
    setFormServerError(null)
    setFeedback(null)
    try {
      if (editingMonitor) {
        const res = await mutations.updateHeartbeat.mutateAsync({
          id: editingMonitor.id,
          payload,
        })
        setFormOpen(false)
        setEditingMonitor(null)
        setFeedback({ tone: 'ok', message: res.message })
      } else {
        const res = await mutations.createHeartbeat.mutateAsync(payload)
        setFormOpen(false)
        setOneTimeSetup({
          monitorName: res.data.name,
          setup: res.setup,
          reason: 'created',
        })
        setFeedback({ tone: 'ok', message: res.message })
      }
    } catch (err: unknown) {
      setFormServerError(err)
    }
  }

  async function handleTogglePause(monitor: HeartbeatMonitor) {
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

  async function handleConfirmRegenerate() {
    if (!confirmRegen) return
    setFeedback(null)
    try {
      const res = await mutations.regenerateToken.mutateAsync(confirmRegen.id)
      setConfirmRegen(null)
      setOneTimeSetup({
        monitorName: res.data.name,
        setup: res.setup,
        reason: 'regenerated',
      })
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleConfirmDelete() {
    if (!confirmDelete) return
    setFeedback(null)
    try {
      const res = await mutations.deleteHeartbeat.mutateAsync(confirmDelete.id)
      setConfirmDelete(null)
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-text-primary">
            Heartbeats
          </h1>
          <p className="mt-1 text-sm text-text-secondary">
            Monitor cron jobs, backups, queue workers, and scheduled scripts that push
            periodic HTTP heartbeats into UptimeWatch.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2.5">
          <Button
            variant="secondary"
            size="sm"
            onClick={() => void listQuery.refetch()}
            disabled={listQuery.isFetching}
          >
            <RefreshCw
              className={
                listQuery.isFetching ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'
              }
              aria-hidden="true"
            />
            <span>Refresh</span>
          </Button>
          <Button variant="primary" size="sm" onClick={openCreateModal}>
            <Plus className="h-4 w-4" aria-hidden="true" />
            <span>Create Heartbeat</span>
          </Button>
        </div>
      </div>

      {/* Feedback Banner */}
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

      {/* Summary Cards */}
      <section
        aria-label="Heartbeat summary metrics"
        className="grid grid-cols-2 gap-4 lg:grid-cols-4"
      >
        {listQuery.isPending ? (
          Array.from({ length: 4 }).map((_, index) => (
            <Card key={index} className="space-y-2 p-4">
              <Skeleton className="h-3.5 w-24" />
              <Skeleton className="h-7 w-14" />
            </Card>
          ))
        ) : (
          <>
            <Card className="p-4">
              <p className="text-xs font-medium text-text-muted">Total Heartbeats</p>
              <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-text-primary">
                {summary?.total ?? 0}
              </p>
              <p className="mt-1 text-xs text-text-muted">
                {summary?.pending ?? 0} awaiting first ping
              </p>
            </Card>

            <Card className="p-4">
              <p className="text-xs font-medium text-text-muted">Healthy</p>
              <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-status-ok">
                {summary?.healthy ?? 0}
              </p>
              <p className="mt-1 text-xs text-text-muted">Reporting on schedule</p>
            </Card>

            <Card className="p-4">
              <p className="text-xs font-medium text-text-muted">Down / Missed</p>
              <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-status-error">
                {summary?.down ?? 0}
              </p>
              <p className="mt-1 text-xs text-text-muted">Overdue past grace window</p>
            </Card>

            <Card className="p-4">
              <p className="text-xs font-medium text-text-muted">Paused</p>
              <p className="mt-2 font-mono text-2xl font-bold tabular-nums text-text-primary">
                {summary?.paused ?? 0}
              </p>
              <p className="mt-1 text-xs text-text-muted">Skipped by scheduler</p>
            </Card>
          </>
        )}
      </section>

      {/* Main List Card */}
      <Card padded={false} className="overflow-hidden">
        <div className="flex flex-col gap-3 border-b border-border px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
          <div className="relative w-full sm:max-w-xs">
            <Search
              className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-text-muted"
              aria-hidden="true"
            />
            <input
              type="search"
              value={search}
              onChange={(event) => {
                setSearch(event.target.value)
                setPage(1)
              }}
              placeholder="Search heartbeats..."
              aria-label="Search heartbeat monitors"
              className="h-9 w-full rounded-lg border border-border bg-bg-subtle pr-3 pl-9 text-sm text-text-primary focus:border-accent focus:bg-surface"
            />
          </div>

          <div
            role="group"
            aria-label="Filter heartbeats by status"
            className="inline-flex flex-wrap items-center gap-1 rounded-xl border border-border bg-bg-subtle p-1"
          >
            {STATUS_FILTERS.map((option) => {
              const isActive = statusFilter === option.value
              return (
                <button
                  key={option.value}
                  type="button"
                  aria-pressed={isActive}
                  onClick={() => {
                    setStatusFilter(option.value)
                    setPage(1)
                  }}
                  className={cn(
                    'cursor-pointer rounded-lg px-2.5 py-1 text-xs font-medium transition-colors',
                    isActive
                      ? 'bg-surface text-text-primary shadow-surface-sm'
                      : 'text-text-secondary hover:text-text-primary',
                  )}
                >
                  {option.label}
                </button>
              )
            })}
          </div>
        </div>

        {listQuery.isError ? (
          <div className="p-5">
            <ErrorState
              title="Unable to load heartbeat monitors"
              message={formatApiError(listQuery.error)}
              onRetry={() => void listQuery.refetch()}
              isRetrying={listQuery.isFetching}
            />
          </div>
        ) : listQuery.isPending ? (
          <div className="divide-y divide-border p-4 sm:p-5">
            {Array.from({ length: 3 }).map((_, index) => (
              <div
                key={index}
                className="flex items-center justify-between gap-4 py-4 first:pt-0 last:pb-0"
              >
                <div className="space-y-2">
                  <Skeleton className="h-4 w-44" />
                  <Skeleton className="h-3.5 w-64" />
                </div>
                <Skeleton className="h-6 w-20 rounded-full" />
              </div>
            ))}
          </div>
        ) : heartbeats.length === 0 ? (
          <div className="p-6">
            <EmptyState
              icon={HeartPulse}
              title={
                search || statusFilter !== 'all'
                  ? 'No matching heartbeat monitors'
                  : 'No heartbeat monitors yet'
              }
              description={
                search || statusFilter !== 'all'
                  ? 'Adjust your search query or status filter to view other heartbeat monitors.'
                  : 'Create your first heartbeat monitor to receive a unique secret endpoint for cron jobs, backups, and background workers.'
              }
              action={
                !search && statusFilter === 'all' ? (
                  <Button variant="primary" size="sm" onClick={openCreateModal}>
                    <Plus className="h-4 w-4" aria-hidden="true" />
                    <span>Create Heartbeat</span>
                  </Button>
                ) : undefined
              }
            />
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full min-w-[780px] border-collapse text-left text-sm">
                <thead>
                  <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                    <th scope="col" className="px-5 py-3">
                      Monitor
                    </th>
                    <th scope="col" className="px-4 py-3">
                      Status
                    </th>
                    <th scope="col" className="px-4 py-3">
                      Schedule &amp; Grace
                    </th>
                    <th scope="col" className="px-4 py-3">
                      Last Heartbeat
                    </th>
                    <th scope="col" className="px-4 py-3">
                      Next Expected
                    </th>
                    <th scope="col" className="px-5 py-3 text-right">
                      Actions
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {heartbeats.map((hb) => {
                    const badge = statusBadgeProps(hb.display_status)
                    return (
                      <tr
                        key={hb.id}
                        className="transition-colors hover:bg-surface-hover"
                      >
                        <td className="px-5 py-3.5">
                          <Link
                            to={`/heartbeats/${hb.id}`}
                            className="block font-semibold text-text-primary hover:text-accent"
                          >
                            {hb.name}
                          </Link>
                          <p className="mt-0.5 truncate text-xs text-text-muted">
                            {hb.description ? hb.description : `ID: ${hb.public_id}`}
                          </p>
                        </td>

                        <td className="px-4 py-3.5 whitespace-nowrap">
                          <Badge tone={badge.tone} showDot>
                            {badge.label}
                          </Badge>
                        </td>

                        <td className="px-4 py-3.5 whitespace-nowrap text-xs text-text-secondary">
                          <p className="font-medium text-text-primary">
                            Every {formatIntervalMinutes(hb.expected_interval_minutes)}
                          </p>
                          <p className="text-text-muted">
                            +{formatIntervalMinutes(hb.grace_period_minutes)} grace
                          </p>
                        </td>

                        <td className="px-4 py-3.5 whitespace-nowrap text-xs text-text-secondary">
                          {hb.last_heartbeat_at ? (
                            <span title={formatDateTime(hb.last_heartbeat_at)}>
                              {formatRelativeTimestamp(hb.last_heartbeat_at)}
                            </span>
                          ) : (
                            <span className="text-text-muted">Never received</span>
                          )}
                        </td>

                        <td className="px-4 py-3.5 whitespace-nowrap text-xs text-text-secondary">
                          {hb.next_expected_at ? (
                            <span
                              className="inline-flex items-center gap-1"
                              title={formatDateTime(hb.next_expected_at)}
                            >
                              <Clock
                                className="h-3 w-3 text-text-muted"
                                aria-hidden="true"
                              />
                              {formatDateTime(hb.next_expected_at)}
                            </span>
                          ) : (
                            <span className="text-text-muted">—</span>
                          )}
                        </td>

                        <td className="px-5 py-3.5 whitespace-nowrap text-right">
                          <div className="inline-flex items-center justify-end gap-1">
                            <Button
                              variant="ghost"
                              size="sm"
                              aria-label={`Edit ${hb.name}`}
                              title="Edit"
                              onClick={() => openEditModal(hb)}
                            >
                              <Edit3 className="h-3.5 w-3.5" aria-hidden="true" />
                            </Button>

                            <Button
                              variant="ghost"
                              size="sm"
                              aria-label={
                                hb.is_active ? `Pause ${hb.name}` : `Resume ${hb.name}`
                              }
                              title={hb.is_active ? 'Pause' : 'Resume'}
                              onClick={() => void handleTogglePause(hb)}
                              disabled={
                                mutations.pauseHeartbeat.isPending ||
                                mutations.resumeHeartbeat.isPending
                              }
                            >
                              {hb.is_active ? (
                                <Pause className="h-3.5 w-3.5" aria-hidden="true" />
                              ) : (
                                <Play className="h-3.5 w-3.5" aria-hidden="true" />
                              )}
                            </Button>

                            <Button
                              variant="ghost"
                              size="sm"
                              aria-label={`Regenerate token for ${hb.name}`}
                              title="Regenerate Secret Token"
                              onClick={() => setConfirmRegen(hb)}
                            >
                              <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                            </Button>

                            <Button
                              variant="ghost"
                              size="sm"
                              aria-label={`Delete ${hb.name}`}
                              title="Delete"
                              onClick={() => setConfirmDelete(hb)}
                              className="text-status-error hover:bg-status-error-bg"
                            >
                              <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            </Button>
                          </div>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            {meta && (
              <PaginationControls
                currentPage={meta.current_page}
                lastPage={meta.last_page}
                total={meta.total}
                from={meta.from}
                to={meta.to}
                onPageChange={setPage}
                itemLabel="heartbeats"
              />
            )}
          </>
        )}
      </Card>

      {/* Create / Edit Modal */}
      <HeartbeatFormModal
        isOpen={formOpen}
        mode={editingMonitor ? 'edit' : 'create'}
        initialMonitor={editingMonitor}
        isSubmitting={
          mutations.createHeartbeat.isPending || mutations.updateHeartbeat.isPending
        }
        serverError={formServerError}
        onClose={() => {
          setFormOpen(false)
          setEditingMonitor(null)
        }}
        onSubmit={handleFormSubmit}
      />

      {/* One-time Token Modal */}
      <HeartbeatTokenModal
        isOpen={oneTimeSetup !== null}
        monitorName={oneTimeSetup?.monitorName ?? ''}
        setup={oneTimeSetup?.setup ?? null}
        reason={oneTimeSetup?.reason ?? 'created'}
        onClose={() => setOneTimeSetup(null)}
      />

      {/* Confirm Regenerate Token Dialog */}
      {confirmRegen && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="regen-token-title"
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
          <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-6 shadow-xl">
            <h2
              id="regen-token-title"
              className="text-base font-semibold text-text-primary"
            >
              Regenerate Heartbeat Token?
            </h2>
            <p className="mt-2 text-xs leading-relaxed text-text-secondary">
              Regenerating the token for{' '}
              <strong className="text-text-primary">{confirmRegen.name}</strong> will{' '}
              <strong>immediately revoke</strong> the current token. Any scripts using the
              old endpoint will receive HTTP 404 until updated with the new secret.
            </p>
            <div className="mt-5 flex justify-end gap-2">
              <Button
                variant="secondary"
                size="sm"
                onClick={() => setConfirmRegen(null)}
                disabled={mutations.regenerateToken.isPending}
              >
                Cancel
              </Button>
              <Button
                variant="primary"
                size="sm"
                onClick={() => void handleConfirmRegenerate()}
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

      {/* Confirm Delete Dialog */}
      {confirmDelete && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="delete-hb-title"
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
          <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-6 shadow-xl">
            <h2
              id="delete-hb-title"
              className="text-base font-semibold text-text-primary"
            >
              Delete Heartbeat Monitor?
            </h2>
            <p className="mt-2 text-xs leading-relaxed text-text-secondary">
              Deleting <strong className="text-text-primary">{confirmDelete.name}</strong>{' '}
              will stop missed-heartbeat alerts and permanently invalidate its secret
              endpoint.
            </p>
            <div className="mt-5 flex justify-end gap-2">
              <Button
                variant="secondary"
                size="sm"
                onClick={() => setConfirmDelete(null)}
                disabled={mutations.deleteHeartbeat.isPending}
              >
                Cancel
              </Button>
              <Button
                variant="secondary"
                size="sm"
                onClick={() => void handleConfirmDelete()}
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
    </div>
  )
}
