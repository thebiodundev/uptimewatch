import {
  FileSearch,
  History,
  Pencil,
  Plus,
  RefreshCw,
  Search,
  Trash2,
  X,
} from 'lucide-react'
import { useState } from 'react'
import { AdvancedMonitoringNav } from '../components/advanced-monitoring/AdvancedMonitoringNav'
import { Button, Card, Skeleton } from '../components/ui'
import {
  useAdvancedMonitoringMutations,
  useContentHistory,
  useContentMonitors,
} from '../hooks'
import type { ContentMonitorRecord, ContentRuleType } from '../types'
import {
  formatAdvancedStatusLabel,
  formatShortDateTime,
  getAdvancedStatusBadgeClass,
} from '../utils/advancedMonitoring'

const RULE_OPTIONS: Array<{ value: ContentRuleType; label: string; hint: string }> = [
  {
    value: 'keyword_present',
    label: 'Keyword Present',
    hint: 'Passes when the keyword appears anywhere in the page text (case-insensitive).',
  },
  {
    value: 'keyword_absent',
    label: 'Keyword Absent',
    hint: 'Passes only when a prohibited phrase (e.g. "Database error") does NOT appear.',
  },
  {
    value: 'page_title',
    label: 'Expected Page Title',
    hint: 'Passes when the HTML <title> contains the expected text.',
  },
  {
    value: 'text_fragment',
    label: 'Exact Text Fragment',
    hint: 'Passes when the exact case-sensitive text fragment is present.',
  },
  {
    value: 'content_change',
    label: 'Content Change Detection',
    hint: 'Hashes normalized page text (SHA-256) and alerts when significant changes occur.',
  },
]

const CONTENT_STATUS_FILTERS = [
  { value: 'all', label: 'All Statuses' },
  { value: 'matched', label: 'Matched' },
  { value: 'failed', label: 'Failed' },
  { value: 'changed', label: 'Changed' },
  { value: 'error', label: 'Error' },
  { value: 'pending', label: 'Pending' },
]

