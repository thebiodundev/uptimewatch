import type { HTMLAttributes, ReactNode } from 'react'
import { cn } from '../../utils'

interface CardProps extends HTMLAttributes<HTMLDivElement> {
  children: ReactNode
  padded?: boolean
}

export function Card({ children, padded = true, className, ...props }: CardProps) {
  return (
    <div
      className={cn(
        'rounded-2xl border border-border bg-surface shadow-surface-sm',
        padded && 'p-6',
        className,
      )}
      {...props}
    >
      {children}
    </div>
  )
}
