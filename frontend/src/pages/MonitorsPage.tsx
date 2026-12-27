import { AlertCircle, CheckCircle2, Globe, Info, Plus, Search, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { MonitorFormModal, MonitorList } from '../components/monitors'
import {
  Badge,
  Button,
  Card,
  ConfirmDialog,
  EmptyState,
  ErrorState,
  PaginationControls,
} from '../components/ui'
import {
  useCheckMonitorNow,
  useCreateMonitor,
  useDeleteMonitor,
  useMonitors,
  usePauseMonitor,
  useResumeMonitor,
  useUpdateMonitor,
} from '../hooks'
import type { Monitor, MonitorFilterStatus, MonitorPayload } from '../types'
import { cn, formatApiError } from '../utils'

const filterOptions: ReadonlyArray<{ value: MonitorFilterStatus; label: string }> = [
  { value: 'all', label: 'All' },
  { value: 'active', label: 'Active' },
  { value: 'paused', label: 'Paused' },
]

interface FeedbackBanner {
  tone: 'ok' | 'info' | 'error'
  message: string
}

interface PendingManualCheck {
  monitorId: number
  monitorName: string
  previousCheckedAt: string | null
}

export function MonitorsPage() {
  const [statusFilter, setStatusFilter] = useState<MonitorFilterStatus>('all')
  const [searchInput, setSearchInput] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [page, setPage] = useState(1)

  const [formModalState, setFormModalState] = useState<{
    isOpen: boolean
    mode: 'create' | 'edit'
    monitor: Monitor | null
  }>({
    isOpen: false,
    mode: 'create',
    monitor: null,
  })
  const [monitorToDelete, setMonitorToDelete] = useState<Monitor | null>(null)
  const [togglingMonitorId, setTogglingMonitorId] = useState<number | null>(null)
  const [pendingManualCheck, setPendingManualCheck] = useState<PendingManualCheck | null>(
    null,
  )
  const [feedback, setFeedback] = useState<FeedbackBanner | null>(null)

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim())
      setPage(1)
    }, 250)

    return () => window.clearTimeout(timer)
  }, [searchInput])

  const {
    data: monitorsResponse,
    isPending,
    isFetching,
    isError,
    error,
    refetch,
  } = useMonitors(
    {
      page,
      perPage: 10,
      search: debouncedSearch,
      status: statusFilter,
    },
    { pollFast: pendingManualCheck !== null },
  )

  const createMutation = useCreateMonitor()
  const updateMutation = useUpdateMonitor()
  const pauseMutation = usePauseMonitor()
  const resumeMutation = useResumeMonitor()
  const deleteMutation = useDeleteMonitor()
  const checkNowMutation = useCheckMonitorNow()

  const monitors = monitorsResponse?.data ?? []
  const meta = monitorsResponse?.meta
  const totalConfigured = meta?.total_monitors ?? 0
  const hasFiltersActive = debouncedSearch.length > 0 || statusFilter !== 'all'

  // Observe when a manually queued check finishes executing in the queue worker
  useEffect(() => {
    if (!pendingManualCheck) {
      return
    }

    const updatedMonitor = monitors.find((m) => m.id === pendingManualCheck.monitorId)
    if (!updatedMonitor) {
      return
    }

    const latestCheckedAt = updatedMonitor.last_checked_at ?? null
    const completed =
      latestCheckedAt !== null &&
      latestCheckedAt !== pendingManualCheck.previousCheckedAt &&
      !updatedMonitor.check_in_progress

    if (!completed) {
      return
    }

    setPendingManualCheck(null)

    if (updatedMonitor.current_status === 'up' && !updatedMonitor.last_error) {
      const detail = [
        updatedMonitor.last_http_status
          ? `HTTP ${updatedMonitor.last_http_status}`
          : null,
        updatedMonitor.last_response_time_ms !== null &&
        updatedMonitor.last_response_time_ms !== undefined
          ? `${updatedMonitor.last_response_time_ms} ms`
          : null,
      ]
        .filter(Boolean)
        .join(' · ')

      setFeedback({
        tone: 'ok',
        message: detail
          ? `Check passed for "${updatedMonitor.name}" (${detail}).`
          : `Check passed for "${updatedMonitor.name}".`,
      })
    } else if (updatedMonitor.last_error) {
      setFeedback({
        tone: 'error',
        message: `Check failed for "${updatedMonitor.name}": ${updatedMonitor.last_error}`,
      })
    }
  }, [monitors, pendingManualCheck])

  function openCreateModal() {
    setFormModalState({ isOpen: true, mode: 'create', monitor: null })
  }

  function openEditModal(monitor: Monitor) {
    setFormModalState({ isOpen: true, mode: 'edit', monitor })
  }

  function closeFormModal() {
    setFormModalState((prev) => ({ ...prev, isOpen: false }))
  }

  async function handleFormSubmit(payload: MonitorPayload) {
    if (formModalState.mode === 'edit' && formModalState.monitor) {
      const response = await updateMutation.mutateAsync({
        id: formModalState.monitor.id,
        payload,
      })
      closeFormModal()
      setFeedback({
        tone: 'ok',
        message: response.message || `Updated "${payload.name}" successfully.`,
      })
    } else {
      const response = await createMutation.mutateAsync(payload)
      closeFormModal()
      setPage(1)
      setFeedback({
        tone: 'ok',
        message: response.message || `Added "${payload.name}" successfully.`,
      })
    }
  }

  async function handlePause(monitor: Monitor) {
    setTogglingMonitorId(monitor.id)
    try {
      const response = await pauseMutation.mutateAsync(monitor.id)
      setFeedback({
        tone: 'ok',
        message: response.message || `Paused "${monitor.name}".`,
      })
    } catch (mutationError: unknown) {
      setFeedback({
        tone: 'error',
        message: formatApiError(mutationError),
      })
    } finally {
      setTogglingMonitorId(null)
    }
  }

  async function handleResume(monitor: Monitor) {
    setTogglingMonitorId(monitor.id)
    try {
      const response = await resumeMutation.mutateAsync(monitor.id)
      setFeedback({
        tone: 'ok',
        message: response.message || `Resumed "${monitor.name}".`,
      })
    } catch (mutationError: unknown) {
      setFeedback({
        tone: 'error',
        message: formatApiError(mutationError),
      })
    } finally {
      setTogglingMonitorId(null)
    }
  }

  async function handleConfirmDelete() {
    if (!monitorToDelete) {
      return
    }

    try {
      const targetName = monitorToDelete.name
      const response = await deleteMutation.mutateAsync(monitorToDelete.id)
      setMonitorToDelete(null)
      if (monitors.length === 1 && page > 1) {
        setPage((current) => Math.max(1, current - 1))
      }
      setFeedback({
        tone: 'ok',
        message: response.message || `Deleted "${targetName}".`,
      })
    } catch (mutationError: unknown) {
      setMonitorToDelete(null)
      setFeedback({
        tone: 'error',
        message: formatApiError(mutationError),
      })
    }
  }

  async function handleCheckNow(monitor: Monitor) {
    try {
      const response = await checkNowMutation.mutateAsync(monitor.id)
      setPendingManualCheck({
        monitorId: monitor.id,
        monitorName: monitor.name,
        previousCheckedAt: monitor.last_checked_at ?? null,
      })
      setFeedback({
        tone: 'info',
        message:
          response.message ||
          `Check queued for "${monitor.name}". Waiting for queue worker result…`,
      })
    } catch (mutationError: unknown) {
      setFeedback({
        tone: 'error',
        message: formatApiError(mutationError),
      })
    }
  }

  const checkingMonitorIds = new Set<number>()
  if (pendingManualCheck) {
    checkingMonitorIds.add(pendingManualCheck.monitorId)
  }
  if (checkNowMutation.isPending && typeof checkNowMutation.variables === 'number') {
    checkingMonitorIds.add(checkNowMutation.variables)
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <div className="flex flex-wrap items-center gap-2.5">
            <h1 className="text-2xl font-bold tracking-tight text-text-primary">
              Monitors
            </h1>
            <Badge tone="neutral">
              {totalConfigured} {totalConfigured === 1 ? 'monitor' : 'monitors'}
            </Badge>
          </div>
          <p className="mt-1 text-sm text-text-secondary">
            Add, configure, check, pause, resume, and remove websites tracked by
            UptimeWatch.
          </p>
        </div>

        <Button variant="primary" size="sm" onClick={openCreateModal}>
          <Plus className="h-4 w-4" aria-hidden="true" />
          <span>{totalConfigured === 0 ? 'Add Your First Monitor' : 'Add Monitor'}</span>
        </Button>
      </div>

      {feedback && (
        <div
          role={feedback.tone === 'error' ? 'alert' : 'status'}
          className={cn(
            'flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
            feedback.tone === 'ok' &&
              'border-status-ok-border bg-status-ok-bg text-status-ok',
            feedback.tone === 'error' &&
              'border-status-error-border bg-status-error-bg text-status-error',
            feedback.tone === 'info' &&
              'border-accent-border bg-accent-soft text-text-primary',
          )}
        >
          <div className="flex items-start gap-2.5">
            {feedback.tone === 'ok' && (
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            )}
            {feedback.tone === 'error' && (
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            )}
            {feedback.tone === 'info' && (
              <Info className="mt-0.5 h-4 w-4 shrink-0 text-accent" aria-hidden="true" />
            )}
            <span>{feedback.message}</span>
          </div>
          <button
            type="button"
            onClick={() => setFeedback(null)}
            aria-label="Dismiss message"
            className="shrink-0 cursor-pointer rounded-md p-0.5 opacity-75 transition-opacity hover:opacity-100"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
      )}

      <Card padded={false} className="overflow-hidden">
        <div className="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="relative w-full sm:max-w-xs">
            <Search
              className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-text-muted"
              aria-hidden="true"
            />
            <input
              type="search"
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Search by website name or URL…"
              aria-label="Search monitors"
              className="h-9 w-full rounded-lg border border-border bg-bg-subtle pr-3 pl-9 text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface"
            />
          </div>

          <div
            role="group"
            aria-label="Filter monitors by status"
            className="inline-flex flex-wrap items-center gap-1 self-start rounded-xl border border-border bg-bg-subtle p-1 sm:self-auto"
          >
            {filterOptions.map((option) => {
              const isActive = statusFilter === option.value
              const count =
                option.value === 'all'
                  ? meta?.total_monitors
                  : option.value === 'active'
                    ? meta?.active_monitors
                    : meta?.paused_monitors

              return (
                <button
                  key={option.value}
                  type="button"
                  onClick={() => {
                    setStatusFilter(option.value)
                    setPage(1)
                  }}
                  aria-pressed={isActive}
                  className={cn(
                    'cursor-pointer rounded-lg px-2.5 py-1 text-xs font-medium transition-colors',
                    isActive
                      ? 'bg-surface text-text-primary shadow-surface-sm'
                      : 'text-text-secondary hover:text-text-primary',
                  )}
                >
                  <span>{option.label}</span>
                  {typeof count === 'number' && (
                    <span className="ml-1.5 tabular-nums text-text-muted">{count}</span>
                  )}
                </button>
              )
            })}
          </div>
        </div>

        {isError ? (
          <div className="p-5">
            <ErrorState
              title="Unable to load monitors"
              message={formatApiError(error)}
              onRetry={() => void refetch()}
              isRetrying={isFetching}
            />
          </div>
        ) : !isPending && monitors.length === 0 ? (
          <div className="p-5">
            {hasFiltersActive ? (
              <EmptyState
                icon={Search}
                title="No monitors match your filters"
                description="Try adjusting your search query or switching the status filter to view all configured monitors."
                action={
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => {
                      setSearchInput('')
                      setDebouncedSearch('')
                      setStatusFilter('all')
                      setPage(1)
                    }}
                  >
                    Clear filters
                  </Button>
                }
              />
            ) : (
              <EmptyState
                icon={Globe}
                title="No monitors configured yet"
                description="Add your first website to configure check intervals, timeouts, and expected HTTP status codes."
                action={
                  <Button variant="primary" size="sm" onClick={openCreateModal}>
                    <Plus className="h-4 w-4" aria-hidden="true" />
                    <span>Add Your First Monitor</span>
                  </Button>
                }
              />
            )}
          </div>
        ) : (
          <>
            <MonitorList
              monitors={monitors}
              isLoading={isPending}
              togglingMonitorId={togglingMonitorId}
              checkingMonitorIds={checkingMonitorIds}
              onEdit={openEditModal}
              onPause={(monitor) => void handlePause(monitor)}
              onResume={(monitor) => void handleResume(monitor)}
              onDelete={setMonitorToDelete}
              onCheckNow={(monitor) => void handleCheckNow(monitor)}
            />

            {meta && (
              <PaginationControls
                currentPage={meta.current_page}
                lastPage={meta.last_page}
                total={meta.total}
                from={meta.from}
                to={meta.to}
                onPageChange={setPage}
                itemLabel="monitors"
              />
            )}
          </>
        )}
      </Card>

      <MonitorFormModal
        isOpen={formModalState.isOpen}
        mode={formModalState.mode}
        initialMonitor={formModalState.monitor}
        onClose={closeFormModal}
        onSubmit={handleFormSubmit}
        isSubmitting={createMutation.isPending || updateMutation.isPending}
      />

      <ConfirmDialog
        isOpen={monitorToDelete !== null}
        onClose={() => setMonitorToDelete(null)}
        onConfirm={() => void handleConfirmDelete()}
        title="Delete monitor"
        description={
          monitorToDelete
            ? `Are you sure you want to delete "${monitorToDelete.name}" (${monitorToDelete.url})?`
            : ''
        }
        consequence="This monitor will be removed from your active list and excluded from future scheduled checks and dashboard metrics."
        confirmLabel={deleteMutation.isPending ? 'Deleting…' : 'Delete monitor'}
        isConfirming={deleteMutation.isPending}
        destructive
      />
    </div>
  )
}
