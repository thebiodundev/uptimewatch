import { ArrowLeft, Eye } from 'lucide-react'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { PublicStatusView } from '../components/status-pages'
import { ErrorState, Skeleton } from '../components/ui'
import { useStatusPagePreview } from '../hooks'
import { formatApiError } from '../utils'

export function StatusPagePreviewPage() {
  const { id } = useParams<{ id: string }>()
  const pageId = id && /^\d+$/.test(id) ? Number(id) : null
  const [days, setDays] = useState<7 | 30>(30)

  const { data, isPending, isFetching, isError, error, refetch } = useStatusPagePreview(
    pageId,
    days,
  )

  const preview = data?.data

  if (pageId === null) {
    return (
      <div className="p-6">
        <ErrorState
          title="Invalid status page"
          message="The requested status page identifier is not valid."
        />
      </div>
    )
  }

  if (isError) {
    return (
      <div className="mx-auto max-w-3xl p-6">
        <ErrorState
          title="Unable to load status page preview"
          message={formatApiError(error)}
          onRetry={() => void refetch()}
          isRetrying={isFetching}
        />
      </div>
    )
  }

  if (isPending || !preview) {
    return (
      <div className="mx-auto max-w-4xl space-y-6 p-6">
        <Skeleton className="h-12 w-full rounded-xl" />
        <Skeleton className="h-24 w-full rounded-2xl" />
        <Skeleton className="h-56 w-full rounded-2xl" />
      </div>
    )
  }

  return (
    <div className="min-h-screen bg-bg">
      <div className="sticky top-0 z-30 border-b border-status-pending-border bg-status-pending-bg px-4 py-2.5 text-xs text-status-pending">
        <div className="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-2">
          <div className="inline-flex items-center gap-2 font-medium">
            <Eye className="h-4 w-4 shrink-0" aria-hidden="true" />
            <span>
              Administrator Preview Mode —{' '}
              {preview.status.page.is_published
                ? 'This status page is published.'
                : 'This status page is unpublished and returns 404 publicly.'}
            </span>
          </div>
          <Link
            to={`/status-pages/${pageId}`}
            className="inline-flex items-center gap-1 font-semibold underline hover:opacity-80"
          >
            <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Back to Status Page Editor</span>
          </Link>
        </div>
      </div>

      <PublicStatusView
        statusData={preview.status}
        historyData={preview.history}
        incidentsData={preview.incidents}
        maintenanceData={preview.maintenance}
        days={days}
        onDaysChange={setDays}
      />
    </div>
  )
}
