import { AlertCircle, CheckCircle2, Eye, EyeOff, Key, X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useSecurityMutations } from '../../hooks'
import type { ValidationErrors } from '../../types'
import { cn, extractValidationErrors, formatApiError } from '../../utils'
import { Button, Card, Spinner } from '../ui'

export function PasswordSecurityCard() {
  const mutations = useSecurityMutations()

  const [currentPassword, setCurrentPassword] = useState('')
  const [newPassword, setNewPassword] = useState('')
  const [confirmPassword, setConfirmPassword] = useState('')
  const [showPasswords, setShowPasswords] = useState(false)
  const [fieldErrors, setFieldErrors] = useState<ValidationErrors>({})
  const [feedback, setFeedback] = useState<{
    tone: 'ok' | 'error'
    message: string
  } | null>(null)

  const checks = {
    length: newPassword.length >= 12,
    upper: /[A-Z]/.test(newPassword),
    lower: /[a-z]/.test(newPassword),
    number: /\d/.test(newPassword),
    symbol: /[^A-Za-z0-9]/.test(newPassword),
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault()
    setFeedback(null)
    setFieldErrors({})

    if (!currentPassword) {
      setFieldErrors({ current_password: ['Current password is required.'] })
      return
    }
    if (newPassword !== confirmPassword) {
      setFieldErrors({ password: ['Password confirmation does not match.'] })
      return
    }

    try {
      const res = await mutations.changePassword.mutateAsync({
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      })
      setCurrentPassword('')
      setNewPassword('')
      setConfirmPassword('')
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      const serverErrors = extractValidationErrors(err)
      if (Object.keys(serverErrors).length > 0) {
        setFieldErrors(serverErrors)
      } else {
        setFeedback({ tone: 'error', message: formatApiError(err) })
      }
    }
  }

  return (
    <Card className="space-y-4 p-5">
      <div className="flex items-start justify-between gap-3">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
            <Key className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <h2 className="text-sm font-semibold text-text-primary">Change Password</h2>
            <p className="mt-0.5 text-xs text-text-muted">
              Use a unique 12+ character passphrase. Changing your password automatically
              signs out all other active sessions.
            </p>
          </div>
        </div>

        <button
          type="button"
          onClick={() => setShowPasswords((v) => !v)}
          className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-border px-2.5 py-1.5 text-xs font-medium text-text-secondary hover:bg-surface-hover hover:text-text-primary"
        >
          {showPasswords ? (
            <>
              <EyeOff className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Hide</span>
            </>
          ) : (
            <>
              <Eye className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Show</span>
            </>
          )}
        </button>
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
            aria-label="Dismiss password message"
            className="cursor-pointer opacity-75 hover:opacity-100"
          >
            <X className="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        </div>
      )}

      <form onSubmit={(event) => void handleSubmit(event)} className="space-y-4">
        <div>
          <label
            htmlFor="sec-current-password"
            className="block text-xs font-medium text-text-primary"
          >
            Current Password
          </label>
          <input
            id="sec-current-password"
            type={showPasswords ? 'text' : 'password'}
            autoComplete="current-password"
            value={currentPassword}
            onChange={(event) => setCurrentPassword(event.target.value)}
            className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
          />
          {fieldErrors.current_password?.[0] && (
            <p className="mt-1 text-xs text-status-error">
              {fieldErrors.current_password[0]}
            </p>
          )}
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label
              htmlFor="sec-new-password"
              className="block text-xs font-medium text-text-primary"
            >
              New Password
            </label>
            <input
              id="sec-new-password"
              type={showPasswords ? 'text' : 'password'}
              autoComplete="new-password"
              value={newPassword}
              onChange={(event) => setNewPassword(event.target.value)}
              className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
            />
            {fieldErrors.password?.[0] && (
              <p className="mt-1 text-xs text-status-error">{fieldErrors.password[0]}</p>
            )}
          </div>

          <div>
            <label
              htmlFor="sec-confirm-password"
              className="block text-xs font-medium text-text-primary"
            >
              Confirm New Password
            </label>
            <input
              id="sec-confirm-password"
              type={showPasswords ? 'text' : 'password'}
              autoComplete="new-password"
              value={confirmPassword}
              onChange={(event) => setConfirmPassword(event.target.value)}
              className="mt-1.5 h-10 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
            />
          </div>
        </div>

        <div className="flex flex-wrap gap-2 text-[11px]">
          {[
            { ok: checks.length, label: '12+ characters' },
            { ok: checks.upper, label: 'Uppercase' },
            { ok: checks.lower, label: 'Lowercase' },
            { ok: checks.number, label: 'Number' },
            { ok: checks.symbol, label: 'Symbol' },
          ].map((rule) => (
            <span
              key={rule.label}
              className={cn(
                'rounded-md border px-2 py-0.5 font-medium',
                rule.ok
                  ? 'border-status-ok-border bg-status-ok-bg text-status-ok'
                  : 'border-border bg-bg-subtle text-text-muted',
              )}
            >
              {rule.label}
            </span>
          ))}
        </div>

        <div>
          <Button
            type="submit"
            variant="primary"
            size="sm"
            disabled={mutations.changePassword.isPending}
          >
            {mutations.changePassword.isPending && <Spinner className="h-3.5 w-3.5" />}
            <span>Update Password</span>
          </Button>
        </div>
      </form>
    </Card>
  )
}
