import { Spinner } from './Spinner'

interface SessionLoaderProps {
  message?: string
}

export function SessionLoader({
  message = 'Checking administrator session…',
}: SessionLoaderProps) {
  return (
    <div
      role="status"
      aria-live="polite"
      className="flex flex-1 items-center justify-center py-16"
    >
      <div className="inline-flex items-center gap-3 rounded-xl border border-border bg-surface px-5 py-3.5 text-sm text-text-secondary shadow-surface-sm">
        <Spinner className="text-accent" />
        <span>{message}</span>
      </div>
    </div>
  )
}
