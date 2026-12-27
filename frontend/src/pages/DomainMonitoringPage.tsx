import { Globe2, History, Pencil, Plus, RefreshCw, Search, Trash2, X } from 'lucide-react'
import { useState } from 'react'
import { AdvancedMonitoringNav } from '../components/advanced-monitoring/AdvancedMonitoringNav'
import { Button, Card, Skeleton } from '../components/ui'
import {
  useAdvancedMonitoringMutations,
  useDomainHistory,
  useDomainMonitors,
} from '../hooks'
import type { DomainMonitorRecord } from '../types'
import {
  formatAdvancedStatusLabel,
  formatShortDateTime,
  getAdvancedStatusBadgeClass,
} from '../utils/advancedMonitoring'

const DOMAIN_STATUS_FILTERS = [
  { value: 'all', label: 'All Statuses' },
  { value: 'active', label: 'Active' },
  { value: 'expiring_soon', label: 'Expiring Soon' },
  { value: 'expired', label: 'Expired' },
  { value: 'unknown', label: 'Unknown (No RDAP Date)' },
  { value: 'error', label: 'Lookup Error' },
  { value: 'pending', label: 'Pending' },
]

export function DomainMonitoringPage() {
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('all')
  const [page, setPage] = useState(1)

  const { data, isLoading, isError, refetch } = useDomainMonitors({
    page,
    search: search.trim() || undefined,
    status: statusFilter,
  })
  const { createDomain, updateDomain, deleteDomain, refreshDomain } =
    useAdvancedMonitoringMutations()

  const [formOpen, setFormOpen] = useState(false)
  const [editing, setEditing] = useState<DomainMonitorRecord | null>(null)
  const [name, setName] = useState('')
  const [domain, setDomain] = useState('')
  const [manualExpiry, setManualExpiry] = useState('')
  const [thresholdsInput, setThresholdsInput] = useState('30, 14, 7, 3, 1')
  const [isActive, setIsActive] = useState(true)
  const [isPublicExposed, setIsPublicExposed] = useState(false)
  const [runInitialCheck, setRunInitialCheck] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const [feedback, setFeedback] = useState<string | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<DomainMonitorRecord | null>(null)
  const [historyTarget, setHistoryTarget] = useState<DomainMonitorRecord | null>(null)
  const [refreshingId, setRefreshingId] = useState<number | null>(null)

  const historyQuery = useDomainHistory(historyTarget?.id ?? null)

  const openCreate = () => {
    setEditing(null)
    setName('')
    setDomain('')
    setManualExpiry('')
    setThresholdsInput('30, 14, 7, 3, 1')
    setIsActive(true)
    setIsPublicExposed(false)
    setRunInitialCheck(false)
    setFormError(null)
    setFormOpen(true)
  }

  const openEdit = (item: DomainMonitorRecord) => {
    setEditing(item)
    setName(item.name)
    setDomain(item.domain)
    setManualExpiry(item.manual_expires_at ? item.manual_expires_at.slice(0, 10) : '')
    setThresholdsInput(item.alert_thresholds.join(', '))
    setIsActive(item.is_active)
    setIsPublicExposed(item.is_public_exposed)
    setRunInitialCheck(false)
    setFormError(null)
    setFormOpen(true)
  }

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    setFormError(null)
    const thresholds = thresholdsInput
      .split(',')
      .map((s) => Number.parseInt(s.trim(), 10))
      .filter((n) => Number.isFinite(n) && n >= 1 && n <= 365)

    if (!name.trim() || !domain.trim()) {
      setFormError('Display name and domain name are required.')
      return
    }

    const payload = {
      name: name.trim(),
      domain: domain.trim(),
      manual_expires_at: manualExpiry ? `${manualExpiry}T00:00:00Z` : null,
      alert_thresholds: thresholds.length > 0 ? thresholds : [30, 14, 7, 3, 1],
      is_active: isActive,
      is_public_exposed: isPublicExposed,
      run_initial_check: runInitialCheck,
    }

    try {
      if (editing) {
        const res = await updateDomain.mutateAsync({ id: editing.id, payload })
        setFeedback(res.message)
      } else {
        const res = await createDomain.mutateAsync(payload)
        setFeedback(res.message)
      }
      setFormOpen(false)
    } catch (err: unknown) {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data
          ?.message ?? 'Failed to save domain monitor.'
      setFormError(msg)
    }
  }

  const handleRefresh = async (item: DomainMonitorRecord) => {
    setRefreshingId(item.id)
    setFeedback(null)
    try {
      const res = await refreshDomain.mutateAsync(item.id)
      setFeedback(`${item.domain}: ${formatAdvancedStatusLabel(res.data.current_status)}`)
    } catch {
      setFeedback(`RDAP refresh failed for ${item.domain}.`)
    } finally {
      setRefreshingId(null)
    }
  }

  const handleDelete = async () => {
    if (!deleteTarget) return
    try {
      await deleteDomain.mutateAsync(deleteTarget.id)
      setFeedback(`Deleted domain monitor "${deleteTarget.name}".`)
      setDeleteTarget(null)
    } catch {
      setFeedback('Failed to delete domain monitor.')
    }
  }

  const items = data?.data ?? []
  const meta = data?.meta

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 className="text-lg font-semibold text-text-primary">
            Domain Expiry Monitoring
          </h2>
          <p className="text-sm text-text-muted">
            Track domain registrations via RDAP with optional manual expiry dates when
            registries hide expiration data.
          </p>
        </div>
        <Button size="sm" onClick={openCreate}>
          <Plus className="h-4 w-4" />
          Add Domain Monitor
        </Button>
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

      <Card className="p-4">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <div className="relative flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-text-muted" />
            <input
              type="text"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value)
                setPage(1)
              }}
              placeholder="Search by domain, label, or registrar..."
              className="w-full rounded-lg border border-border bg-surface py-2 pl-9 pr-3 text-sm text-text-primary placeholder:text-text-muted focus:border-accent focus:outline-none"
            />
          </div>
          <select
            aria-label="Filter domain status"
            value={statusFilter}
            onChange={(e) => {
              setStatusFilter(e.target.value)
              setPage(1)
            }}
            className="rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-accent focus:outline-none"
          >
            {DOMAIN_STATUS_FILTERS.map((f) => (
              <option key={f.value} value={f.value}>
                {f.label}
              </option>
            ))}
          </select>
        </div>
      </Card>

      {isError && (
        <Card className="p-5">
          <div className="flex items-center justify-between gap-3">
            <p className="text-sm text-status-error">Failed to load domain monitors.</p>
            <Button variant="secondary" size="sm" onClick={() => void refetch()}>
              Retry
            </Button>
          </div>
        </Card>
      )}

      {isLoading ? (
        <Card className="space-y-3 p-5">
          {Array.from({ length: 3 }).map((_, idx) => (
            <Skeleton key={idx} className="h-14 w-full" />
          ))}
        </Card>
      ) : items.length === 0 ? (
        <Card className="flex flex-col items-center justify-center p-10 text-center">
          <Globe2 className="h-9 w-9 text-text-muted" />
          <h3 className="mt-3 text-sm font-semibold text-text-primary">
            No domain monitors yet
          </h3>
          <p className="mt-1 max-w-md text-xs text-text-muted">
            Register a domain to monitor its RDAP expiration date and receive alerts 30,
            14, 7, 3, and 1 days before expiry.
          </p>
          <Button size="sm" className="mt-4" onClick={openCreate}>
            <Plus className="h-4 w-4" />
            Add Domain Monitor
          </Button>
        </Card>
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full min-w-[740px] text-left text-sm">
              <thead className="border-b border-border bg-bg-subtle text-xs font-medium text-text-muted">
                <tr>
                  <th className="px-4 py-3">Domain</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">Registrar &amp; Source</th>
                  <th className="px-4 py-3">Expiry</th>
                  <th className="px-4 py-3">Last Checked</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {items.map((item) => (
                  <tr key={item.id} className="hover:bg-surface-hover">
                    <td className="px-4 py-3">
                      <p className="font-medium text-text-primary">{item.name}</p>
                      <p className="text-xs text-text-muted">{item.domain}</p>
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex rounded-full border px-2.5 py-0.5 text-xs font-medium ${getAdvancedStatusBadgeClass(item.current_status)}`}
                      >
                        {formatAdvancedStatusLabel(item.current_status)}
                      </span>
                      {item.last_error && (
                        <p className="mt-1 max-w-xs text-[11px] text-text-muted">
                          {item.last_error}
                        </p>
                      )}
                    </td>
                    <td className="px-4 py-3 text-xs">
                      <p className="text-text-primary">
                        {item.registrar ?? 'Registrar unavailable'}
                      </p>
                      <p className="text-text-muted">
                        Source: <span className="uppercase">{item.expiry_source}</span>
                      </p>
                    </td>
                    <td className="px-4 py-3 text-xs">
                      <p className="font-medium text-text-primary">
                        {item.days_remaining !== null
                          ? `${item.days_remaining}d left`
                          : 'Unknown'}
                      </p>
                      <p className="text-text-muted">
                        {item.effective_expires_at
                          ? formatShortDateTime(item.effective_expires_at)
                          : 'No expiry date available'}
                      </p>
                    </td>
                    <td className="px-4 py-3 text-xs text-text-muted">
                      {formatShortDateTime(item.last_checked_at)}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex items-center gap-1">
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => void handleRefresh(item)}
                          disabled={refreshingId === item.id}
                          title="Refresh RDAP now"
                        >
                          <RefreshCw
                            className={`h-3.5 w-3.5 ${refreshingId === item.id ? 'animate-spin' : ''}`}
                          />
                        </Button>
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setHistoryTarget(item)}
                          title="View check history"
                        >
                          <History className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => openEdit(item)}
                          title="Edit domain monitor"
                        >
                          <Pencil className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setDeleteTarget(item)}
                          title="Delete domain monitor"
                        >
                          <Trash2 className="h-3.5 w-3.5 text-status-error" />
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {meta && meta.last_page > 1 && (
            <div className="flex items-center justify-between border-t border-border px-4 py-3 text-xs text-text-muted">
              <span>
                Page {meta.current_page} of {meta.last_page} ({meta.total} total)
              </span>
              <div className="flex gap-2">
                <Button
                  variant="secondary"
                  size="sm"
                  disabled={meta.current_page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  Previous
                </Button>
                <Button
                  variant="secondary"
                  size="sm"
                  disabled={meta.current_page >= meta.last_page}
                  onClick={() => setPage((p) => p + 1)}
                >
                  Next
                </Button>
              </div>
            </div>
          )}
        </Card>
      )}

      {formOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <Card className="w-full max-w-lg p-6">
            <div className="flex items-center justify-between border-b border-border pb-3">
              <h3 className="text-base font-semibold text-text-primary">
                {editing ? 'Edit Domain Monitor' : 'Add Domain Monitor'}
              </h3>
              <button
                type="button"
                onClick={() => setFormOpen(false)}
                aria-label="Close modal"
              >
                <X className="h-4 w-4 text-text-muted" />
              </button>
            </div>
            <form onSubmit={(e) => void handleSubmit(e)} className="mt-4 space-y-4">
              {formError && (
                <p className="rounded-lg border border-status-error-border bg-status-error-bg px-3 py-2 text-xs text-status-error">
                  {formError}
                </p>
              )}
              <div>
                <label className="block text-xs font-medium text-text-primary">
                  Display Name
                </label>
                <input
                  type="text"
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="Primary Brand Domain"
                  className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-text-primary">
                  Domain Name
                </label>
                <input
                  type="text"
                  required
                  value={domain}
                  onChange={(e) => setDomain(e.target.value)}
                  placeholder="example.com"
                  className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                />
              </div>
              <div className="grid gap-3 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-medium text-text-primary">
                    Manual Expiry Date (Optional Fallback)
                  </label>
                  <input
                    type="date"
                    value={manualExpiry}
                    onChange={(e) => setManualExpiry(e.target.value)}
                    className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                  />
                  <p className="mt-1 text-[11px] text-text-muted">
                    Used only if RDAP cannot return an expiry date.
                  </p>
                </div>
                <div>
                  <label className="block text-xs font-medium text-text-primary">
                    Alert Thresholds (days)
                  </label>
                  <input
                    type="text"
                    value={thresholdsInput}
                    onChange={(e) => setThresholdsInput(e.target.value)}
                    placeholder="30, 14, 7, 3, 1"
                    className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                  />
                </div>
              </div>
              <div className="space-y-2 text-xs text-text-primary">
                <label className="flex items-center gap-2">
                  <input
                    type="checkbox"
                    checked={isActive}
                    onChange={(e) => setIsActive(e.target.checked)}
                    className="h-4 w-4 accent-accent"
                  />
                  <span>Active (checked automatically on schedule)</span>
                </label>
                <label className="flex items-center gap-2">
                  <input
                    type="checkbox"
                    checked={isPublicExposed}
                    onChange={(e) => setIsPublicExposed(e.target.checked)}
                    className="h-4 w-4 accent-accent"
                  />
                  <span>Expose sanitized status on public status pages</span>
                </label>
                {!editing && (
                  <label className="flex items-center gap-2">
                    <input
                      type="checkbox"
                      checked={runInitialCheck}
                      onChange={(e) => setRunInitialCheck(e.target.checked)}
                      className="h-4 w-4 accent-accent"
                    />
                    <span>Query RDAP immediately upon saving</span>
                  </label>
                )}
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button
                  variant="secondary"
                  type="button"
                  onClick={() => setFormOpen(false)}
                >
                  Cancel
                </Button>
                <Button
                  type="submit"
                  disabled={createDomain.isPending || updateDomain.isPending}
                >
                  {editing ? 'Save Changes' : 'Create Domain Monitor'}
                </Button>
              </div>
            </form>
          </Card>
        </div>
      )}

      {historyTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <Card className="max-h-[80vh] w-full max-w-2xl overflow-y-auto p-6">
            <div className="flex items-center justify-between border-b border-border pb-3">
              <div>
                <h3 className="text-base font-semibold text-text-primary">
                  Domain Check History · {historyTarget.name}
                </h3>
                <p className="text-xs text-text-muted">{historyTarget.domain}</p>
              </div>
              <button
                type="button"
                onClick={() => setHistoryTarget(null)}
                aria-label="Close history"
              >
                <X className="h-4 w-4 text-text-muted" />
              </button>
            </div>
            <div className="mt-4">
              {historyQuery.isLoading ? (
                <Skeleton className="h-24 w-full" />
              ) : !historyQuery.data || historyQuery.data.length === 0 ? (
                <p className="py-6 text-center text-xs text-text-muted">
                  No RDAP lookups recorded yet.
                </p>
              ) : (
                <div className="divide-y divide-border text-xs">
                  {historyQuery.data.map((row) => (
                    <div
                      key={row.id}
                      className="flex flex-wrap items-center justify-between gap-2 py-2.5"
                    >
                      <div>
                        <span
                          className={`inline-flex rounded-full border px-2 py-0.5 text-[11px] font-medium ${getAdvancedStatusBadgeClass(row.status)}`}
                        >
                          {formatAdvancedStatusLabel(row.status)}
                        </span>
                        <span className="ml-2 text-text-primary">
                          {row.days_remaining !== null
                            ? `${row.days_remaining}d left (${row.expiry_source})`
                            : (row.error_message ?? 'Unknown expiry')}
                        </span>
                      </div>
                      <span className="text-text-muted">
                        {formatShortDateTime(row.checked_at)}
                      </span>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </Card>
        </div>
      )}

      {deleteTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <Card className="w-full max-w-md p-6">
            <h3 className="text-base font-semibold text-text-primary">
              Delete Domain Monitor
            </h3>
            <p className="mt-2 text-xs text-text-muted">
              Are you sure you want to remove <strong>{deleteTarget.name}</strong> (
              {deleteTarget.domain})?
            </p>
            <div className="mt-5 flex justify-end gap-2">
              <Button variant="secondary" onClick={() => setDeleteTarget(null)}>
                Cancel
              </Button>
              <Button
                variant="secondary"
                className="border-status-error-border bg-status-error-bg text-status-error hover:opacity-90"
                onClick={() => void handleDelete()}
                disabled={deleteDomain.isPending}
              >
                Delete
              </Button>
            </div>
          </Card>
        </div>
      )}
    </div>
  )
}
