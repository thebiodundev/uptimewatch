import { Activity, AlertOctagon, CheckCircle2, Globe } from 'lucide-react'
import type { DashboardSummary } from '../../types'
import { cn } from '../../utils'
import { Card, Skeleton } from '../ui'

interface SummaryCardsProps {
  summary: DashboardSummary | undefined
  isLoading: boolean
  isError: boolean
}

export function SummaryCards({ summary, isLoading, isError }: SummaryCardsProps) {
  const totalMonitors = summary?.totalMonitors ?? 0
  const operational = summary?.operational ?? 0
  const down = summary?.down ?? 0
  const overallUptime = summary?.overallUptimePercent ?? null

  const cards = [
    {
      label: 'Total Monitors',
      value: isError ? '—' : String(totalMonitors),
      helper:
        totalMonitors === 0
          ? 'No websites configured yet'
          : `${totalMonitors} monitored ${totalMonitors === 1 ? 'endpoint' : 'endpoints'}`,
      icon: Globe,
      iconTone: 'border-border bg-bg-subtle text-text-secondary',
      valueTone: 'text-text-primary',
    },
    {
      label: 'Operational',
      value: isError ? '—' : String(operational),
      helper:
        totalMonitors === 0
          ? 'Awaiting first check'
          : operational === 0
            ? 'Pending first monitoring check'
            : `${operational} responding normally`,
      icon: CheckCircle2,
      iconTone: 'border-status-ok-border bg-status-ok-bg text-status-ok',
      valueTone: operational > 0 ? 'text-status-ok' : 'text-text-primary',
    },
    {
      label: 'Down',
      value: isError ? '—' : String(down),
      helper: down === 0 ? 'No active outages' : 'Requires immediate attention',
      icon: AlertOctagon,
      iconTone:
        down > 0
          ? 'border-status-error-border bg-status-error-bg text-status-error'
          : 'border-border bg-bg-subtle text-text-secondary',
      valueTone: down > 0 ? 'text-status-error' : 'text-text-primary',
    },
    {
      label: 'Overall Uptime',
      value: isError || overallUptime === null ? '—' : `${overallUptime.toFixed(2)}%`,
      helper:
        overallUptime === null
          ? 'Recorded once checks begin'
          : 'Aggregated across active monitors',
      icon: Activity,
      iconTone: 'border-accent-border bg-accent-soft text-accent',
      valueTone: 'text-text-primary',
    },
  ] as const

  return (
    <section
      aria-label="Monitoring summary"
      className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
    >
      {cards.map((item) => {
        const Icon = item.icon
        return (
          <Card key={item.label} className="flex flex-col justify-between gap-4 p-5">
            <div className="flex items-center justify-between gap-3">
              <p className="text-xs font-medium uppercase tracking-wider text-text-muted">
                {item.label}
              </p>
              <span
                aria-hidden="true"
                className={cn(
                  'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border',
                  item.iconTone,
                )}
              >
                <Icon className="h-4 w-4" />
              </span>
            </div>

            <div>
              {isLoading ? (
                <div className="space-y-2">
                  <Skeleton className="h-8 w-20" />
                  <Skeleton className="h-3.5 w-36" />
                </div>
              ) : (
                <>
                  <p
                    className={cn(
                      'text-2xl font-bold tracking-tight tabular-nums sm:text-3xl',
                      item.valueTone,
                    )}
                  >
                    {item.value}
                  </p>
                  <p className="mt-1 text-xs text-text-muted">{item.helper}</p>
                </>
              )}
            </div>
          </Card>
        )
      })}
    </section>
  )
}
