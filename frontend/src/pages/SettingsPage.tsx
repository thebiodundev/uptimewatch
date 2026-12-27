import { Moon, Shield, Sun, User } from 'lucide-react'
import {
  ActiveSessionsCard,
  LoginActivityCard,
  MfaSecurityCard,
  PasswordSecurityCard,
  SecurityNotificationsCard,
} from '../components/security'
import { ApiStatusCard, Badge, Card } from '../components/ui'
import { useAuth, useTheme } from '../hooks'
import { cn } from '../utils'

export function SettingsPage() {
  const { user } = useAuth()
  const { theme, setTheme } = useTheme()

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold tracking-tight text-text-primary">Settings</h1>
        <p className="mt-1 text-sm text-text-secondary">
          Manage administrator account security, multi-factor authentication, active
          sessions, appearance, and API diagnostics.
        </p>
      </div>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="space-y-4 p-5">
          <div className="flex items-start justify-between gap-3">
            <div className="flex items-center gap-3">
              <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-bg-subtle text-text-secondary">
                <User className="h-5 w-5" aria-hidden="true" />
              </div>
              <div>
                <h2 className="text-sm font-semibold text-text-primary">
                  Administrator Account
                </h2>
                <p className="text-xs text-text-muted">
                  Single-administrator self-hosted access
                </p>
              </div>
            </div>
            <Badge tone="ok" showDot>
              Active
            </Badge>
          </div>

          <dl className="grid grid-cols-1 gap-3 border-t border-border pt-4 sm:grid-cols-2">
            <div className="rounded-xl border border-border bg-bg-subtle px-3.5 py-2.5">
              <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                Name
              </dt>
              <dd className="mt-1 truncate text-sm font-medium text-text-primary">
                {user?.name ?? '—'}
              </dd>
            </div>
            <div className="rounded-xl border border-border bg-bg-subtle px-3.5 py-2.5">
              <dt className="text-[11px] font-medium uppercase tracking-wider text-text-muted">
                Email
              </dt>
              <dd className="mt-1 truncate text-sm font-medium text-text-primary">
                {user?.email ?? '—'}
              </dd>
            </div>
          </dl>

          <p className="inline-flex items-center gap-1.5 text-xs text-text-muted">
            <Shield className="h-3.5 w-3.5 text-accent" aria-hidden="true" />
            Protected by Laravel Sanctum cookie-based session authentication.
          </p>
        </Card>

        <Card className="space-y-4 p-5">
          <div>
            <h2 className="text-sm font-semibold text-text-primary">Appearance</h2>
            <p className="mt-0.5 text-xs text-text-muted">
              Choose how UptimeWatch looks on this browser. Saved automatically.
            </p>
          </div>

          <div
            role="group"
            aria-label="Theme appearance"
            className="grid grid-cols-2 gap-3 pt-1"
          >
            <button
              type="button"
              onClick={() => setTheme('light')}
              aria-pressed={theme === 'light'}
              className={cn(
                'flex cursor-pointer items-center gap-3 rounded-xl border px-4 py-3.5 text-left transition-colors',
                theme === 'light'
                  ? 'border-accent-border bg-accent-soft text-accent'
                  : 'border-border bg-bg-subtle text-text-secondary hover:border-border-strong hover:text-text-primary',
              )}
            >
              <Sun className="h-4 w-4 shrink-0" aria-hidden="true" />
              <div>
                <p className="text-sm font-medium">Light</p>
                <p className="text-xs opacity-80">Bright canvas</p>
              </div>
            </button>

            <button
              type="button"
              onClick={() => setTheme('dark')}
              aria-pressed={theme === 'dark'}
              className={cn(
                'flex cursor-pointer items-center gap-3 rounded-xl border px-4 py-3.5 text-left transition-colors',
                theme === 'dark'
                  ? 'border-accent-border bg-accent-soft text-accent'
                  : 'border-border bg-bg-subtle text-text-secondary hover:border-border-strong hover:text-text-primary',
              )}
            >
              <Moon className="h-4 w-4 shrink-0" aria-hidden="true" />
              <div>
                <p className="text-sm font-medium">Dark</p>
                <p className="text-xs opacity-80">Low-glare slate</p>
              </div>
            </button>
          </div>
        </Card>
      </div>

      {/* Account Security Sections */}
      <section aria-label="Account security" className="space-y-5">
        <MfaSecurityCard />

        <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
          <PasswordSecurityCard />
          <SecurityNotificationsCard />
        </div>

        <ActiveSessionsCard />
        <LoginActivityCard />
      </section>

      <section aria-label="Backend API health">
        <ApiStatusCard />
      </section>
    </div>
  )
}
