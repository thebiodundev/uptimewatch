import { History } from 'lucide-react'
import { useState } from 'react'
import { Card, EmptyState, TimeRangeSelector } from '../components/ui'
import { TIME_RANGE_OPTIONS } from '../services'
import type { TimeRange } from '../types'

export function HistoryPage() {
  const [range, setRange] = useState<TimeRange>('24h')
  const rangeLabel =
    TIME_RANGE_OPTIONS.find((item) => item.value === range)?.label ?? range

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-text-primary">
            Monitoring History
          </h1>
          <p className="mt-1 text-sm text-text-secondary">
            Inspect raw HTTP check executions, status codes, and response times.
          </p>
        </div>

        <TimeRangeSelector value={range} onChange={setRange} />
      </div>

      <Card padded={false} className="overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[600px] border-collapse text-left text-sm">
            <thead>
              <tr className="border-b border-border bg-bg-subtle/70 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                <th scope="col" className="px-5 py-3">
                  Timestamp
                </th>
                <th scope="col" className="px-4 py-3">
                  Monitor
                </th>
                <th scope="col" className="px-4 py-3">
                  Status
                </th>
                <th scope="col" className="px-4 py-3">
                  HTTP Code
                </th>
                <th scope="col" className="px-5 py-3 text-right">
                  Response Time
                </th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td colSpan={5} className="p-5">
                  <EmptyState
                    icon={History}
                    title="No check history yet"
                    description={`No check executions have been recorded in the last ${rangeLabel}. Historical check logs will populate automatically once scheduled monitoring is active.`}
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  )
}
