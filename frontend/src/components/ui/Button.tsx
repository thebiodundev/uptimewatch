import type { ButtonHTMLAttributes, ReactNode } from 'react'
import { cn } from '../../utils'

interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'primary' | 'secondary' | 'ghost'
  size?: 'sm' | 'md'
  children: ReactNode
}

const variantClasses = {
  primary:
    'bg-accent text-accent-contrast border border-transparent hover:bg-accent-hover shadow-surface-sm',
  secondary:
    'bg-surface text-text-primary border border-border hover:bg-surface-hover hover:border-border-strong shadow-surface-sm',
  ghost:
    'bg-transparent text-text-secondary border border-transparent hover:bg-bg-subtle hover:text-text-primary',
} as const

const sizeClasses = {
  sm: 'h-9 px-3 text-sm gap-1.5 rounded-lg',
  md: 'h-10 px-4 text-sm gap-2 rounded-xl',
} as const

export function Button({
  variant = 'secondary',
  size = 'md',
  type = 'button',
  className,
  children,
  ...props
}: ButtonProps) {
  return (
    <button
      type={type}
      className={cn(
        'inline-flex cursor-pointer items-center justify-center font-medium transition-colors duration-150 disabled:cursor-not-allowed disabled:opacity-60',
        variantClasses[variant],
        sizeClasses[size],
        className,
      )}
      {...props}
    >
      {children}
    </button>
  )
}
