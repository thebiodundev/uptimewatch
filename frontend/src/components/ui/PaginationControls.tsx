import { ChevronLeft, ChevronRight } from 'lucide-react'
import { Button } from './Button'

interface PaginationControlsProps {
  currentPage: number
  lastPage: number
  total: number
  from: number | null
  to: number | null
  onPageChange: (page: number) => void
  itemLabel?: string
}

export function PaginationControls({
  currentPage,
  lastPage,
  total,
  from,
  to,
  onPageChange,
  itemLabel = 'items',
}: PaginationControlsProps) {
  if (total === 0 || lastPage <= 1) {
    return null
  }

  return (
    <div className="flex flex-col gap-3 border-t border-border px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
      <p className="text-xs text-text-secondary">
        Showing{' '}
        <span className="font-medium text-text-primary">
          {from ?? 0}–{to ?? 0}
        </span>{' '}
        of <span className="font-medium text-text-primary">{total}</span> {itemLabel}
      </p>

      <div className="flex items-center gap-2">
        <Button
          variant="secondary"
          size="sm"
          onClick={() => onPageChange(currentPage - 1)}
          disabled={currentPage <= 1}
        >
          <ChevronLeft className="h-3.5 w-3.5" aria-hidden="true" />
          <span>Previous</span>
        </Button>
        <span className="px-2 text-xs font-medium tabular-nums text-text-secondary">
          Page {currentPage} of {lastPage}
        </span>
        <Button
          variant="secondary"
          size="sm"
          onClick={() => onPageChange(currentPage + 1)}
          disabled={currentPage >= lastPage}
        >
          <span>Next</span>
          <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
        </Button>
      </div>
    </div>
  )
}
