import {
  AlertCircle,
  Check,
  CheckCircle2,
  Copy,
  Download,
  KeyRound,
  Printer,
  RefreshCw,
  ShieldAlert,
  ShieldCheck,
  ShieldOff,
  Smartphone,
  X,
} from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useMfaStatus, useSecurityMutations } from '../../hooks'
import type { MfaSetupData } from '../../types'
import { cn, extractValidationErrors, formatApiError, formatDateTime } from '../../utils'
import { Badge, Button, Card, ErrorState, Skeleton, Spinner } from '../ui'

export function MfaSecurityCard() {
  const statusQuery = useMfaStatus()
  const mutations = useSecurityMutations()

  const [setupData, setSetupData] = useState<MfaSetupData | null>(null)
  const [confirmCode, setConfirmCode] = useState('')
  const [setupError, setSetupError] = useState<string | null>(null)

  const [oneTimeCodes, setOneTimeCodes] = useState<{
    codes: string[]
    title: string
  } | null>(null)
  const [savedConfirmed, setSavedConfirmed] = useState(false)
  const [copiedKey, setCopiedKey] = useState<string | null>(null)

  const [regenModalOpen, setRegenModalOpen] = useState(false)
  const [regenCode, setRegenCode] = useState('')
  const [regenError, setRegenError] = useState<string | null>(null)

  const [disableModalOpen, setDisableModalOpen] = useState(false)
  const [disablePassword, setDisablePassword] = useState('')
  const [disableMethod, setDisableMethod] = useState<'totp' | 'recovery'>('totp')
  const [disableCode, setDisableCode] = useState('')
  const [disableError, setDisableError] = useState<string | null>(null)

  const [feedback, setFeedback] = useState<{
    tone: 'ok' | 'error'
    message: string
  } | null>(null)

  const mfa = statusQuery.data?.data

  async function copyText(key: string, text: string) {
    try {
      await navigator.clipboard.writeText(text)
      setCopiedKey(key)
      window.setTimeout(() => {
        setCopiedKey((current) => (current === key ? null : current))
      }, 2200)
    } catch {
      // Ignore clipboard failures in restricted contexts
    }
  }

  function downloadRecoveryCodes(codes: string[]) {
    const content = [
      'UptimeWatch Administrator Recovery Codes',
      '========================================',
      'Each code can be used ONCE if you lose access to your authenticator app.',
      'Store this file in an encrypted password manager or secure offline location.',
      '',
      ...codes,
      '',
    ].join('\n')

    const blob = new Blob([content], { type: 'text/plain;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = 'uptimewatch-recovery-codes.txt'
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    URL.revokeObjectURL(url)
  }

  function printRecoveryCodes(codes: string[]) {
    const win = window.open('', '_blank', 'width=600,height=700')
    if (!win) return
    win.document.write(`
      <html><head><title>UptimeWatch Recovery Codes</title></head>
      <body style="font-family:system-ui,sans-serif;padding:32px;color:#111;">
        <h1 style="font-size:20px;">UptimeWatch Recovery Codes</h1>
        <p style="font-size:13px;color:#555;">Keep these single-use recovery codes in a secure location.</p>
        <ul style="list-style:none;padding:0;font-family:monospace;font-size:16px;line-height:2;">
          ${codes.map((c) => `<li>${c}</li>`).join('')}
        </ul>
      </body></html>
    `)
    win.document.close()
    win.focus()
    win.print()
  }

  async function handleStartSetup() {
    setFeedback(null)
    setSetupError(null)
    try {
      const res = await mutations.startMfaSetup.mutateAsync()
      setSetupData(res.data)
      setConfirmCode('')
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleCancelSetup() {
    setSetupError(null)
    try {
      await mutations.cancelMfaSetup.mutateAsync()
    } finally {
      setSetupData(null)
      setConfirmCode('')
    }
  }

  async function handleConfirmSetup(event: FormEvent) {
    event.preventDefault()
    setSetupError(null)
    const cleaned = confirmCode.replace(/\D+/g, '')
    if (cleaned.length !== 6) {
      setSetupError('Enter the 6-digit code displayed in your authenticator app.')
      return
    }

    try {
      const res = await mutations.confirmMfaSetup.mutateAsync(cleaned)
      setSetupData(null)
      setConfirmCode('')
      setSavedConfirmed(false)
      setOneTimeCodes({
        codes: res.data.recovery_codes,
        title: 'MFA Activated — Save Your Recovery Codes',
      })
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      const errors = extractValidationErrors(err)
      setSetupError(errors.code?.[0] ?? formatApiError(err))
    }
  }

  async function handleRegenerateCodes(event: FormEvent) {
    event.preventDefault()
    setRegenError(null)
    const cleaned = regenCode.replace(/\D+/g, '')
    if (cleaned.length !== 6) {
      setRegenError('Enter a fresh 6-digit code from your authenticator app.')
      return
    }

    try {
      const res = await mutations.regenerateRecoveryCodes.mutateAsync(cleaned)
      setRegenModalOpen(false)
      setRegenCode('')
      setSavedConfirmed(false)
      setOneTimeCodes({
        codes: res.data.recovery_codes,
        title: 'New Recovery Codes Generated',
      })
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      const errors = extractValidationErrors(err)
      setRegenError(errors.code?.[0] ?? formatApiError(err))
    }
  }

  async function handleDisableMfa(event: FormEvent) {
    event.preventDefault()
    setDisableError(null)

    if (!disablePassword) {
      setDisableError('Current password is required.')
      return
    }

    const trimmedCode = disableCode.trim()
    if (disableMethod === 'totp' && trimmedCode.replace(/\D+/g, '').length !== 6) {
      setDisableError('Enter a valid 6-digit authenticator code.')
      return
    }
    if (disableMethod === 'recovery' && trimmedCode.length < 8) {
      setDisableError('Enter an unused recovery code.')
      return
    }

    try {
      const res = await mutations.disableMfa.mutateAsync({
        current_password: disablePassword,
        ...(disableMethod === 'totp'
          ? { code: trimmedCode.replace(/\D+/g, '') }
          : { recovery_code: trimmedCode }),
      })
      setDisableModalOpen(false)
      setDisablePassword('')
      setDisableCode('')
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      const errors = extractValidationErrors(err)
      setDisableError(
        errors.current_password?.[0] ??
          errors.code?.[0] ??
          errors.recovery_code?.[0] ??
          formatApiError(err),
      )
    }
  }

  return (
    <Card className="space-y-5 p-5">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-accent-border bg-accent-soft text-accent">
            <Smartphone className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h2 className="text-sm font-semibold text-text-primary">
                Multi-Factor Authentication (TOTP)
              </h2>
              {mfa && (
                <Badge tone={mfa.enabled ? 'ok' : 'neutral'} showDot>
                  {mfa.enabled ? 'Enabled' : 'Disabled'}
                </Badge>
              )}
            </div>
            <p className="mt-0.5 text-xs text-text-muted">
              Protect administrator logins with Google Authenticator, Microsoft
              Authenticator, Authy, or any RFC 6238 TOTP app.
            </p>
          </div>
        </div>

        {mfa && !mfa.enabled && !setupData && (
          <Button
            variant="primary"
            size="sm"
            onClick={() => void handleStartSetup()}
            disabled={mutations.startMfaSetup.isPending}
          >
            {mutations.startMfaSetup.isPending ? (
              <Spinner className="h-3.5 w-3.5" />
            ) : (
              <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
            )}
            <span>Set Up Authenticator</span>
          </Button>
        )}
      </div>

      {feedback && (
        <div
          role={feedback.tone === 'error' ? 'alert' : 'status'}
          className={cn(
            'flex items-start justify-between gap-3 rounded-xl border px-3.5 py-2.5 text-xs',
            feedback.tone === 'ok'
              ? 'border-status-ok-border bg-status-ok-bg text-status-ok'
              : 'border-status-error-border bg-status-error-bg text-status-error',
          )}
        >
          <div className="flex items-start gap-2">
            {feedback.tone === 'ok' ? (
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            ) : (
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            )}
            <span>{feedback.message}</span>
          </div>
          <button
            type="button"
            onClick={() => setFeedback(null)}
            aria-label="Dismiss MFA status message"
            className="cursor-pointer opacity-75 hover:opacity-100"
          >
            <X className="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        </div>
      )}

      {statusQuery.isError ? (
        <ErrorState
          title="Unable to load MFA status"
          message={formatApiError(statusQuery.error)}
          onRetry={() => void statusQuery.refetch()}
        />
      ) : statusQuery.isPending ? (
        <div className="space-y-2.5">
          <Skeleton className="h-14 w-full rounded-xl" />
        </div>
      ) : mfa?.enabled ? (
        <div className="space-y-4 border-t border-border pt-4">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
              <p className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                Activated On
              </p>
              <p className="mt-1 text-sm font-semibold text-text-primary">
                {mfa.confirmed_at ? formatDateTime(mfa.confirmed_at) : 'Active'}
              </p>
            </div>
            <div className="rounded-xl border border-border bg-bg-subtle px-4 py-3">
              <p className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                Remaining Recovery Codes
              </p>
              <p className="mt-1 font-mono text-sm font-semibold tabular-nums text-text-primary">
                {mfa.remaining_recovery_codes} of 10 unused
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2.5">
            <Button
              variant="secondary"
              size="sm"
              onClick={() => {
                setRegenCode('')
                setRegenError(null)
                setRegenModalOpen(true)
              }}
            >
              <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Regenerate Recovery Codes</span>
            </Button>

            <Button
              variant="secondary"
              size="sm"
              onClick={() => {
                setDisablePassword('')
                setDisableCode('')
                setDisableMethod('totp')
                setDisableError(null)
                setDisableModalOpen(true)
              }}
              className="border-status-error-border text-status-error hover:bg-status-error-bg"
            >
              <ShieldOff className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Disable MFA</span>
            </Button>
          </div>
        </div>
      ) : setupData ? (
        <div className="space-y-5 border-t border-border pt-4">
          <div className="grid grid-cols-1 gap-5 md:grid-cols-[220px_1fr]">
            <div className="flex flex-col items-center justify-center rounded-xl border border-border bg-white p-3">
              <img
                src={setupData.qr_svg_data_uri}
                alt="Scan this QR code with your authenticator app"
                className="h-48 w-48"
              />
            </div>

            <div className="space-y-4">
              <div className="space-y-1">
                <h3 className="text-sm font-semibold text-text-primary">
                  1. Scan QR Code or Enter Setup Key
                </h3>
                <p className="text-xs text-text-secondary">
                  Scan this QR code in Google Authenticator, Microsoft Authenticator, or
                  Authy. If you cannot scan, enter the manual key below:
                </p>
              </div>

              <div className="space-y-1.5">
                <div className="flex items-center justify-between gap-2">
                  <span className="text-xs font-medium text-text-muted">
                    Manual Setup Key ({setupData.issuer} · {setupData.account_name})
                  </span>
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() =>
                      void copyText(
                        'manual-key',
                        setupData.manual_key.replace(/\s+/g, ''),
                      )
                    }
                  >
                    {copiedKey === 'manual-key' ? (
                      <>
                        <Check
                          className="h-3.5 w-3.5 text-status-ok"
                          aria-hidden="true"
                        />
                        <span>Copied</span>
                      </>
                    ) : (
                      <>
                        <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Copy Key</span>
                      </>
                    )}
                  </Button>
                </div>
                <div className="overflow-x-auto rounded-xl border border-border bg-bg-subtle px-3.5 py-2.5 font-mono text-xs tracking-wider text-text-primary select-all">
                  {setupData.manual_key}
                </div>
              </div>

              <form
                onSubmit={(event) => void handleConfirmSetup(event)}
                className="space-y-3 border-t border-border pt-3"
              >
                <div>
                  <label
                    htmlFor="mfa-enroll-code"
                    className="block text-xs font-semibold text-text-primary"
                  >
                    2. Enter 6-digit code to verify &amp; activate
                  </label>
                  <input
                    id="mfa-enroll-code"
                    type="text"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={7}
                    value={confirmCode}
                    onChange={(event) => {
                      setConfirmCode(event.target.value.replace(/[^\d\s]/g, ''))
                      setSetupError(null)
                    }}
                    placeholder="123456"
                    className="mt-1.5 h-10 w-full max-w-xs rounded-lg border border-border bg-bg-subtle px-3 font-mono text-base tracking-[0.25em] text-text-primary focus:border-accent focus:bg-surface"
                  />
                  {setupError && (
                    <p role="alert" className="mt-1.5 text-xs text-status-error">
                      {setupError}
                    </p>
                  )}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                  <Button
                    type="submit"
                    variant="primary"
                    size="sm"
                    disabled={mutations.confirmMfaSetup.isPending}
                  >
                    {mutations.confirmMfaSetup.isPending && (
                      <Spinner className="h-3.5 w-3.5" />
                    )}
                    <span>Verify &amp; Activate MFA</span>
                  </Button>
                  <Button
                    type="button"
                    variant="secondary"
                    size="sm"
                    onClick={() => void handleCancelSetup()}
                    disabled={mutations.cancelMfaSetup.isPending}
                  >
                    Cancel
                  </Button>
                </div>
              </form>
            </div>
          </div>
        </div>
      ) : (
        <p className="border-t border-border pt-3 text-xs text-text-secondary">
          MFA is currently disabled. Enabling TOTP adds a second verification step at sign
          in and generates 10 single-use recovery codes.
        </p>
      )}

      {/* One-Time Recovery Codes Modal */}
      {oneTimeCodes && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="recovery-codes-modal-title"
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-[2px]"
        >
          <div className="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl border border-border bg-surface p-6 shadow-2xl">
            <div className="flex items-start gap-3">
              <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-accent-border bg-accent-soft text-accent">
                <KeyRound className="h-5 w-5" aria-hidden="true" />
              </div>
              <div>
                <h3
                  id="recovery-codes-modal-title"
                  className="text-base font-semibold text-text-primary"
                >
                  {oneTimeCodes.title}
                </h3>
                <p className="mt-1 text-xs text-text-secondary">
                  Each recovery code works once if you lose access to your authenticator
                  app.
                </p>
              </div>
            </div>

            <div
              role="alert"
              className="mt-4 flex items-start gap-2.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-3 text-xs text-amber-800 dark:text-amber-300"
            >
              <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
              <p>
                <strong>These recovery codes will only be shown once.</strong> UptimeWatch
                stores only cryptographic SHA-256 hashes. Save them securely before
                closing this window.
              </p>
            </div>

            <div className="mt-4 grid grid-cols-2 gap-2 rounded-xl border border-border bg-bg-subtle p-4 font-mono text-sm text-text-primary">
              {oneTimeCodes.codes.map((rc) => (
                <div
                  key={rc}
                  className="rounded-lg border border-border bg-surface px-3 py-1.5 text-center select-all"
                >
                  {rc}
                </div>
              ))}
            </div>

            <div className="mt-4 flex flex-wrap items-center gap-2">
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={() => void copyText('all-codes', oneTimeCodes.codes.join('\n'))}
              >
                {copiedKey === 'all-codes' ? (
                  <>
                    <Check className="h-3.5 w-3.5 text-status-ok" aria-hidden="true" />
                    <span>Copied All</span>
                  </>
                ) : (
                  <>
                    <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Copy Codes</span>
                  </>
                )}
              </Button>
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={() => downloadRecoveryCodes(oneTimeCodes.codes)}
              >
                <Download className="h-3.5 w-3.5" aria-hidden="true" />
                <span>Download .txt</span>
              </Button>
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={() => printRecoveryCodes(oneTimeCodes.codes)}
              >
                <Printer className="h-3.5 w-3.5" aria-hidden="true" />
                <span>Print</span>
              </Button>
            </div>

            <label className="mt-5 flex cursor-pointer items-start gap-2.5 rounded-xl border border-border bg-bg-subtle px-3.5 py-2.5 text-xs text-text-primary">
              <input
                type="checkbox"
                checked={savedConfirmed}
                onChange={(event) => setSavedConfirmed(event.target.checked)}
                className="mt-0.5 h-4 w-4 rounded border-border accent-accent"
              />
              <span>
                I have stored these recovery codes in a secure location and understand
                they cannot be viewed again.
              </span>
            </label>

            <div className="mt-5 flex justify-end border-t border-border pt-4">
              <Button
                type="button"
                variant="primary"
                size="sm"
                disabled={!savedConfirmed}
                onClick={() => setOneTimeCodes(null)}
              >
                Done
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Regenerate Recovery Codes Modal */}
      {regenModalOpen && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="regen-codes-title"
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
          <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-6 shadow-xl">
            <h3
              id="regen-codes-title"
              className="text-base font-semibold text-text-primary"
            >
              Regenerate Recovery Codes
            </h3>
            <p className="mt-1.5 text-xs text-text-secondary">
              Generating 10 new recovery codes will immediately invalidate all remaining
              old codes. Enter a fresh 6-digit code from your authenticator app to
              continue.
            </p>
            <form
              onSubmit={(event) => void handleRegenerateCodes(event)}
              className="mt-4 space-y-4"
            >
              <div>
                <label
                  htmlFor="regen-totp-code"
                  className="block text-xs font-medium text-text-primary"
                >
                  Authenticator Code
                </label>
                <input
                  id="regen-totp-code"
                  type="text"
                  inputMode="numeric"
                  maxLength={7}
                  value={regenCode}
                  onChange={(event) => {
                    setRegenCode(event.target.value.replace(/[^\d\s]/g, ''))
                    setRegenError(null)
                  }}
                  placeholder="123456"
                  className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 font-mono text-base tracking-[0.25em] text-text-primary focus:border-accent focus:bg-surface"
                />
                {regenError && (
                  <p role="alert" className="mt-1.5 text-xs text-status-error">
                    {regenError}
                  </p>
                )}
              </div>

              <div className="flex justify-end gap-2">
                <Button
                  type="button"
                  variant="secondary"
                  size="sm"
                  onClick={() => setRegenModalOpen(false)}
                  disabled={mutations.regenerateRecoveryCodes.isPending}
                >
                  Cancel
                </Button>
                <Button
                  type="submit"
                  variant="primary"
                  size="sm"
                  disabled={mutations.regenerateRecoveryCodes.isPending}
                >
                  {mutations.regenerateRecoveryCodes.isPending && (
                    <Spinner className="h-3.5 w-3.5" />
                  )}
                  <span>Regenerate Codes</span>
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Disable MFA Confirmation Modal */}
      {disableModalOpen && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="disable-mfa-title"
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
          <div className="w-full max-w-md rounded-2xl border border-border bg-surface p-6 shadow-xl">
            <h3
              id="disable-mfa-title"
              className="text-base font-semibold text-text-primary"
            >
              Disable Multi-Factor Authentication
            </h3>
            <p className="mt-1.5 text-xs text-text-secondary">
              Disabling MFA removes the second sign-in verification step and deletes all
              recovery codes. Confirm your identity with your current password and an
              authenticator or recovery code.
            </p>

            <form
              onSubmit={(event) => void handleDisableMfa(event)}
              className="mt-4 space-y-4"
            >
              <div>
                <label
                  htmlFor="disable-mfa-password"
                  className="block text-xs font-medium text-text-primary"
                >
                  Current Password
                </label>
                <input
                  id="disable-mfa-password"
                  type="password"
                  autoComplete="current-password"
                  value={disablePassword}
                  onChange={(event) => {
                    setDisablePassword(event.target.value)
                    setDisableError(null)
                  }}
                  className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
                />
              </div>

              <div className="flex gap-2 text-xs">
                <button
                  type="button"
                  onClick={() => {
                    setDisableMethod('totp')
                    setDisableCode('')
                    setDisableError(null)
                  }}
                  className={cn(
                    'cursor-pointer rounded-lg border px-2.5 py-1 font-medium',
                    disableMethod === 'totp'
                      ? 'border-accent-border bg-accent-soft text-accent'
                      : 'border-border text-text-secondary',
                  )}
                >
                  Authenticator Code
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setDisableMethod('recovery')
                    setDisableCode('')
                    setDisableError(null)
                  }}
                  className={cn(
                    'cursor-pointer rounded-lg border px-2.5 py-1 font-medium',
                    disableMethod === 'recovery'
                      ? 'border-accent-border bg-accent-soft text-accent'
                      : 'border-border text-text-secondary',
                  )}
                >
                  Recovery Code
                </button>
              </div>

              <div>
                <label
                  htmlFor="disable-mfa-code"
                  className="block text-xs font-medium text-text-primary"
                >
                  {disableMethod === 'totp' ? '6-Digit Code' : 'Unused Recovery Code'}
                </label>
                <input
                  id="disable-mfa-code"
                  type="text"
                  value={disableCode}
                  onChange={(event) => {
                    setDisableCode(event.target.value)
                    setDisableError(null)
                  }}
                  placeholder={disableMethod === 'totp' ? '123456' : 'XXXXX-XXXXX'}
                  className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 font-mono text-sm text-text-primary focus:border-accent focus:bg-surface"
                />
              </div>

              {disableError && (
                <p role="alert" className="text-xs text-status-error">
                  {disableError}
                </p>
              )}

              <div className="flex justify-end gap-2 pt-1">
                <Button
                  type="button"
                  variant="secondary"
                  size="sm"
                  onClick={() => setDisableModalOpen(false)}
                  disabled={mutations.disableMfa.isPending}
                >
                  Cancel
                </Button>
                <Button
                  type="submit"
                  variant="secondary"
                  size="sm"
                  disabled={mutations.disableMfa.isPending}
                  className="border-status-error-border bg-status-error-bg text-status-error hover:opacity-90"
                >
                  {mutations.disableMfa.isPending && <Spinner className="h-3.5 w-3.5" />}
                  <span>Confirm Disable MFA</span>
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </Card>
  )
}
