import { AlertTriangle } from 'lucide-react'
import { useState } from 'react'
import { Badge, Card, EmptyState } from '../components/ui'
import { cn } from '../utils'

type IncidentFilter = 'all' | 'ongoing' | 'resolved'

const incidentFilters: ReadonlyArray<{ value: IncidentFilter; label: string }> = [
  { value: 'all', label: 'All' },
  { value: 'ongoing', label: 'Ongoing' },
  { value: 'resolved', label: 'Resolved' },
]

export function IncidentsPage() {
  const [filter, setFilter] = useState<IncidentFilter>('all')

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <div className="flex items-center gap-2.5">
            <h1 className="text-2xl font-bold tracking-tight text-text-primary">
              Incidents
            </h1>
            <Badge tone="neutral">0 active</Badge>
          </div>
          <p className="mt-1 text-sm text-text-secondary">
            Review detected outages, failure causes, and recovery durations across all
            monitors.
          </p>
        </div>

        <div
          role="group"
          aria-label="Filter incidents by status"
          className="inline-flex flex-wrap items-center gap-1 self-start rounded-xl border border-border bg-bg-subtle p-1 sm:self-auto"
        >
          {incidentFilters.map((option) => {
            const isActive = filter === option.value
            return (
              <button
                key={option.value}
                type="button"
                onClick={() => setFilter(option.value)}
                aria-pressed={isActive}
                className={cn(
                  'cursor-pointer rounded-lg px-2.5 py-1.5 text-xs font-medium transition-colors',
                  isActive
                    ? 'bg-surface text-text-primary shadow-surface-sm'
                    : 'text-text-secondary hover:text-text-primary',
                )}
              >
                {option.label}
              </button>
            )
          })}
        </div>
      </div>

      <Card className="p-5">
        <EmptyState
          icon={AlertTriangle}
          title="No incidents recorded"
          description="When a monitored website fails consecutive checks, an incident timeline with start time, status code, and recovery time will appear here."
        />
      </Card>
    </div>
  )
}
