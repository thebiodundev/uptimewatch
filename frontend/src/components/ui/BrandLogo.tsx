import { cn } from '../../utils'

interface BrandLogoProps {
  size?: 'sm' | 'md' | 'lg'
  showWordmark?: boolean
  className?: string
}

const iconSizes = {
  sm: 'h-7 w-7 rounded-lg',
  md: 'h-9 w-9 rounded-xl',
  lg: 'h-12 w-12 rounded-2xl',
} as const

const svgSizes = {
  sm: 'h-4 w-4',
  md: 'h-5 w-5',
  lg: 'h-7 w-7',
} as const

const wordmarkSizes = {
  sm: 'text-sm font-semibold tracking-tight',
  md: 'text-base font-semibold tracking-tight',
  lg: 'text-xl font-semibold tracking-tight',
} as const

export function BrandLogo({
  size = 'md',
  showWordmark = true,
  className,
}: BrandLogoProps) {
  return (
    <span className={cn('inline-flex items-center gap-2.5', className)}>
      <span
        className={cn(
          'inline-flex shrink-0 items-center justify-center bg-accent text-accent-contrast shadow-surface-sm',
          iconSizes[size],
        )}
        aria-hidden="true"
      >
        <svg
          viewBox="0 0 24 24"
          fill="none"
          className={svgSizes[size]}
          xmlns="http://www.w3.org/2000/svg"
        >
          <path
            d="M3 13H7.5L10 6.5L14 17.5L16.5 11L18 13H21"
            stroke="currentColor"
            strokeWidth="2.25"
            strokeLinecap="round"
            strokeLinejoin="round"
          />
        </svg>
      </span>
      {showWordmark && (
        <span className={cn('text-text-primary', wordmarkSizes[size])}>UptimeWatch</span>
      )}
    </span>
  )
}
