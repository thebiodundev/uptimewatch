import { Globe, Info, Plus, Search } from 'lucide-react'
import { useState } from 'react'
import { Badge, Button, Card, EmptyState } from '../components/ui'
import { cn } from '../utils'

type MonitorFilter = 'all' | 'operational' | 'down' | 'paused'

const filterOptions: ReadonlyArray<{ value: MonitorFilter; label: string }> = [
  { value: 'all', label: 'All' },
  { value: 'operational', label: 'Operational' },
  { value: 'down', label: 'Down' },
  { value: 'paused', label: 'Paused' },
]

export function MonitorsPage() {
  const [filter, setFilter] = useState<MonitorFilter>('all')
  const [searchQuery, setSearchQuery] = useState('')
  const [showSetupNotice, setShowSetupNotice] = useState(false)

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <div className="flex items-center gap-2.5">
            <h1 className="text-2xl font-bold tracking-tight text-text-primary">
              Monitors
            </h1>
            <Badge tone="neutral">0 configured</Badge>
          </div>
          <p className="mt-1 text-sm text-text-secondary">
            Manage HTTP and HTTPS endpoints tracked by your UptimeWatch instance.
          </p>
        </div>

        <Button
          variant="primary"
          size="sm"
          onClick={() => setShowSetupNotice((open) => !open)}
        >
          <Plus className="h-4 w-4" aria-hidden="true" />
          <span>Add Your First Monitor</span>
        </Button>
      </div>

      {showSetupNotice && (
        <Card className="border-accent-border bg-accent-soft/40 p-4">
          <div className="flex items-start gap-3">
            <Info className="mt-0.5 h-4 w-4 shrink-0 text-accent" aria-hidden="true" />
            <div className="space-y-1 text-sm">
              <p className="font-medium text-text-primary">
                Monitor creation will activate in the next stage
              </p>
              <p className="text-xs leading-relaxed text-text-secondary sm:text-sm">
                This stage completes the dashboard workspace interface without creating
                mock monitors. In Stage 4, you will be able to register target URLs, check
                intervals, timeouts, and expected HTTP status codes backed by MySQL.
              </p>
            </div>
          </div>
        </Card>
      )}

      <Card padded={false} className="overflow-hidden">
        <div className="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="relative w-full sm:max-w-xs">
            <Search
              className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-text-muted"
              aria-hidden="true"
            />
            <input
              type="search"
              value={searchQuery}
              onChange={(event) => setSearchQuery(event.target.value)}
              placeholder="Filter monitors by name or URL…"
              aria-label="Filter monitors"
              className="h-9 w-full rounded-lg border border-border bg-bg-subtle pr-3 pl-9 text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface"
            />
          </div>

          <div
            role="group"
            aria-label="Filter monitors by status"
            className="inline-flex flex-wrap items-center gap-1 rounded-xl border border-border bg-bg-subtle p-1"
          >
            {filterOptions.map((option) => {
              const isActive = filter === option.value
              return (
                <button
                  key={option.value}
                  type="button"
                  onClick={() => setFilter(option.value)}
                  aria-pressed={isActive}
                  className={cn(
                    'cursor-pointer rounded-lg px-2.5 py-1 text-xs font-medium transition-colors',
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

        <div className="p-5">
          <EmptyState
            icon={Globe}
            title="No monitors configured yet"
            description="Once websites are added, you will see each endpoint's live status, check interval, response latency, and uptime percentage here."
            action={
              <Button
                variant="primary"
                size="sm"
                onClick={() => setShowSetupNotice(true)}
              >
                <Plus className="h-4 w-4" aria-hidden="true" />
                <span>Add Your First Monitor</span>
              </Button>
            }
          />
        </div>
      </Card>
    </div>
  )
}
