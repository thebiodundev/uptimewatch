import { AlertCircle, ArrowLeft, KeyRound, ShieldCheck } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { Navigate, useLocation, useNavigate } from 'react-router'
import { BrandLogo, Button, Card, Spinner } from '../components/ui'
import { useAuth } from '../hooks'
import { cn, extractValidationErrors, formatApiError } from '../utils'

interface LoginLocationState {
  from?: {
    pathname?: string
  }
}

function resolvePostLoginPath(state: unknown): string {
  const fromPath = (state as LoginLocationState | null)?.from?.pathname
  if (
    typeof fromPath === 'string' &&
    fromPath.startsWith('/') &&
    !fromPath.startsWith('//') &&
    fromPath !== '/login' &&
    fromPath !== '/login/mfa'
  ) {
    return fromPath
  }
  return '/dashboard'
}

export function MfaChallengePage() {
  const { pendingMfaChallenge, verifyMfaCode, verifyMfaRecovery, cancelMfaChallenge } =
    useAuth()
  const navigate = useNavigate()
  const location = useLocation()

  const [mode, setMode] = useState<'totp' | 'recovery'>('totp')
  const [code, setCode] = useState('')
  const [recoveryCode, setRecoveryCode] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const [fieldError, setFieldError] = useState<string | null>(null)

  if (!pendingMfaChallenge) {
    return <Navigate to="/login" replace />
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (isSubmitting) return

    setFormError(null)
    setFieldError(null)

    if (mode === 'totp') {
      const cleaned = code.replace(/\D+/g, '')
      if (cleaned.length !== 6) {
        setFieldError('Enter the 6-digit verification code from your authenticator app.')
        return
      }

      setIsSubmitting(true)
      try {
        await verifyMfaCode(cleaned)
        navigate(resolvePostLoginPath(location.state), { replace: true })
      } catch (err: unknown) {
        const validation = extractValidationErrors(err)
        if (validation.code?.[0]) {
          setFieldError(validation.code[0])
        } else {
          setFormError(formatApiError(err))
        }
      } finally {
        setIsSubmitting(false)
      }
      return
    }

    const trimmedRecovery = recoveryCode.trim()
    if (trimmedRecovery.length < 8) {
      setFieldError('Enter a valid single-use recovery code (e.g. XXXXX-XXXXX).')
      return
    }

    setIsSubmitting(true)
    try {
      await verifyMfaRecovery(trimmedRecovery)
      navigate(resolvePostLoginPath(location.state), { replace: true })
    } catch (err: unknown) {
      const validation = extractValidationErrors(err)
      if (validation.recovery_code?.[0]) {
        setFieldError(validation.recovery_code[0])
      } else {
        setFormError(formatApiError(err))
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  function handleBackToLogin() {
    cancelMfaChallenge()
    navigate('/login', { replace: true })
  }

  return (
    <div className="flex flex-1 flex-col items-center justify-center py-4 sm:py-8">
      <div className="w-full max-w-md space-y-6">
        <div className="flex flex-col items-center text-center">
          <BrandLogo size="lg" showWordmark={false} className="mb-4" />
          <h1 className="text-2xl font-bold tracking-tight text-text-primary sm:text-3xl">
            Two-Factor Verification
          </h1>
          <p className="mt-2 text-sm text-text-secondary">
            {mode === 'totp'
              ? 'Enter the 6-digit code from your authenticator app to complete sign in.'
              : 'Enter one of your single-use recovery codes to access your account.'}
          </p>
        </div>

        <Card className="p-6 shadow-surface-md sm:p-8">
          <div className="mb-6 flex items-center justify-between border-b border-border pb-4">
            <div>
              <h2 className="text-sm font-semibold text-text-primary">
                {mode === 'totp' ? 'Authenticator Code' : 'Recovery Code'}
              </h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Challenge expires in{' '}
                {Math.round(pendingMfaChallenge.expiresInSeconds / 60)} minutes
              </p>
            </div>
            <div
              className="flex h-9 w-9 items-center justify-center rounded-xl border border-accent-border bg-accent-soft text-accent"
              aria-hidden="true"
            >
              {mode === 'totp' ? (
                <ShieldCheck className="h-4 w-4" />
              ) : (
                <KeyRound className="h-4 w-4" />
              )}
            </div>
          </div>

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
            className="space-y-5"
          >
            {mode === 'totp' ? (
              <div>
                <label
                  htmlFor="mfa-code"
                  className="mb-1.5 block text-sm font-medium text-text-primary"
                >
                  6-digit verification code
                </label>
                <input
                  id="mfa-code"
                  name="code"
                  type="text"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  autoFocus
                  maxLength={7}
                  disabled={isSubmitting}
                  value={code}
                  onChange={(event) => {
                    setCode(event.target.value.replace(/[^\d\s]/g, ''))
                    setFieldError(null)
                    setFormError(null)
                  }}
                  placeholder="123456"
                  aria-invalid={Boolean(fieldError)}
                  aria-describedby={fieldError ? 'mfa-field-error' : undefined}
                  className={cn(
                    'h-12 w-full rounded-xl border bg-bg-subtle px-4 text-center font-mono text-xl tracking-[0.35em] text-text-primary placeholder:tracking-normal placeholder:text-text-muted focus:border-accent focus:bg-surface disabled:opacity-60',
                    fieldError ? 'border-status-error' : 'border-border',
                  )}
                />
                {fieldError && (
                  <p id="mfa-field-error" className="mt-1.5 text-xs text-status-error">
                    {fieldError}
                  </p>
                )}
              </div>
            ) : (
              <div>
                <label
                  htmlFor="mfa-recovery-code"
                  className="mb-1.5 block text-sm font-medium text-text-primary"
                >
                  Single-use recovery code
                </label>
                <input
                  id="mfa-recovery-code"
                  name="recovery_code"
                  type="text"
                  autoComplete="off"
                  autoFocus
                  maxLength={32}
                  disabled={isSubmitting}
                  value={recoveryCode}
                  onChange={(event) => {
                    setRecoveryCode(event.target.value.toUpperCase())
                    setFieldError(null)
                    setFormError(null)
                  }}
                  placeholder="XXXXX-XXXXX"
                  aria-invalid={Boolean(fieldError)}
                  aria-describedby={fieldError ? 'mfa-field-error' : undefined}
                  className={cn(
                    'h-11 w-full rounded-xl border bg-bg-subtle px-4 text-center font-mono text-base tracking-widest text-text-primary placeholder:text-text-muted focus:border-accent focus:bg-surface disabled:opacity-60',
                    fieldError ? 'border-status-error' : 'border-border',
                  )}
                />
                {fieldError && (
                  <p id="mfa-field-error" className="mt-1.5 text-xs text-status-error">
                    {fieldError}
                  </p>
                )}
              </div>
            )}

            <Button
              type="submit"
              variant="primary"
              size="md"
              disabled={isSubmitting}
              className="h-11 w-full"
            >
              {isSubmitting && <Spinner className="h-4 w-4" />}
              <span>
                {isSubmitting
                  ? 'Verifying…'
                  : mode === 'totp'
                    ? 'Verify & Sign in'
                    : 'Verify Recovery Code'}
              </span>
            </Button>
          </form>

          <div className="mt-5 flex flex-col gap-2.5 border-t border-border pt-4 text-center text-xs">
            <button
              type="button"
              onClick={() => {
                setMode((prev) => (prev === 'totp' ? 'recovery' : 'totp'))
                setFieldError(null)
                setFormError(null)
              }}
              className="cursor-pointer font-medium text-accent hover:text-accent-hover"
            >
              {mode === 'totp'
                ? 'Lost your authenticator? Use a recovery code'
                : 'Use 6-digit authenticator code instead'}
            </button>

            <button
              type="button"
              onClick={handleBackToLogin}
              className="inline-flex cursor-pointer items-center justify-center gap-1.5 font-medium text-text-secondary hover:text-text-primary"
            >
              <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Back to sign in</span>
            </button>
          </div>
        </Card>
      </div>
    </div>
  )
}
