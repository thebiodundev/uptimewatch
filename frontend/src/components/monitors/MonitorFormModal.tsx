import { AlertCircle } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import type { Monitor, MonitorPayload, ValidationErrors } from '../../types'
import {
  MONITOR_DEFAULTS,
  STATUS_CODE_PRESETS,
  cn,
  extractValidationErrors,
  formatApiError,
  validateMonitorForm,
} from '../../utils'
import { Button, Modal, Spinner } from '../ui'

interface MonitorFormModalProps {
  isOpen: boolean
  mode: 'create' | 'edit'
  initialMonitor?: Monitor | null
  onClose: () => void
  onSubmit: (payload: MonitorPayload) => Promise<void>
  isSubmitting: boolean
}

export function MonitorFormModal({
  isOpen,
  mode,
  initialMonitor,
  onClose,
  onSubmit,
  isSubmitting,
}: MonitorFormModalProps) {
  const [name, setName] = useState('')
  const [url, setUrl] = useState('')
  const [description, setDescription] = useState('')
  const [checkInterval, setCheckInterval] = useState(
    String(MONITOR_DEFAULTS.checkInterval),
  )
  const [timeout, setTimeoutValue] = useState(String(MONITOR_DEFAULTS.timeout))
  const [expectedStatusCodesInput, setExpectedStatusCodesInput] = useState(
    MONITOR_DEFAULTS.expectedStatusCodes.join(', '),
  )
  const [slaTargetInput, setSlaTargetInput] = useState('')
  const [fieldErrors, setFieldErrors] = useState<ValidationErrors>({})
  const [formError, setFormError] = useState<string | null>(null)

  useEffect(() => {
    if (!isOpen) {
      return
    }

    if (mode === 'edit' && initialMonitor) {
      setName(initialMonitor.name)
      setUrl(initialMonitor.url)
      setDescription(initialMonitor.description ?? '')
      setCheckInterval(String(initialMonitor.check_interval))
      setTimeoutValue(String(initialMonitor.timeout))
      setExpectedStatusCodesInput(initialMonitor.expected_status_codes.join(', '))
      setSlaTargetInput(
        initialMonitor.sla_target_percent != null
          ? String(initialMonitor.sla_target_percent)
          : '',
      )
    } else {
      setName('')
      setUrl('')
      setDescription('')
      setCheckInterval(String(MONITOR_DEFAULTS.checkInterval))
      setTimeoutValue(String(MONITOR_DEFAULTS.timeout))
      setExpectedStatusCodesInput(MONITOR_DEFAULTS.expectedStatusCodes.join(', '))
      setSlaTargetInput('')
    }

    setFieldErrors({})
    setFormError(null)
  }, [isOpen, mode, initialMonitor])

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    if (isSubmitting) {
      return
    }

    setFormError(null)

    const { errors, parsedCodes } = validateMonitorForm({
      name,
      url,
      description,
      checkInterval,
      timeout,
      expectedStatusCodesInput,
    })

    const trimmedSla = slaTargetInput.trim()
    let parsedSlaTarget: number | null = null
    if (trimmedSla.length > 0) {
      const numericSla = Number(trimmedSla)
      if (!Number.isFinite(numericSla) || numericSla < 50 || numericSla > 99.999) {
        errors.sla_target_percent = [
          'SLA target must be between 50 and 99.999% (or leave blank to use the global target).',
        ]
      } else {
        parsedSlaTarget = numericSla
      }
    }

    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors)
      return
    }

    setFieldErrors({})

    try {
      await onSubmit({
        name: name.trim(),
        url: url.trim(),
        description: description.trim().length > 0 ? description.trim() : null,
        check_interval: Number(checkInterval),
        timeout: Number(timeout),
        expected_status_codes: parsedCodes,
        ...(parsedSlaTarget !== null ? { sla_target_percent: parsedSlaTarget } : {}),
      })
    } catch (error: unknown) {
      const serverErrors = extractValidationErrors(error)
      if (Object.keys(serverErrors).length > 0) {
        setFieldErrors(serverErrors)
      } else {
        setFormError(formatApiError(error))
      }
    }
  }

  function clearFieldError(field: string) {
    if (fieldErrors[field]) {
      setFieldErrors((prev) => ({ ...prev, [field]: [] }))
    }
  }

  const isEdit = mode === 'edit'

  return (
    <Modal
      isOpen={isOpen}
      onClose={isSubmitting ? () => undefined : onClose}
      title={isEdit ? 'Edit Monitor' : 'Add Monitor'}
      description={
        isEdit
          ? 'Update the website endpoint and monitoring thresholds.'
          : 'Register a public HTTP or HTTPS website to track in UptimeWatch.'
      }
      maxWidthClassName="max-w-xl"
    >
      {formError && (
        <div
          role="alert"
          className="mb-5 flex items-start gap-2.5 rounded-xl border border-status-error-border bg-status-error-bg px-3.5 py-3 text-sm"
        >
          <AlertCircle
            className="mt-0.5 h-4 w-4 shrink-0 text-status-error"
            aria-hidden="true"
          />
          <span className="text-status-error">{formError}</span>
        </div>
      )}

      <form
        onSubmit={(event) => void handleSubmit(event)}
        noValidate
        className="space-y-4"
      >
        <div>
          <label
            htmlFor="monitor-name"
            className="mb-1.5 block text-sm font-medium text-text-primary"
          >
            Website name
          </label>
          <input
            id="monitor-name"
            name="name"
            type="text"
            required
            disabled={isSubmitting}
            value={name}
            onChange={(event) => {
              setName(event.target.value)
              clearFieldError('name')
            }}
            placeholder="Marketing Website"
            aria-invalid={Boolean(fieldErrors.name?.[0])}
            aria-describedby={fieldErrors.name?.[0] ? 'monitor-name-error' : undefined}
            className={cn(
              'h-10 w-full rounded-xl border bg-bg-subtle px-3.5 text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface disabled:opacity-60',
              fieldErrors.name?.[0] ? 'border-status-error' : 'border-border',
            )}
          />
          {fieldErrors.name?.[0] && (
            <p id="monitor-name-error" className="mt-1 text-xs text-status-error">
              {fieldErrors.name[0]}
            </p>
          )}
        </div>

        <div>
          <label
            htmlFor="monitor-url"
            className="mb-1.5 block text-sm font-medium text-text-primary"
          >
            Website URL
          </label>
          <input
            id="monitor-url"
            name="url"
            type="url"
            required
            disabled={isSubmitting}
            value={url}
            onChange={(event) => {
              setUrl(event.target.value)
              clearFieldError('url')
            }}
            placeholder="https://example.com"
            aria-invalid={Boolean(fieldErrors.url?.[0])}
            aria-describedby={
              fieldErrors.url?.[0] ? 'monitor-url-error' : 'monitor-url-help'
            }
            className={cn(
              'h-10 w-full rounded-xl border bg-bg-subtle px-3.5 font-mono text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface disabled:opacity-60',
              fieldErrors.url?.[0] ? 'border-status-error' : 'border-border',
            )}
          />
          {fieldErrors.url?.[0] ? (
            <p id="monitor-url-error" className="mt-1 text-xs text-status-error">
              {fieldErrors.url[0]}
            </p>
          ) : (
            <p id="monitor-url-help" className="mt-1 text-xs text-text-muted">
              Public HTTP or HTTPS URLs only (ports 80/443). Localhost and private IPs are
              blocked.
            </p>
          )}
        </div>

        <div>
          <label
            htmlFor="monitor-description"
            className="mb-1.5 block text-sm font-medium text-text-primary"
          >
            Description <span className="font-normal text-text-muted">(optional)</span>
          </label>
          <textarea
            id="monitor-description"
            name="description"
            rows={2}
            disabled={isSubmitting}
            value={description}
            onChange={(event) => {
              setDescription(event.target.value)
              clearFieldError('description')
            }}
            placeholder="Primary storefront landing page or public API health endpoint"
            aria-invalid={Boolean(fieldErrors.description?.[0])}
            className={cn(
              'w-full rounded-xl border bg-bg-subtle px-3.5 py-2.5 text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface disabled:opacity-60',
              fieldErrors.description?.[0] ? 'border-status-error' : 'border-border',
            )}
          />
          {fieldErrors.description?.[0] && (
            <p className="mt-1 text-xs text-status-error">{fieldErrors.description[0]}</p>
          )}
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label
              htmlFor="monitor-interval"
              className="mb-1.5 block text-sm font-medium text-text-primary"
            >
              Check interval (minutes)
            </label>
            <input
              id="monitor-interval"
              name="check_interval"
              type="number"
              min={MONITOR_DEFAULTS.minCheckInterval}
              max={MONITOR_DEFAULTS.maxCheckInterval}
              step={1}
              required
              disabled={isSubmitting}
              value={checkInterval}
              onChange={(event) => {
                setCheckInterval(event.target.value)
                clearFieldError('check_interval')
              }}
              aria-invalid={Boolean(fieldErrors.check_interval?.[0])}
              className={cn(
                'h-10 w-full rounded-xl border bg-bg-subtle px-3.5 text-sm tabular-nums text-text-primary transition-colors focus:border-accent focus:bg-surface disabled:opacity-60',
                fieldErrors.check_interval?.[0] ? 'border-status-error' : 'border-border',
              )}
            />
            {fieldErrors.check_interval?.[0] ? (
              <p className="mt-1 text-xs text-status-error">
                {fieldErrors.check_interval[0]}
              </p>
            ) : (
              <p className="mt-1 text-xs text-text-muted">
                Between {MONITOR_DEFAULTS.minCheckInterval} and{' '}
                {MONITOR_DEFAULTS.maxCheckInterval} minutes (default 5).
              </p>
            )}
          </div>

          <div>
            <label
              htmlFor="monitor-timeout"
              className="mb-1.5 block text-sm font-medium text-text-primary"
            >
              Request timeout (seconds)
            </label>
            <input
              id="monitor-timeout"
              name="timeout"
              type="number"
              min={MONITOR_DEFAULTS.minTimeout}
              max={MONITOR_DEFAULTS.maxTimeout}
              step={1}
              required
              disabled={isSubmitting}
              value={timeout}
              onChange={(event) => {
                setTimeoutValue(event.target.value)
                clearFieldError('timeout')
              }}
              aria-invalid={Boolean(fieldErrors.timeout?.[0])}
              className={cn(
                'h-10 w-full rounded-xl border bg-bg-subtle px-3.5 text-sm tabular-nums text-text-primary transition-colors focus:border-accent focus:bg-surface disabled:opacity-60',
                fieldErrors.timeout?.[0] ? 'border-status-error' : 'border-border',
              )}
            />
            {fieldErrors.timeout?.[0] ? (
              <p className="mt-1 text-xs text-status-error">{fieldErrors.timeout[0]}</p>
            ) : (
              <p className="mt-1 text-xs text-text-muted">
                Between {MONITOR_DEFAULTS.minTimeout} and {MONITOR_DEFAULTS.maxTimeout}{' '}
                seconds (default 15).
              </p>
            )}
          </div>
        </div>

        <div>
          <label
            htmlFor="monitor-status-codes"
            className="mb-1.5 block text-sm font-medium text-text-primary"
          >
            Expected HTTP status codes
          </label>
          <input
            id="monitor-status-codes"
            name="expected_status_codes"
            type="text"
            required
            disabled={isSubmitting}
            value={expectedStatusCodesInput}
            onChange={(event) => {
              setExpectedStatusCodesInput(event.target.value)
              clearFieldError('expected_status_codes')
            }}
            placeholder="200-399"
            aria-invalid={Boolean(fieldErrors.expected_status_codes?.[0])}
            className={cn(
              'h-10 w-full rounded-xl border bg-bg-subtle px-3.5 font-mono text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface disabled:opacity-60',
              fieldErrors.expected_status_codes?.[0]
                ? 'border-status-error'
                : 'border-border',
            )}
          />
          <div className="mt-2 flex flex-wrap gap-1.5">
            {STATUS_CODE_PRESETS.map((preset) => (
              <button
                key={preset.value}
                type="button"
                disabled={isSubmitting}
                onClick={() => {
                  setExpectedStatusCodesInput(preset.value)
                  clearFieldError('expected_status_codes')
                }}
                className="cursor-pointer rounded-lg border border-border bg-bg-subtle px-2.5 py-1 text-[11px] font-medium text-text-secondary transition-colors hover:border-border-strong hover:text-text-primary"
              >
                {preset.label}
              </button>
            ))}
          </div>
          {fieldErrors.expected_status_codes?.[0] ? (
            <p className="mt-1 text-xs text-status-error">
              {fieldErrors.expected_status_codes[0]}
            </p>
          ) : (
            <p className="mt-1 text-xs text-text-muted">
              Comma-separated codes or ranges (e.g. <code>200-399</code> or{' '}
              <code>200, 201, 204</code>).
            </p>
          )}
        </div>

        <div>
          <label
            htmlFor="monitor-sla-target"
            className="mb-1.5 block text-sm font-medium text-text-primary"
          >
            Custom SLA target (%){' '}
            <span className="font-normal text-text-muted">(optional)</span>
          </label>
          <input
            id="monitor-sla-target"
            name="sla_target_percent"
            type="number"
            step="0.01"
            min={50}
            max={99.999}
            disabled={isSubmitting}
            value={slaTargetInput}
            onChange={(event) => {
              setSlaTargetInput(event.target.value)
              clearFieldError('sla_target_percent')
            }}
            placeholder="Use global SLA target (e.g. 99.9)"
            aria-invalid={Boolean(fieldErrors.sla_target_percent?.[0])}
            className={cn(
              'h-10 w-full rounded-xl border bg-bg-subtle px-3.5 font-mono text-sm tabular-nums text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface disabled:opacity-60',
              fieldErrors.sla_target_percent?.[0]
                ? 'border-status-error'
                : 'border-border',
            )}
          />
          {fieldErrors.sla_target_percent?.[0] ? (
            <p className="mt-1 text-xs text-status-error">
              {fieldErrors.sla_target_percent[0]}
            </p>
          ) : (
            <p className="mt-1 text-xs text-text-muted">
              Leave empty to inherit the global SLA target configured on Reports.
            </p>
          )}
        </div>

        <div className="flex flex-col-reverse gap-2 border-t border-border pt-4 sm:flex-row sm:justify-end">
          <Button variant="secondary" size="sm" onClick={onClose} disabled={isSubmitting}>
            Cancel
          </Button>
          <Button type="submit" variant="primary" size="sm" disabled={isSubmitting}>
            {isSubmitting && <Spinner className="h-3.5 w-3.5" />}
            <span>
              {isSubmitting
                ? isEdit
                  ? 'Saving changes…'
                  : 'Creating monitor…'
                : isEdit
                  ? 'Save changes'
                  : 'Create monitor'}
            </span>
          </Button>
        </div>
      </form>
    </Modal>
  )
}
