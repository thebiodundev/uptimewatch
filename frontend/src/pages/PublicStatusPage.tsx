import axios from 'axios'
import { AlertCircle } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useParams } from 'react-router'
import { PublicStatusView } from '../components/status-pages'
import { Card, ErrorState, Skeleton } from '../components/ui'
import {
  usePublicStatusHistory,
  usePublicStatusIncidents,
  usePublicStatusMaintenance,
  usePublicStatusPage,
} from '../hooks'
import { formatApiError } from '../utils'

export function PublicStatusPage() {
  const { slug } = useParams<{ slug: string }>()
  const [days, setDays] = useState<7 | 30>(30)
  const [incidentsPage, setIncidentsPage] = useState(1)

  const statusQuery = usePublicStatusPage(slug)
  const isFound = statusQuery.isSuccess
  const historyQuery = usePublicStatusHistory(isFound ? slug : undefined, days)
  const incidentsQuery = usePublicStatusIncidents(
    isFound ? slug : undefined,
    incidentsPage,
  )
  const maintenanceQuery = usePublicStatusMaintenance(isFound ? slug : undefined)

  const statusData = statusQuery.data?.data

  useEffect(() => {
    if (!statusData) {
      return
    }
    const previousTitle = document.title
    document.title = statusData.page.seo_title || statusData.page.name
    return () => {
      document.title = previousTitle
    }
  }, [statusData])

  const isNotFound =
    statusQuery.isError &&
    axios.isAxiosError(statusQuery.error) &&
    statusQuery.error.response?.status === 404

  if (isNotFound) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-bg px-4 py-12 text-text-primary">
        <Card className="max-w-md space-y-3 p-6 text-center">
          <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border border-border bg-bg-subtle text-text-muted">
            <AlertCircle className="h-6 w-6" aria-hidden="true" />
          </div>
          <h1 className="text-lg font-bold text-text-primary">Status page not found</h1>
          <p className="text-sm text-text-secondary">
            This status page does not exist or has not been published publicly.
          </p>
        </Card>
      </div>
    )
  }

  if (statusQuery.isError) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-bg px-4 py-12 text-text-primary">
        <div className="w-full max-w-lg">
          <ErrorState
            title="Unable to load status page"
            message={formatApiError(statusQuery.error)}
            onRetry={() => void statusQuery.refetch()}
            isRetrying={statusQuery.isFetching}
          />
        </div>
      </div>
    )
  }

  if (statusQuery.isPending || !statusData) {
    return (
      <div className="min-h-screen bg-bg px-4 py-10 text-text-primary">
        <div className="mx-auto max-w-4xl space-y-6">
          <Skeleton className="h-24 w-full rounded-2xl" />
          <Skeleton className="h-20 w-full rounded-2xl" />
          <Skeleton className="h-48 w-full rounded-2xl" />
        </div>
      </div>
    )
  }

  return (
    <PublicStatusView
      statusData={statusData}
      historyData={historyQuery.data?.data}
      incidentsData={incidentsQuery.data}
      maintenanceData={maintenanceQuery.data?.data}
      days={days}
      onDaysChange={setDays}
      onIncidentsPageChange={setIncidentsPage}
      isLoadingHistory={historyQuery.isPending}
    />
  )
}
