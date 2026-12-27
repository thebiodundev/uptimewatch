import { AlertCircle, RefreshCw } from 'lucide-react'
import { cn } from '../../utils'
import { Button } from './Button'

interface ErrorStateProps {
  title?: string
  message: string
  onRetry?: () => void
  isRetrying?: boolean
  className?: string
}

export function ErrorState({
  title = 'Unable to load data',
  message,
  onRetry,
  isRetrying = false,
  className,
}: ErrorStateProps) {
  return (
    <div
      role="alert"
      className={cn(
        'flex flex-col items-start justify-between gap-4 rounded-xl border border-status-error-border bg-status-error-bg p-4 sm:flex-row sm:items-center',
        className,
      )}
    >
      <div className="flex items-start gap-3">
        <AlertCircle
          className="mt-0.5 h-4 w-4 shrink-0 text-status-error"
          aria-hidden="true"
        />
        <div className="space-y-0.5 text-sm">
          <p className="font-medium text-status-error">{title}</p>
          <p className="text-text-secondary">{message}</p>
        </div>
      </div>

      {onRetry && (
        <Button
          variant="secondary"
          size="sm"
          onClick={onRetry}
          disabled={isRetrying}
          className="shrink-0"
        >
          <RefreshCw
            className={isRetrying ? 'h-3.5 w-3.5 animate-spin' : 'h-3.5 w-3.5'}
            aria-hidden="true"
          />
          <span>Retry</span>
        </Button>
      )}
    </div>
  )
}
