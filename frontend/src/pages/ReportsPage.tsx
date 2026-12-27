import { BarChart3 } from 'lucide-react'
import { useState } from 'react'
import { Card, EmptyState, TimeRangeSelector } from '../components/ui'
import { TIME_RANGE_OPTIONS } from '../services'
import type { TimeRange } from '../types'

export function ReportsPage() {
  const [range, setRange] = useState<TimeRange>('30d')
  const rangeLabel =
    TIME_RANGE_OPTIONS.find((item) => item.value === range)?.label ?? range

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-text-primary">Reports</h1>
          <p className="mt-1 text-sm text-text-secondary">
            Review availability summaries, outage totals, and exportable uptime reports.
          </p>
        </div>

        <TimeRangeSelector value={range} onChange={setRange} />
      </div>

      <Card className="p-5">
        <EmptyState
          icon={BarChart3}
          title="No uptime reports available yet"
          description={`Availability summaries and SLA reports for the last ${rangeLabel} will be generated once monitors collect check history.`}
        />
      </Card>
    </div>
  )
}
