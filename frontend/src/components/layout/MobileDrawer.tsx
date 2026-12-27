import { X } from 'lucide-react'
import { useEffect } from 'react'
import { NavLink } from 'react-router'
import { useHealthStatus } from '../../hooks'
import { DASHBOARD_NAV_ITEMS } from '../../lib'
import { cn } from '../../utils'
import { BrandLogo } from '../ui'

interface MobileDrawerProps {
  isOpen: boolean
  onClose: () => void
}

const NAV_GROUPS: ReadonlyArray<'Monitoring' | 'Workspace'> = ['Monitoring', 'Workspace']

export function MobileDrawer({ isOpen, onClose }: MobileDrawerProps) {
  const { data: health, isPending, isError } = useHealthStatus()
  const isHealthy = !isPending && !isError && health?.status === 'ok'

  useEffect(() => {
    if (!isOpen) {
      return
    }

    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        onClose()
      }
    }

    document.addEventListener('keydown', handleKeyDown)
    return () => document.removeEventListener('keydown', handleKeyDown)
  }, [isOpen, onClose])

  if (!isOpen) {
    return null
  }

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Mobile navigation menu"
      className="fixed inset-0 z-40 flex lg:hidden"
    >
      <div
        aria-hidden="true"
        onClick={onClose}
        className="fixed inset-0 bg-black/50 backdrop-blur-[1px]"
      />

      <div className="relative z-10 flex h-full w-72 max-w-[85vw] flex-col border-r border-border bg-surface shadow-surface-md">
        <div className="flex h-16 shrink-0 items-center justify-between border-b border-border px-4">
          <NavLink to="/dashboard" onClick={onClose} aria-label="UptimeWatch Overview">
            <BrandLogo size="sm" />
          </NavLink>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close navigation menu"
            className="flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-text-muted transition-colors hover:bg-surface-hover hover:text-text-primary"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>

        <nav
          aria-label="Mobile navigation"
          className="flex-1 space-y-5 overflow-y-auto px-3 py-4"
        >
          {NAV_GROUPS.map((group) => {
            const items = DASHBOARD_NAV_ITEMS.filter((item) => item.group === group)
            return (
              <div key={group} className="space-y-1">
                <p className="px-2.5 pb-1 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                  {group}
                </p>
                {items.map((item) => {
                  const Icon = item.icon
                  return (
                    <NavLink
                      key={item.path}
                      to={item.path}
                      onClick={onClose}
                      className={({ isActive }) =>
                        cn(
                          'flex items-center gap-3 rounded-xl border px-3 py-2.5 text-sm transition-colors duration-150',
                          isActive
                            ? 'border-accent-border bg-accent-soft font-medium text-accent'
                            : 'border-transparent text-text-secondary hover:bg-surface-hover hover:text-text-primary',
                        )
                      }
                    >
                      <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                      <span className="truncate">{item.label}</span>
                    </NavLink>
                  )
                })}
              </div>
            )
          })}
        </nav>

        <div className="shrink-0 border-t border-border p-3">
          <div className="flex items-center justify-between rounded-xl border border-border bg-bg-subtle px-3 py-2 text-xs">
            <div className="flex items-center gap-2 min-w-0">
              <span
                aria-hidden="true"
                className={cn(
                  'h-2 w-2 shrink-0 rounded-full',
                  isHealthy
                    ? 'bg-status-ok'
                    : isError
                      ? 'bg-status-error'
                      : 'bg-status-pending',
                )}
              />
              <span className="truncate font-medium text-text-secondary">
                {isHealthy
                  ? 'API Connected'
                  : isError
                    ? 'API Unavailable'
                    : 'Checking API…'}
              </span>
            </div>
            {isHealthy && (
              <span className="shrink-0 font-mono text-[11px] text-text-muted">
                v{health.version}
              </span>
            )}
          </div>
        </div>
      </div>
    </div>
  )
}
