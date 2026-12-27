import type { ReactNode } from 'react'
import { cn } from '../../utils'

type BadgeTone = 'neutral' | 'ok' | 'pending' | 'error'

interface BadgeProps {
  tone?: BadgeTone
  showDot?: boolean
  className?: string
  children: ReactNode
}

const toneClasses: Record<BadgeTone, string> = {
  neutral: 'bg-bg-subtle text-text-secondary border-border',
  ok: 'bg-status-ok-bg text-status-ok border-status-ok-border',
  pending: 'bg-status-pending-bg text-status-pending border-status-pending-border',
  error: 'bg-status-error-bg text-status-error border-status-error-border',
}

const dotClasses: Record<BadgeTone, string> = {
  neutral: 'bg-text-muted',
  ok: 'bg-status-ok',
  pending: 'bg-status-pending',
  error: 'bg-status-error',
}

export function Badge({
  tone = 'neutral',
  showDot = false,
  className,
  children,
}: BadgeProps) {
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium',
        toneClasses[tone],
        className,
      )}
    >
      {showDot && (
        <span
          className={cn('h-1.5 w-1.5 shrink-0 rounded-full', dotClasses[tone])}
          aria-hidden="true"
        />
      )}
      {children}
    </span>
  )
}
