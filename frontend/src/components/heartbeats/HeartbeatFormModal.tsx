import { AlertCircle, X } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import type { HeartbeatMonitor, HeartbeatPayload } from '../../types'
import { extractValidationErrors, formatApiError } from '../../utils'
import { Button, Spinner } from '../ui'

interface HeartbeatFormModalProps {
  isOpen: boolean
  mode: 'create' | 'edit'
  initialMonitor?: HeartbeatMonitor | null
  isSubmitting: boolean
  serverError: unknown
  onClose: () => void
  onSubmit: (payload: HeartbeatPayload) => Promise<void>
}

const INTERVAL_PRESETS = [
  { label: '5m', value: 5 },
  { label: '15m', value: 15 },
  { label: '1h', value: 60 },
  { label: '6h', value: 360 },
  { label: '24h', value: 1440 },
]

const GRACE_PRESETS = [
  { label: '1m', value: 1 },
  { label: '5m', value: 5 },
  { label: '10m', value: 10 },
  { label: '30m', value: 30 },
]

export function HeartbeatFormModal({
  isOpen,
  mode,
  initialMonitor,
  isSubmitting,
  serverError,
  onClose,
  onSubmit,
}: HeartbeatFormModalProps) {
  const [name, setName] = useState('')
  const [description, setDescription] = useState('')
  const [expectedInterval, setExpectedInterval] = useState('60')
  const [gracePeriod, setGracePeriod] = useState('5')
  const [localError, setLocalError] = useState<string | null>(null)

  useEffect(() => {
    if (!isOpen) return
    if (mode === 'edit' && initialMonitor) {
      setName(initialMonitor.name)
      setDescription(initialMonitor.description ?? '')
      setExpectedInterval(String(initialMonitor.expected_interval_minutes))
      setGracePeriod(String(initialMonitor.grace_period_minutes))
    } else {
      setName('')
      setDescription('')
      setExpectedInterval('60')
      setGracePeriod('5')
    }
    setLocalError(null)
  }, [isOpen, mode, initialMonitor])

  if (!isOpen) {
    return null
  }

  const fieldErrors = serverError ? extractValidationErrors(serverError) : {}
  const topError =
    localError ??
    (serverError && Object.keys(fieldErrors).length === 0
      ? formatApiError(serverError)
      : null)

  async function handleSubmit(event: FormEvent) {
    event.preventDefault()
    setLocalError(null)

    const trimmedName = name.trim()
    const intervalNum = Number(expectedInterval)
    const graceNum = Number(gracePeriod)

    if (!trimmedName) {
      setLocalError('Monitor name is required.')
      return
    }
    if (!Number.isInteger(intervalNum) || intervalNum < 1 || intervalNum > 43200) {
      setLocalError(
        'Expected interval must be a whole number between 1 and 43,200 minutes.',
      )
      return
    }
    if (!Number.isInteger(graceNum) || graceNum < 0 || graceNum > 1440) {
      setLocalError('Grace period must be a whole number between 0 and 1,440 minutes.')
      return
    }

    await onSubmit({
      name: trimmedName,
      description: description.trim() || null,
      expected_interval_minutes: intervalNum,
      grace_period_minutes: graceNum,
    })
  }

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="heartbeat-form-modal-title"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-[2px]"
    >
      <div className="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl border border-border bg-surface p-6 shadow-xl">
        <div className="flex items-start justify-between gap-3">
          <div>
            <h2
              id="heartbeat-form-modal-title"
              className="text-lg font-semibold text-text-primary"
            >
              {mode === 'create' ? 'Create Heartbeat Monitor' : 'Edit Heartbeat Monitor'}
            </h2>
            <p className="mt-1 text-xs text-text-secondary">
              {mode === 'create'
                ? 'Generate a secret ping endpoint for a cron job, queue worker, backup script, or external service.'
                : 'Update the schedule, grace window, or metadata for this heartbeat monitor.'}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close heartbeat form"
            className="cursor-pointer rounded-lg p-1 text-text-muted hover:bg-surface-hover hover:text-text-primary"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>

        {topError && (
          <div
            role="alert"
            className="mt-4 flex items-start gap-2 rounded-xl border border-status-error-border bg-status-error-bg px-3.5 py-2.5 text-xs text-status-error"
          >
            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            <span>{topError}</span>
          </div>
        )}

        <form onSubmit={(event) => void handleSubmit(event)} className="mt-5 space-y-4">
          <div>
            <label
              htmlFor="hb-name"
              className="block text-xs font-medium text-text-primary"
            >
              Monitor Name <span className="text-status-error">*</span>
            </label>
            <input
              id="hb-name"
              type="text"
              required
              maxLength={120}
              value={name}
              onChange={(event) => setName(event.target.value)}
              placeholder="e.g. Nightly MySQL Backup"
              className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
            />
            {fieldErrors.name?.[0] && (
              <p className="mt-1 text-xs text-status-error">{fieldErrors.name[0]}</p>
            )}
          </div>

          <div>
            <label
              htmlFor="hb-description"
              className="block text-xs font-medium text-text-primary"
            >
              Description <span className="text-text-muted">(optional)</span>
            </label>
            <textarea
              id="hb-description"
              rows={2}
              maxLength={500}
              value={description}
              onChange={(event) => setDescription(event.target.value)}
              placeholder="What job or scheduled task sends pings to this heartbeat?"
              className="mt-1.5 w-full rounded-lg border border-border bg-bg-subtle px-3 py-2 text-sm text-text-primary focus:border-accent focus:bg-surface"
            />
            {fieldErrors.description?.[0] && (
              <p className="mt-1 text-xs text-status-error">
                {fieldErrors.description[0]}
              </p>
            )}
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label
                htmlFor="hb-interval"
                className="block text-xs font-medium text-text-primary"
              >
                Expected Interval (minutes) <span className="text-status-error">*</span>
              </label>
              <input
                id="hb-interval"
                type="number"
                required
                min={1}
                max={43200}
                value={expectedInterval}
                onChange={(event) => setExpectedInterval(event.target.value)}
                className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm tabular-nums text-text-primary focus:border-accent focus:bg-surface"
              />
              <div className="mt-1.5 flex flex-wrap gap-1">
                {INTERVAL_PRESETS.map((preset) => (
                  <button
                    key={preset.value}
                    type="button"
                    onClick={() => setExpectedInterval(String(preset.value))}
                    className="cursor-pointer rounded-md border border-border bg-bg-subtle px-2 py-0.5 text-[11px] font-medium text-text-secondary hover:border-accent hover:text-accent"
                  >
                    {preset.label}
                  </button>
                ))}
              </div>
              {fieldErrors.expected_interval_minutes?.[0] && (
                <p className="mt-1 text-xs text-status-error">
                  {fieldErrors.expected_interval_minutes[0]}
                </p>
              )}
            </div>

            <div>
              <label
                htmlFor="hb-grace"
                className="block text-xs font-medium text-text-primary"
              >
                Grace Period (minutes) <span className="text-status-error">*</span>
              </label>
              <input
                id="hb-grace"
                type="number"
                required
                min={0}
                max={1440}
                value={gracePeriod}
                onChange={(event) => setGracePeriod(event.target.value)}
                className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm tabular-nums text-text-primary focus:border-accent focus:bg-surface"
              />
              <div className="mt-1.5 flex flex-wrap gap-1">
                {GRACE_PRESETS.map((preset) => (
                  <button
                    key={preset.value}
                    type="button"
                    onClick={() => setGracePeriod(String(preset.value))}
                    className="cursor-pointer rounded-md border border-border bg-bg-subtle px-2 py-0.5 text-[11px] font-medium text-text-secondary hover:border-accent hover:text-accent"
                  >
                    {preset.label}
                  </button>
                ))}
              </div>
              {fieldErrors.grace_period_minutes?.[0] && (
                <p className="mt-1 text-xs text-status-error">
                  {fieldErrors.grace_period_minutes[0]}
                </p>
              )}
            </div>
          </div>

          <p className="rounded-xl border border-border bg-bg-subtle px-3.5 py-2.5 text-xs text-text-secondary">
            An outage incident opens only when no heartbeat arrives within{' '}
            <strong className="text-text-primary">
              expected interval + grace period
            </strong>{' '}
            after the previous ping.
          </p>

          <div className="flex items-center justify-end gap-2.5 border-t border-border pt-4">
            <Button
              type="button"
              variant="secondary"
              size="sm"
              onClick={onClose}
              disabled={isSubmitting}
            >
              Cancel
            </Button>
            <Button type="submit" variant="primary" size="sm" disabled={isSubmitting}>
              {isSubmitting && <Spinner className="h-3.5 w-3.5" />}
              <span>
                {mode === 'create' ? 'Create & Generate Token' : 'Save Changes'}
              </span>
            </Button>
          </div>
        </form>
      </div>
    </div>
  )
}
