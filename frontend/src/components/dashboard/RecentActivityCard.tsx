import { ArrowUpRight, Clock } from 'lucide-react'
import { Link } from 'react-router'
import type { ActivityItem } from '../../types'
import { formatRelativeTimestamp } from '../../utils'
import { Card, EmptyState, ErrorState, Skeleton } from '../ui'

interface RecentActivityCardProps {
  activities: ActivityItem[]
  isLoading: boolean
  isError: boolean
  errorMessage?: string
  onRetry: () => void
  isRetrying: boolean
}

export function RecentActivityCard({
  activities,
  isLoading,
  isError,
  errorMessage,
  onRetry,
  isRetrying,
}: RecentActivityCardProps) {
  return (
    <Card className="flex flex-col gap-4 p-5">
      <div className="flex items-center justify-between gap-3">
        <div>
          <h2 className="text-sm font-semibold text-text-primary">Recent Activity</h2>
          <p className="mt-0.5 text-xs text-text-muted">
            Audit stream of checks, status changes, and incident transitions
          </p>
        </div>

        <Link
          to="/history"
          className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-accent transition-colors hover:text-accent-hover"
        >
          <span>History</span>
          <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
        </Link>
      </div>

      {isLoading ? (
        <div className="space-y-3">
          {Array.from({ length: 3 }).map((_, index) => (
            <div
              key={index}
              className="flex items-start justify-between gap-3 rounded-xl border border-border p-3.5"
            >
              <div className="space-y-2">
                <Skeleton className="h-4 w-40" />
                <Skeleton className="h-3 w-52" />
              </div>
              <Skeleton className="h-3 w-16" />
            </div>
          ))}
        </div>
      ) : isError ? (
        <ErrorState
          title="Unable to load recent activity"
          message={errorMessage ?? 'An unexpected error occurred.'}
          onRetry={onRetry}
          isRetrying={isRetrying}
        />
      ) : activities.length === 0 ? (
        <EmptyState
          compact
          icon={Clock}
          title="No monitoring activity yet"
          description="Check executions, incident openings, and recoveries will be recorded here."
        />
      ) : (
        <ul className="divide-y divide-border rounded-xl border border-border">
          {activities.map((item) => (
            <li
              key={item.id}
              className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
            >
              <div className="min-w-0">
                <p className="truncate text-sm font-medium text-text-primary">
                  {item.title}
                </p>
                <p className="mt-0.5 truncate text-xs text-text-secondary">
                  {item.description}
                </p>
              </div>
              <span className="shrink-0 text-xs text-text-muted">
                {formatRelativeTimestamp(item.occurredAt)}
              </span>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}
