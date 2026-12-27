import { AlertCircle, CheckCircle2, RefreshCw, Server } from 'lucide-react'
import { useHealthStatus } from '../../hooks'
import { API_BASE_URL } from '../../lib'
import { formatApiError } from '../../utils'
import { Badge } from './Badge'
import { Button } from './Button'
import { Card } from './Card'
import { Spinner } from './Spinner'

export function ApiStatusCard() {
  const { data, error, isPending, isFetching, isError, refetch } = useHealthStatus()
  const healthEndpoint = `${API_BASE_URL.replace(/\/$/, '')}/health`
  const isHealthy = !isPending && !isError && data?.status === 'ok'

  return (
    <Card
      className="shadow-surface-md"
      aria-live="polite"
      aria-busy={isPending || isFetching}
    >
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
            <Server className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h2 className="text-base font-semibold text-text-primary">
                Backend API Connection
              </h2>
              {isPending && (
                <Badge tone="pending" showDot>
                  Checking
                </Badge>
              )}
              {isHealthy && (
                <Badge tone="ok" showDot>
                  Connected
                </Badge>
              )}
              {isError && (
                <Badge tone="error" showDot>
                  Unavailable
                </Badge>
              )}
            </div>
            <p className="mt-1 text-sm text-text-secondary">
              Verifying connectivity with{' '}
              <code className="rounded bg-bg-subtle px-1.5 py-0.5 text-xs text-text-primary">
                GET {healthEndpoint}
              </code>
            </p>
          </div>
        </div>

        <Button
          variant="secondary"
          size="sm"
          onClick={() => void refetch()}
          disabled={isFetching}
          className="self-start sm:self-center"
        >
          <RefreshCw
            className={isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'}
            aria-hidden="true"
          />
          <span>{isError ? 'Retry connection' : 'Re-check'}</span>
        </Button>
      </div>

      <div className="mt-6 border-t border-border pt-5">
        {isPending && (
          <div
            role="status"
            className="flex items-center gap-3 rounded-xl border border-border bg-bg-subtle px-4 py-3.5 text-sm text-text-secondary"
          >
            <Spinner className="text-accent" />
            <span>Checking backend API status…</span>
          </div>
        )}

        {isError && (
          <div
            role="alert"
            className="flex items-start gap-3 rounded-xl border border-status-error-border bg-status-error-bg px-4 py-3.5 text-sm"
          >
            <AlertCircle
              className="mt-0.5 h-4 w-4 shrink-0 text-status-error"
              aria-hidden="true"
            />
            <div className="space-y-1">
              <p className="font-medium text-status-error">Backend API is unavailable</p>
              <p className="text-text-secondary">{formatApiError(error)}</p>
            </div>
          </div>
        )}

        {isHealthy && data && (
          <div className="space-y-4">
            <div className="flex items-center gap-2.5 rounded-xl border border-status-ok-border bg-status-ok-bg px-4 py-3 text-sm">
              <CheckCircle2
                className="h-4 w-4 shrink-0 text-status-ok"
                aria-hidden="true"
              />
              <span className="font-medium text-status-ok">
                API health check succeeded and returned a valid JSON response.
              </span>
            </div>

            <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-xs font-medium uppercase tracking-wider text-text-muted">
                  Status
                </dt>
                <dd className="mt-1 font-mono text-sm font-semibold text-status-ok">
                  {data.status}
                </dd>
              </div>
              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-xs font-medium uppercase tracking-wider text-text-muted">
                  Application
                </dt>
                <dd className="mt-1 text-sm font-semibold text-text-primary">
                  {data.application}
                </dd>
              </div>
              <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
                <dt className="text-xs font-medium uppercase tracking-wider text-text-muted">
                  Version
                </dt>
                <dd className="mt-1 font-mono text-sm font-semibold text-text-primary">
                  {data.version}
                </dd>
              </div>
            </dl>
          </div>
        )}
      </div>
    </Card>
  )
}
