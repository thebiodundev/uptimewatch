import { TIME_RANGE_OPTIONS } from '../../services'
import type { TimeRange } from '../../types'
import { cn } from '../../utils'

interface TimeRangeSelectorProps {
  value: TimeRange
  onChange: (nextRange: TimeRange) => void
  className?: string
}

export function TimeRangeSelector({
  value,
  onChange,
  className,
}: TimeRangeSelectorProps) {
  return (
    <div
      role="group"
      aria-label="Performance time range"
      className={cn(
        'inline-flex flex-wrap items-center gap-1 rounded-xl border border-border bg-bg-subtle p-1',
        className,
      )}
    >
      {TIME_RANGE_OPTIONS.map((option) => {
        const isActive = option.value === value
        return (
          <button
            key={option.value}
            type="button"
            onClick={() => onChange(option.value)}
            aria-pressed={isActive}
            className={cn(
              'cursor-pointer rounded-lg px-2.5 py-1.5 text-xs font-medium transition-colors duration-150',
              isActive
                ? 'bg-surface text-text-primary shadow-surface-sm'
                : 'text-text-secondary hover:text-text-primary',
            )}
          >
            <span className="hidden sm:inline">{option.label}</span>
            <span className="sm:hidden">{option.shortLabel}</span>
          </button>
        )
      })}
    </div>
  )
}
