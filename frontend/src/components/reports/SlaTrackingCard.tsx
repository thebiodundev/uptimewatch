import { CheckCircle2, Info, Save, ShieldCheck, XCircle } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import type { ReportSlaTracking, SlaComplianceStatus } from '../../types'
import { formatDurationSeconds } from '../../utils'
import { Badge, Button, Card, Skeleton, Spinner } from '../ui'

interface SlaTrackingCardProps {
  sla?: ReportSlaTracking
  isLoading: boolean
  onSaveGlobalTarget?: (target: number) => Promise<void>
  isSavingGlobalTarget?: boolean
  showMonitorTable?: boolean
}

function statusBadgeMeta(status: SlaComplianceStatus): {
  label: string
  tone: 'ok' | 'error' | 'neutral'
} {
  if (status === 'achieved') {
    return { label: 'SLA Achieved', tone: 'ok' }
  }
  if (status === 'missed') {
    return { label: 'SLA Missed', tone: 'error' }
  }
  return { label: 'Insufficient Data', tone: 'neutral' }
}

function formatSignedDuration(seconds: number): string {
  if (seconds === 0) {
    return '0s'
  }
  return seconds < 0
    ? `-${formatDurationSeconds(Math.abs(seconds))}`
    : formatDurationSeconds(seconds)
}

