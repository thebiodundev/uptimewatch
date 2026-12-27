import {
  AlertCircle,
  Check,
  CheckCircle2,
  Copy,
  ExternalLink,
  Eye,
  Globe,
  Pencil,
  Plus,
  Radio,
  Search,
  Settings2,
  Trash2,
  X,
} from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { StatusPageFormModal } from '../components/status-pages'
import {
  Badge,
  Button,
  Card,
  ConfirmDialog,
  EmptyState,
  ErrorState,
  PaginationControls,
  Skeleton,
} from '../components/ui'
import { useStatusPageMutations, useStatusPages } from '../hooks'
import type { AdminStatusPage, PublicOverallStatusKey, StatusPagePayload } from '../types'
import { cn, formatApiError } from '../utils'

function overallBadgeTone(
  status?: PublicOverallStatusKey,
): 'ok' | 'pending' | 'error' | 'neutral' {
  if (status === 'operational') {
    return 'ok'
  }
  if (
    status === 'degraded_performance' ||
    status === 'partial_outage' ||
    status === 'maintenance'
  ) {
    return 'pending'
  }
  if (status === 'major_outage') {
    return 'error'
  }
  return 'neutral'
}

export function StatusPagesPage() {
  const [searchInput, setSearchInput] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [page, setPage] = useState(1)

  const [formModalMode, setFormModalMode] = useState<'create' | 'edit' | null>(null)
  const [editingPage, setEditingPage] = useState<AdminStatusPage | null>(null)
  const [deletingPage, setDeletingPage] = useState<AdminStatusPage | null>(null)
  const [copiedId, setCopiedId] = useState<number | null>(null)
  const [feedback, setFeedback] = useState<{
    tone: 'ok' | 'error'
    message: string
  } | null>(null)

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim())
      setPage(1)
    }, 250)
    return () => window.clearTimeout(timer)
  }, [searchInput])

  const { data, isPending, isFetching, isError, error, refetch } = useStatusPages({
    page,
    perPage: 15,
    search: debouncedSearch,
  })
  const mutations = useStatusPageMutations()

  const pages = data?.data ?? []
  const meta = data?.meta

  async function handleFormSubmit(payload: StatusPagePayload) {
    setFeedback(null)
    if (formModalMode === 'edit' && editingPage) {
      const res = await mutations.updatePage.mutateAsync({ id: editingPage.id, payload })
      setFormModalMode(null)
      setEditingPage(null)
      setFeedback({
        tone: 'ok',
        message: res.message || 'Status page updated successfully.',
      })
    } else {
      const res = await mutations.createPage.mutateAsync(payload)
      setFormModalMode(null)
      setFeedback({
        tone: 'ok',
        message: res.message || 'Status page created successfully.',
      })
    }
  }

  async function handleTogglePublish(statusPage: AdminStatusPage) {
    setFeedback(null)
    try {
      const res = statusPage.is_published
        ? await mutations.unpublishPage.mutateAsync(statusPage.id)
        : await mutations.publishPage.mutateAsync(statusPage.id)
      setFeedback({
        tone: 'ok',
        message: res.message || 'Status page visibility updated.',
      })
    } catch (mutationError: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(mutationError) })
    }
  }

  async function handleDelete() {
    if (!deletingPage) {
      return
    }
    setFeedback(null)
    try {
      const res = await mutations.deletePage.mutateAsync(deletingPage.id)
      setDeletingPage(null)
      setFeedback({
        tone: 'ok',
        message: res.message || 'Status page deleted successfully.',
      })
    } catch (mutationError: unknown) {
      setDeletingPage(null)
      setFeedback({ tone: 'error', message: formatApiError(mutationError) })
    }
  }

  async function handleCopyUrl(statusPage: AdminStatusPage) {
    const fullUrl = `${window.location.origin}${statusPage.public_path}`
    try {
      await navigator.clipboard.writeText(fullUrl)
      setCopiedId(statusPage.id)
      window.setTimeout(() => setCopiedId(null), 2000)
    } catch {
      setFeedback({ tone: 'ok', message: `Public URL: ${fullUrl}` })
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-text-primary">
            Status Pages
          </h1>
          <p className="mt-1 text-sm text-text-secondary">
            Create shareable public status pages backed by real monitor statuses,
            check-based uptime, incidents, and scheduled maintenance.
          </p>
        </div>

        <Button
          variant="primary"
          size="sm"
          onClick={() => {
            setEditingPage(null)
            setFormModalMode('create')
          }}
          className="self-start sm:self-auto"
        >
          <Plus className="h-4 w-4" aria-hidden="true" />
          <span>Create Status Page</span>
        </Button>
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
            aria-label="Dismiss status page message"
            className="shrink-0 cursor-pointer rounded-md p-0.5 opacity-75 hover:opacity-100"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
      )}

      <Card padded={false} className="overflow-hidden">
        <div className="flex items-center justify-between gap-3 border-b border-border p-4">
          <div className="relative w-full max-w-sm">
            <Search
              className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-text-muted"
              aria-hidden="true"
            />
            <input
              type="search"
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Search status pages by name or slug…"
              aria-label="Search status pages"
              className="h-9 w-full rounded-lg border border-border bg-bg-subtle pr-3 pl-9 text-sm text-text-primary placeholder:text-text-muted focus:border-accent focus:bg-surface"
            />
          </div>
        </div>

        {isError ? (
          <div className="p-5">
            <ErrorState
              title="Unable to load status pages"
              message={formatApiError(error)}
              onRetry={() => void refetch()}
              isRetrying={isFetching}
            />
          </div>
        ) : isPending ? (
          <div className="space-y-3 p-5">
            <Skeleton className="h-16 w-full rounded-xl" />
            <Skeleton className="h-16 w-full rounded-xl" />
          </div>
        ) : pages.length === 0 ? (
          <div className="p-6">
            <EmptyState
              icon={Radio}
              title="No status pages created yet"
              description="Create a public status page to share live uptime, service statuses, and incident updates with your users."
              action={
                <Button
                  variant="primary"
                  size="sm"
                  onClick={() => {
                    setEditingPage(null)
                    setFormModalMode('create')
                  }}
                >
                  <Plus className="h-4 w-4" aria-hidden="true" />
                  <span>Create Your First Status Page</span>
                </Button>
              }
            />
          </div>
        ) : (
          <>
            <div className="divide-y divide-border">
              {pages.map((statusPage) => {
                const fullPublicUrl = `${window.location.origin}${statusPage.public_path}`
                return (
                  <div
                    key={statusPage.id}
                    className="flex flex-col gap-4 p-4 transition-colors hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between lg:px-5"
                  >
                    <div className="min-w-0 space-y-1.5">
                      <div className="flex flex-wrap items-center gap-2">
                        <span
                          className="h-3 w-3 shrink-0 rounded-full border border-border"
                          style={{ backgroundColor: statusPage.brand_primary_color }}
                          aria-hidden="true"
                        />
                        <Link
                          to={`/status-pages/${statusPage.id}`}
                          className="truncate text-sm font-semibold text-text-primary hover:text-accent"
                        >
                          {statusPage.name}
                        </Link>
                        <Badge tone={statusPage.is_published ? 'ok' : 'neutral'} showDot>
                          {statusPage.is_published ? 'Published' : 'Draft'}
                        </Badge>
                        {statusPage.overall && (
                          <Badge tone={overallBadgeTone(statusPage.overall.status)}>
                            {statusPage.overall.label}
                          </Badge>
                        )}
                      </div>

                      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-text-muted">
                        <span className="inline-flex items-center gap-1 font-mono">
                          <Globe className="h-3.5 w-3.5" aria-hidden="true" />
                          {statusPage.public_path}
                        </span>
                        <span>
                          {statusPage.services_count ?? 0}{' '}
                          {statusPage.services_count === 1 ? 'service' : 'services'}
                        </span>
                        {statusPage.organization_name && (
                          <span>{statusPage.organization_name}</span>
                        )}
                      </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => void handleCopyUrl(statusPage)}
                        title={fullPublicUrl}
                      >
                        {copiedId === statusPage.id ? (
                          <Check
                            className="h-3.5 w-3.5 text-status-ok"
                            aria-hidden="true"
                          />
                        ) : (
                          <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                        )}
                        <span>{copiedId === statusPage.id ? 'Copied' : 'Copy URL'}</span>
                      </Button>

                      <Link
                        to={`/status-pages/${statusPage.id}/preview`}
                        className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-surface px-3 text-xs font-medium text-text-primary transition-colors hover:bg-surface-hover"
                      >
                        <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Preview</span>
                      </Link>

                      {statusPage.is_published && statusPage.is_public && (
                        <a
                          href={statusPage.public_path}
                          target="_blank"
                          rel="noreferrer"
                          className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-surface px-3 text-xs font-medium text-text-primary transition-colors hover:bg-surface-hover"
                        >
                          <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                          <span>Public</span>
                        </a>
                      )}

                      <Link
                        to={`/status-pages/${statusPage.id}`}
                        className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-surface px-3 text-xs font-medium text-text-primary transition-colors hover:bg-surface-hover"
                      >
                        <Settings2 className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Manage</span>
                      </Link>

                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => void handleTogglePublish(statusPage)}
                      >
                        <span>{statusPage.is_published ? 'Unpublish' : 'Publish'}</span>
                      </Button>

                      <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Edit ${statusPage.name}`}
                        onClick={() => {
                          setEditingPage(statusPage)
                          setFormModalMode('edit')
                        }}
                      >
                        <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>

                      <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Delete ${statusPage.name}`}
                        onClick={() => setDeletingPage(statusPage)}
                        className="text-status-error hover:bg-status-error-bg"
                      >
                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                    </div>
                  </div>
                )
              })}
            </div>

            {meta && (
              <PaginationControls
                currentPage={meta.current_page}
                lastPage={meta.last_page}
                total={meta.total}
                from={meta.from}
                to={meta.to}
                onPageChange={setPage}
                itemLabel="status pages"
              />
            )}
          </>
        )}
      </Card>

      <StatusPageFormModal
        isOpen={formModalMode !== null}
        mode={formModalMode ?? 'create'}
        initialPage={editingPage}
        onClose={() => {
          setFormModalMode(null)
          setEditingPage(null)
        }}
        onSubmit={handleFormSubmit}
        isSubmitting={mutations.createPage.isPending || mutations.updatePage.isPending}
      />

      <ConfirmDialog
        isOpen={deletingPage !== null}
        onClose={() => setDeletingPage(null)}
        onConfirm={() => void handleDelete()}
        title="Delete status page?"
        description={`Are you sure you want to delete "${deletingPage?.name}"?`}
        consequence="Its public URL, service groups, and maintenance announcements will be permanently removed. Underlying monitors and monitoring history will remain untouched."
        confirmLabel={mutations.deletePage.isPending ? 'Deleting…' : 'Delete Status Page'}
        isConfirming={mutations.deletePage.isPending}
        destructive
      />
    </div>
  )
}
