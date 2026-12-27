import { AlertCircle, Clock, Eye, EyeOff, Lock, Mail } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useLocation, useNavigate } from 'react-router'
import { BrandLogo, Button, Card, Spinner } from '../components/ui'
import { useAuth } from '../hooks'
import type { ValidationErrors } from '../types'
import { cn, extractValidationErrors, formatApiError } from '../utils'

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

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
    fromPath !== '/login'
  ) {
    return fromPath
  }
  return '/dashboard'
}

export function LoginPage() {
  const { login, sessionExpiredMessage, clearSessionExpiredMessage } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()

  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [remember, setRemember] = useState(false)
  const [showPassword, setShowPassword] = useState(false)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const [fieldErrors, setFieldErrors] = useState<ValidationErrors>({})

  function validateLocally(): ValidationErrors {
    const errors: ValidationErrors = {}
    const trimmedEmail = email.trim()

    if (trimmedEmail.length === 0) {
      errors.email = ['Email address is required.']
    } else if (!EMAIL_PATTERN.test(trimmedEmail)) {
      errors.email = ['Enter a valid email address.']
    }

    if (password.length === 0) {
      errors.password = ['Password is required.']
    }

    return errors
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    if (isSubmitting) {
      return
    }

    clearSessionExpiredMessage()
    setFormError(null)

    const clientErrors = validateLocally()
    if (Object.keys(clientErrors).length > 0) {
      setFieldErrors(clientErrors)
      return
    }

    setFieldErrors({})
    setIsSubmitting(true)

    try {
      const result = await login({
        email: email.trim(),
        password,
        remember,
      })

      if (result.mfaRequired) {
        navigate('/login/mfa', { state: location.state, replace: true })
        return
      }

      navigate(resolvePostLoginPath(location.state), { replace: true })
    } catch (error: unknown) {
      const serverFieldErrors = extractValidationErrors(error)
      if (Object.keys(serverFieldErrors).length > 0) {
        setFieldErrors(serverFieldErrors)
      } else {
        setFormError(formatApiError(error))
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  const emailError = fieldErrors.email?.[0]
  const passwordError = fieldErrors.password?.[0]

  return (
    <div className="flex flex-1 flex-col items-center justify-center py-4 sm:py-8">
      <div className="w-full max-w-md space-y-6">
        <div className="flex flex-col items-center text-center">
          <BrandLogo size="lg" showWordmark={false} className="mb-4" />
          <h1 className="text-2xl font-bold tracking-tight text-text-primary sm:text-3xl">
            Sign in to UptimeWatch
          </h1>
          <p className="mt-2 text-sm text-text-secondary">
            Know when your website goes down.
          </p>
        </div>

        <Card className="p-6 shadow-surface-md sm:p-8">
          <div className="mb-6 flex items-center justify-between border-b border-border pb-4">
            <div>
              <h2 className="text-sm font-semibold text-text-primary">
                Administrator Sign In
              </h2>
              <p className="mt-0.5 text-xs text-text-muted">
                Private single-administrator access
              </p>
            </div>
            <div
              className="flex h-9 w-9 items-center justify-center rounded-xl border border-accent-border bg-accent-soft text-accent"
              aria-hidden="true"
            >
              <Lock className="h-4 w-4" />
            </div>
          </div>

          {sessionExpiredMessage && (
            <div
              role="status"
              className="mb-5 flex items-start gap-2.5 rounded-xl border border-status-pending-border bg-status-pending-bg px-3.5 py-3 text-sm"
            >
              <Clock
                className="mt-0.5 h-4 w-4 shrink-0 text-status-pending"
                aria-hidden="true"
              />
              <span className="text-text-primary">{sessionExpiredMessage}</span>
            </div>
          )}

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
            <div>
              <label
                htmlFor="email"
                className="mb-1.5 block text-sm font-medium text-text-primary"
              >
                Email address
              </label>
              <div className="relative">
                <Mail
                  className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-text-muted"
                  aria-hidden="true"
                />
                <input
                  id="email"
                  name="email"
                  type="email"
                  autoComplete="email"
                  autoFocus
                  required
                  disabled={isSubmitting}
                  value={email}
                  onChange={(event) => {
                    setEmail(event.target.value)
                    if (fieldErrors.email) {
                      setFieldErrors((prev) => ({ ...prev, email: [] }))
                    }
                  }}
                  placeholder="admin@example.com"
                  aria-invalid={Boolean(emailError)}
                  aria-describedby={emailError ? 'email-error' : undefined}
                  className={cn(
                    'h-11 w-full rounded-xl border bg-bg-subtle pr-3.5 pl-10 text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface disabled:cursor-not-allowed disabled:opacity-60',
                    emailError ? 'border-status-error' : 'border-border',
                  )}
                />
              </div>
              {emailError && (
                <p id="email-error" className="mt-1.5 text-xs text-status-error">
                  {emailError}
                </p>
              )}
            </div>

            <div>
              <label
                htmlFor="password"
                className="mb-1.5 block text-sm font-medium text-text-primary"
              >
                Password
              </label>
              <div className="relative">
                <Lock
                  className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-text-muted"
                  aria-hidden="true"
                />
                <input
                  id="password"
                  name="password"
                  type={showPassword ? 'text' : 'password'}
                  autoComplete="current-password"
                  required
                  disabled={isSubmitting}
                  value={password}
                  onChange={(event) => {
                    setPassword(event.target.value)
                    if (fieldErrors.password) {
                      setFieldErrors((prev) => ({ ...prev, password: [] }))
                    }
                  }}
                  placeholder="Enter your password"
                  aria-invalid={Boolean(passwordError)}
                  aria-describedby={passwordError ? 'password-error' : undefined}
                  className={cn(
                    'h-11 w-full rounded-xl border bg-bg-subtle pr-11 pl-10 text-sm text-text-primary placeholder:text-text-muted transition-colors focus:border-accent focus:bg-surface disabled:cursor-not-allowed disabled:opacity-60',
                    passwordError ? 'border-status-error' : 'border-border',
                  )}
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((visible) => !visible)}
                  disabled={isSubmitting}
                  aria-label={showPassword ? 'Hide password' : 'Show password'}
                  aria-pressed={showPassword}
                  className="absolute top-1/2 right-2 flex h-8 w-8 -translate-y-1/2 cursor-pointer items-center justify-center rounded-lg text-text-muted transition-colors hover:bg-surface-hover hover:text-text-primary disabled:cursor-not-allowed disabled:opacity-60"
                >
                  {showPassword ? (
                    <EyeOff className="h-4 w-4" aria-hidden="true" />
                  ) : (
                    <Eye className="h-4 w-4" aria-hidden="true" />
                  )}
                </button>
              </div>
              {passwordError && (
                <p id="password-error" className="mt-1.5 text-xs text-status-error">
                  {passwordError}
                </p>
              )}
            </div>

            <div className="flex items-start gap-2.5">
              <input
                id="remember"
                name="remember"
                type="checkbox"
                checked={remember}
                disabled={isSubmitting}
                onChange={(event) => setRemember(event.target.checked)}
                className="mt-0.5 h-4 w-4 cursor-pointer rounded border-border accent-accent"
              />
              <label htmlFor="remember" className="cursor-pointer select-none">
                <span className="block text-sm font-medium text-text-primary">
                  Keep me signed in
                </span>
                <span className="block text-xs text-text-muted">
                  Maintains your authenticated session on this browser across restarts.
                </span>
              </label>
            </div>

            <Button
              type="submit"
              variant="primary"
              size="md"
              disabled={isSubmitting}
              className="h-11 w-full"
            >
              {isSubmitting && <Spinner className="h-4 w-4" />}
              <span>{isSubmitting ? 'Signing in…' : 'Sign in'}</span>
            </Button>
          </form>
        </Card>

        <p className="text-center text-xs text-text-muted">
          Self-hosted single-administrator instance. Public registration is disabled.
        </p>
      </div>
    </div>
  )
}