export function SlaTrackingCard({
  sla,
  isLoading,
  onSaveGlobalTarget,
  isSavingGlobalTarget = false,
  showMonitorTable = true,
}: SlaTrackingCardProps) {
  const [targetInput, setTargetInput] = useState('99.9')
  const [validationError, setValidationError] = useState<string | null>(null)
  const [savedNotice, setSavedNotice] = useState<string | null>(null)

  useEffect(() => {
    if (sla) {
      setTargetInput(String(sla.global_target_percent))
    }
  }, [sla])

  async function handleSaveTarget(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!onSaveGlobalTarget || !sla) {
      return
    }

    setSavedNotice(null)
    const numeric = Number(targetInput)
    if (
      !Number.isFinite(numeric) ||
      numeric < sla.min_target_percent ||
      numeric > sla.max_target_percent
    ) {
      setValidationError(
        `Enter a target between ${sla.min_target_percent}% and ${sla.max_target_percent}%.`,
      )
      return
    }

    setValidationError(null)
    await onSaveGlobalTarget(numeric)
    setSavedNotice(`Global SLA target saved (${numeric}%).`)
  }

  if (isLoading || !sla) {
    return (
      <Card className="space-y-4 p-5">
        <Skeleton className="h-5 w-40" />
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <Skeleton className="h-20 w-full rounded-xl" />
          <Skeleton className="h-20 w-full rounded-xl" />
          <Skeleton className="h-20 w-full rounded-xl" />
        </div>
      </Card>
    )
  }

  const badge = statusBadgeMeta(sla.status)
  const diff = sla.availability_difference_percent

  return (
    <Card className="space-y-5 p-5">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
            <ShieldCheck className="h-4 w-4" aria-hidden="true" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h2 className="text-base font-semibold text-text-primary">SLA Tracking</h2>
              <Badge tone={badge.tone} showDot>
                {badge.label}
              </Badge>
            </div>
            <p className="mt-0.5 text-xs text-text-muted">
              Availability target compliance &amp; incident downtime budget
            </p>
          </div>
        </div>

        {onSaveGlobalTarget && (
          <form
            onSubmit={(event) => void handleSaveTarget(event)}
            className="flex flex-wrap items-center gap-2"
          >
            <div className="flex flex-wrap items-center gap-1">
              {sla.presets.map((preset) => (
                <button
                  key={preset}
                  type="button"
                  onClick={() => {
                    setTargetInput(String(preset))
                    setValidationError(null)
                    setSavedNotice(null)
                  }}
                  className="cursor-pointer rounded-md border border-border bg-bg-subtle px-2 py-1 text-[11px] font-medium tabular-nums text-text-secondary transition-colors hover:border-border-strong hover:text-text-primary"
                >
                  {preset}%
                </button>
              ))}
            </div>
            <input
              type="number"
              step="0.01"
              min={sla.min_target_percent}
              max={sla.max_target_percent}
              aria-label="Global SLA target percentage"
              value={targetInput}
              onChange={(event) => {
                setTargetInput(event.target.value)
                setValidationError(null)
                setSavedNotice(null)
              }}
              className="h-8 w-24 rounded-lg border border-border bg-bg-subtle px-2.5 font-mono text-xs tabular-nums text-text-primary focus:border-accent focus:bg-surface"
            />
            <Button
              type="submit"
              variant="secondary"
              size="sm"
              disabled={isSavingGlobalTarget}
            >
              {isSavingGlobalTarget ? (
                <Spinner className="h-3.5 w-3.5" />
              ) : (
                <Save className="h-3.5 w-3.5" aria-hidden="true" />
              )}
              <span>Save Target</span>
            </Button>
          </form>
        )}
      </div>

      {validationError && (
        <p role="alert" className="text-xs text-status-error">
          {validationError}
        </p>
      )}
      {savedNotice && (
        <p role="status" className="text-xs text-status-ok">
          {savedNotice}
        </p>
      )}

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Target Availability</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
            {sla.effective_target_percent.toFixed(2)}%
          </p>
        </div>

        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Actual Availability</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
            {sla.actual_availability_percent !== null
              ? `${sla.actual_availability_percent.toFixed(2)}%`
              : 'No data'}
          </p>
        </div>

        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Availability Difference</p>
          <p
            className={
              diff === null
                ? 'mt-1 font-mono text-lg font-bold text-text-muted'
                : diff >= 0
                  ? 'mt-1 font-mono text-lg font-bold tabular-nums text-status-ok'
                  : 'mt-1 font-mono text-lg font-bold tabular-nums text-status-error'
            }
          >
            {diff !== null ? `${diff >= 0 ? '+' : ''}${diff.toFixed(3)}%` : '—'}
          </p>
        </div>

        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Allowed Downtime</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
            {formatDurationSeconds(sla.allowed_downtime_seconds)}
          </p>
        </div>

        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Actual Downtime</p>
          <p className="mt-1 font-mono text-lg font-bold tabular-nums text-text-primary">
            {formatDurationSeconds(sla.actual_downtime_seconds)}
          </p>
        </div>

        <div className="rounded-xl border border-border bg-bg-subtle p-3.5">
          <p className="text-xs text-text-muted">Remaining Budget</p>
          <p
            className={
              sla.remaining_downtime_budget_seconds >= 0
                ? 'mt-1 font-mono text-lg font-bold tabular-nums text-status-ok'
                : 'mt-1 font-mono text-lg font-bold tabular-nums text-status-error'
            }
          >
            {formatSignedDuration(sla.remaining_downtime_budget_seconds)}
          </p>
        </div>
      </div>

      {showMonitorTable && sla.monitors.length > 0 && (
        <div className="overflow-x-auto rounded-xl border border-border">
          <table className="w-full border-collapse text-left text-xs">
            <thead>
              <tr className="border-b border-border bg-bg-subtle text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                <th scope="col" className="py-2.5 pr-3 pl-4">
                  Monitor
                </th>
                <th scope="col" className="px-3 py-2.5 text-right">
                  Target
                </th>
                <th scope="col" className="px-3 py-2.5 text-right">
                  Actual
                </th>
                <th scope="col" className="px-3 py-2.5 text-right">
                  Downtime / Budget
                </th>
                <th scope="col" className="py-2.5 pr-4 pl-3 text-right">
                  Status
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {sla.monitors.map((item) => {
                const rowBadge = statusBadgeMeta(item.status)
                return (
                  <tr
                    key={item.monitor_id}
                    className="transition-colors hover:bg-surface-hover"
                  >
                    <td className="py-2.5 pr-3 pl-4">
                      <Link
                        to={`/reports/monitors/${item.monitor_id}`}
                        className="font-medium text-text-primary hover:text-accent"
                      >
                        {item.name}
                      </Link>
                      {item.uses_custom_target && (
                        <span className="ml-1.5 rounded bg-bg-subtle px-1.5 py-0.5 text-[10px] text-text-muted">
                          Custom SLA
                        </span>
                      )}
                    </td>
                    <td className="px-3 py-2.5 text-right font-mono tabular-nums text-text-secondary">
                      {item.target_percent.toFixed(2)}%
                    </td>
                    <td className="px-3 py-2.5 text-right font-mono font-semibold tabular-nums text-text-primary">
                      {item.actual_availability_percent !== null
                        ? `${item.actual_availability_percent.toFixed(2)}%`
                        : '—'}
                    </td>
                    <td className="px-3 py-2.5 text-right font-mono tabular-nums text-text-secondary">
                      {formatDurationSeconds(item.actual_downtime_seconds)} /{' '}
                      {formatDurationSeconds(item.allowed_downtime_seconds)}
                    </td>
                    <td className="py-2.5 pr-4 pl-3 text-right">
                      <Badge tone={rowBadge.tone}>
                        {item.status === 'achieved' ? (
                          <CheckCircle2 className="h-3 w-3" aria-hidden="true" />
                        ) : item.status === 'missed' ? (
                          <XCircle className="h-3 w-3" aria-hidden="true" />
                        ) : null}
                        <span>{rowBadge.label}</span>
                      </Badge>
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}

      {sla.measurement_model.limitations.length > 0 && (
        <div className="flex items-start gap-2.5 rounded-xl border border-border bg-bg-subtle px-3.5 py-3 text-xs text-text-muted">
          <Info className="mt-0.5 h-3.5 w-3.5 shrink-0 text-accent" aria-hidden="true" />
          <div className="space-y-1">
            {sla.measurement_model.limitations.map((note, idx) => (
              <p key={idx}>{note}</p>
            ))}
          </div>
        </div>
      )}
    </Card>
  )
}