export function ContentMonitoringPage() {
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('all')
  const [ruleFilter, setRuleFilter] = useState('all')
  const [page, setPage] = useState(1)

  const { data, isLoading, isError, refetch } = useContentMonitors({
    page,
    search: search.trim() || undefined,
    status: statusFilter,
    rule_type: ruleFilter,
  })
  const { createContent, updateContent, deleteContent, checkContentNow } =
    useAdvancedMonitoringMutations()

  const [formOpen, setFormOpen] = useState(false)
  const [editing, setEditing] = useState<ContentMonitorRecord | null>(null)
  const [name, setName] = useState('')
  const [url, setUrl] = useState('')
  const [ruleType, setRuleType] = useState<ContentRuleType>('keyword_present')
  const [expectedValue, setExpectedValue] = useState('')
  const [intervalMinutes, setIntervalMinutes] = useState('15')
  const [timeoutSeconds, setTimeoutSeconds] = useState('15')
  const [maxKb, setMaxKb] = useState('256')
  const [isActive, setIsActive] = useState(true)
  const [isPublicExposed, setIsPublicExposed] = useState(false)
  const [runInitialCheck, setRunInitialCheck] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const [feedback, setFeedback] = useState<string | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<ContentMonitorRecord | null>(null)
  const [historyTarget, setHistoryTarget] = useState<ContentMonitorRecord | null>(null)
  const [checkingId, setCheckingId] = useState<number | null>(null)

  const historyQuery = useContentHistory(historyTarget?.id ?? null)

  const openCreate = () => {
    setEditing(null)
    setName('')
    setUrl('')
    setRuleType('keyword_present')
    setExpectedValue('')
    setIntervalMinutes('15')
    setTimeoutSeconds('15')
    setMaxKb('256')
    setIsActive(true)
    setIsPublicExposed(false)
    setRunInitialCheck(false)
    setFormError(null)
    setFormOpen(true)
  }

  const openEdit = (item: ContentMonitorRecord) => {
    setEditing(item)
    setName(item.name)
    setUrl(item.url)
    setRuleType(item.rule_type)
    setExpectedValue(item.expected_value ?? '')
    setIntervalMinutes(String(item.check_interval_minutes))
    setTimeoutSeconds(String(item.timeout_seconds))
    setMaxKb(String(Math.round(item.max_response_bytes / 1024)))
    setIsActive(item.is_active)
    setIsPublicExposed(item.is_public_exposed)
    setRunInitialCheck(false)
    setFormError(null)
    setFormOpen(true)
  }

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    setFormError(null)
    if (!name.trim() || !url.trim()) {
      setFormError('Name and target URL are required.')
      return
    }
    if (ruleType !== 'content_change' && !expectedValue.trim()) {
      setFormError('Expected keyword, title, or text fragment is required for this rule.')
      return
    }

    const payload = {
      name: name.trim(),
      url: url.trim(),
      rule_type: ruleType,
      expected_value: ruleType === 'content_change' ? null : expectedValue.trim(),
      check_interval_minutes: Number.parseInt(intervalMinutes, 10) || 15,
      timeout_seconds: Number.parseInt(timeoutSeconds, 10) || 15,
      max_response_bytes:
        Math.min(512, Math.max(4, Number.parseInt(maxKb, 10) || 256)) * 1024,
      is_active: isActive,
      is_public_exposed: isPublicExposed,
      run_initial_check: runInitialCheck,
    }

    try {
      if (editing) {
        const res = await updateContent.mutateAsync({ id: editing.id, payload })
        setFeedback(res.message)
      } else {
        const res = await createContent.mutateAsync(payload)
        setFeedback(res.message)
      }
      setFormOpen(false)
    } catch (err: unknown) {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data
          ?.message ?? 'Failed to save content monitor.'
      setFormError(msg)
    }
  }

  const handleCheckNow = async (item: ContentMonitorRecord) => {
    setCheckingId(item.id)
    setFeedback(null)
    try {
      const res = await checkContentNow.mutateAsync(item.id)
      setFeedback(`${item.name}: ${formatAdvancedStatusLabel(res.data.current_status)}`)
    } catch {
      setFeedback(`Content check failed for ${item.name}.`)
    } finally {
      setCheckingId(null)
    }
  }

  const handleDelete = async () => {
    if (!deleteTarget) return
    try {
      await deleteContent.mutateAsync(deleteTarget.id)
      setFeedback(`Deleted content monitor "${deleteTarget.name}".`)
      setDeleteTarget(null)
    } catch {
      setFeedback('Failed to delete content monitor.')
    }
  }

  const items = data?.data ?? []
  const meta = data?.meta
  const selectedRuleMeta = RULE_OPTIONS.find((r) => r.value === ruleType)

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 className="text-lg font-semibold text-text-primary">
            Website Content Monitoring
          </h2>
          <p className="text-sm text-text-muted">
            Verify page titles, keywords, text fragments, or content hashes safely with
            SSRF protection and size caps.
          </p>
        </div>
        <Button size="sm" onClick={openCreate}>
          <Plus className="h-4 w-4" />
          Add Content Rule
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
              placeholder="Search by rule name or URL..."
              className="w-full rounded-lg border border-border bg-surface py-2 pl-9 pr-3 text-sm text-text-primary placeholder:text-text-muted focus:border-accent focus:outline-none"
            />
          </div>
          <select
            aria-label="Filter content rule type"
            value={ruleFilter}
            onChange={(e) => {
              setRuleFilter(e.target.value)
              setPage(1)
            }}
            className="rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
          >
            <option value="all">All Rule Types</option>
            {RULE_OPTIONS.map((r) => (
              <option key={r.value} value={r.value}>
                {r.label}
              </option>
            ))}
          </select>
          <select
            aria-label="Filter content status"
            value={statusFilter}
            onChange={(e) => {
              setStatusFilter(e.target.value)
              setPage(1)
            }}
            className="rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
          >
            {CONTENT_STATUS_FILTERS.map((f) => (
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
            <p className="text-sm text-status-error">Failed to load content monitors.</p>
            <Button variant="secondary" size="sm" onClick={() => void refetch()}>
              Retry
            </Button>
          </div>
        </Card>
      )}

      {isLoading ? (
        <Card className="space-y-3 p-5">
          {Array.from({ length: 3 }).map((_, idx) => (
            <Skeleton key={idx} className="h-16 w-full" />
          ))}
        </Card>
      ) : items.length === 0 ? (
        <Card className="flex flex-col items-center justify-center p-10 text-center">
          <FileSearch className="h-9 w-9 text-text-muted" />
          <h3 className="mt-3 text-sm font-semibold text-text-primary">
            No content rules yet
          </h3>
          <p className="mt-1 max-w-md text-xs text-text-muted">
            Create a rule to ensure expected keywords or titles stay present, detect error
            phrases, or track homepage changes.
          </p>
          <Button size="sm" className="mt-4" onClick={openCreate}>
            <Plus className="h-4 w-4" />
            Add Content Rule
          </Button>
        </Card>
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full min-w-[780px] text-left text-sm">
              <thead className="border-b border-border bg-bg-subtle text-xs font-medium text-text-muted">
                <tr>
                  <th className="px-4 py-3">Rule</th>
                  <th className="px-4 py-3">Condition</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">Last Inspection</th>
                  <th className="px-4 py-3">Last Checked</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {items.map((item) => (
                  <tr key={item.id} className="hover:bg-surface-hover">
                    <td className="px-4 py-3">
                      <p className="font-medium text-text-primary">{item.name}</p>
                      <p className="max-w-xs truncate text-xs text-text-muted">
                        {item.url}
                      </p>
                    </td>
                    <td className="px-4 py-3 text-xs">
                      <p className="font-medium text-text-primary">
                        {RULE_OPTIONS.find((r) => r.value === item.rule_type)?.label ??
                          item.rule_type}
                      </p>
                      {item.expected_value && (
                        <p className="mt-0.5 max-w-xs truncate font-mono text-[11px] text-text-muted">
                          &ldquo;{item.expected_value}&rdquo;
                        </p>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex rounded-full border px-2.5 py-0.5 text-xs font-medium ${getAdvancedStatusBadgeClass(item.current_status)}`}
                      >
                        {formatAdvancedStatusLabel(item.current_status)}
                      </span>
                      {item.last_error && (
                        <p className="mt-1 max-w-xs text-[11px] text-status-error">
                          {item.last_error}
                        </p>
                      )}
                    </td>
                    <td className="px-4 py-3 text-xs text-text-muted">
                      <p>
                        HTTP {item.last_http_status ?? '—'} ·{' '}
                        {item.last_response_time_ms !== null
                          ? `${item.last_response_time_ms} ms`
                          : '—'}
                      </p>
                      {item.last_page_title && (
                        <p className="max-w-xs truncate text-[11px]">
                          Title: {item.last_page_title}
                        </p>
                      )}
                    </td>
                    <td className="px-4 py-3 text-xs text-text-muted">
                      {formatShortDateTime(item.last_checked_at)}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex items-center gap-1">
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => void handleCheckNow(item)}
                          disabled={checkingId === item.id}
                          title="Run content check now"
                        >
                          <RefreshCw
                            className={`h-3.5 w-3.5 ${checkingId === item.id ? 'animate-spin' : ''}`}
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
                          title="Edit content rule"
                        >
                          <Pencil className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setDeleteTarget(item)}
                          title="Delete content rule"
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
          <Card className="max-h-[90vh] w-full max-w-lg overflow-y-auto p-6">
            <div className="flex items-center justify-between border-b border-border pb-3">
              <h3 className="text-base font-semibold text-text-primary">
                {editing ? 'Edit Content Rule' : 'Add Content Rule'}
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
                  Rule Name
                </label>
                <input
                  type="text"
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="Homepage Brand Verification"
                  className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-text-primary">
                  Target URL
                </label>
                <input
                  type="url"
                  required
                  value={url}
                  onChange={(e) => setUrl(e.target.value)}
                  placeholder="https://example.com"
                  className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-text-primary">
                  Rule Type
                </label>
                <select
                  value={ruleType}
                  onChange={(e) => setRuleType(e.target.value as ContentRuleType)}
                  className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                >
                  {RULE_OPTIONS.map((r) => (
                    <option key={r.value} value={r.value}>
                      {r.label}
                    </option>
                  ))}
                </select>
                {selectedRuleMeta && (
                  <p className="mt-1 text-[11px] text-text-muted">
                    {selectedRuleMeta.hint}
                  </p>
                )}
              </div>
              {ruleType !== 'content_change' && (
                <div>
                  <label className="block text-xs font-medium text-text-primary">
                    Expected Keyword / Title / Text
                  </label>
                  <input
                    type="text"
                    required
                    value={expectedValue}
                    onChange={(e) => setExpectedValue(e.target.value)}
                    placeholder="Welcome to Example"
                    className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                  />
                </div>
              )}
              <div className="grid gap-3 sm:grid-cols-3">
                <div>
                  <label className="block text-xs font-medium text-text-primary">
                    Interval (min)
                  </label>
                  <input
                    type="number"
                    min={5}
                    max={1440}
                    value={intervalMinutes}
                    onChange={(e) => setIntervalMinutes(e.target.value)}
                    className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-text-primary">
                    Timeout (s)
                  </label>
                  <input
                    type="number"
                    min={3}
                    max={30}
                    value={timeoutSeconds}
                    onChange={(e) => setTimeoutSeconds(e.target.value)}
                    className="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-text-primary">
                    Max Size (KB)
                  </label>
                  <input
                    type="number"
                    min={4}
                    max={512}
                    value={maxKb}
                    onChange={(e) => setMaxKb(e.target.value)}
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
                  <span>
                    Expose sanitized pass/fail status only on public status pages
                  </span>
                </label>
                {!editing && (
                  <label className="flex items-center gap-2">
                    <input
                      type="checkbox"
                      checked={runInitialCheck}
                      onChange={(e) => setRunInitialCheck(e.target.checked)}
                      className="h-4 w-4 accent-accent"
                    />
                    <span>Run content check immediately upon saving</span>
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
                  disabled={createContent.isPending || updateContent.isPending}
                >
                  {editing ? 'Save Changes' : 'Create Content Rule'}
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
                  Content Check History · {historyTarget.name}
                </h3>
                <p className="text-xs text-text-muted">{historyTarget.url}</p>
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
                  No content inspections recorded yet.
                </p>
              ) : (
                <div className="divide-y divide-border text-xs">
                  {historyQuery.data.map((row) => (
                    <div key={row.id} className="space-y-1 py-3">
                      <div className="flex items-center justify-between">
                        <div className="flex items-center gap-2">
                          <span
                            className={`inline-flex rounded-full border px-2 py-0.5 text-[11px] font-medium ${getAdvancedStatusBadgeClass(row.status)}`}
                          >
                            {formatAdvancedStatusLabel(row.status)}
                          </span>
                          <span className="text-text-muted">
                            HTTP {row.http_status_code ?? '—'} ·{' '}
                            {row.response_time_ms !== null
                              ? `${row.response_time_ms} ms`
                              : '—'}
                          </span>
                        </div>
                        <span className="text-text-muted">
                          {formatShortDateTime(row.checked_at)}
                        </span>
                      </div>
                      {row.summary && <p className="text-text-primary">{row.summary}</p>}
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
              Delete Content Rule
            </h3>
            <p className="mt-2 text-xs text-text-muted">
              Are you sure you want to delete <strong>{deleteTarget.name}</strong>?
            </p>
            <div className="mt-5 flex justify-end gap-2">
              <Button variant="secondary" onClick={() => setDeleteTarget(null)}>
                Cancel
              </Button>
              <Button
                variant="secondary"
                className="border-status-error-border bg-status-error-bg text-status-error hover:opacity-90"
                onClick={() => void handleDelete()}
                disabled={deleteContent.isPending}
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
