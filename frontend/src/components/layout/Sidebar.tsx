import { PanelLeftClose, PanelLeftOpen } from 'lucide-react'
import { NavLink } from 'react-router'
import { useHealthStatus } from '../../hooks'
import { DASHBOARD_NAV_ITEMS } from '../../lib'
import { cn } from '../../utils'
import { BrandLogo } from '../ui'

interface SidebarProps {
  collapsed: boolean
  onToggleCollapse: () => void
}

const NAV_GROUPS: ReadonlyArray<'Monitoring' | 'Workspace'> = ['Monitoring', 'Workspace']

export function Sidebar({ collapsed, onToggleCollapse }: SidebarProps) {
  const { data: health, isPending, isError } = useHealthStatus()
  const isHealthy = !isPending && !isError && health?.status === 'ok'

  return (
    <aside
      aria-label="Primary navigation"
      className={cn(
        'hidden lg:sticky lg:top-0 lg:flex lg:h-screen lg:shrink-0 lg:flex-col border-r border-border bg-surface transition-[width] duration-200',
        collapsed ? 'lg:w-[72px]' : 'lg:w-64',
      )}
    >
      <div
        className={cn(
          'flex h-16 shrink-0 items-center border-b border-border',
          collapsed ? 'justify-center px-2' : 'justify-between px-4',
        )}
      >
        <NavLink
          to="/dashboard"
          aria-label="UptimeWatch Overview"
          className="inline-flex items-center rounded-lg"
        >
          <BrandLogo size="sm" showWordmark={!collapsed} />
        </NavLink>

        {!collapsed && (
          <button
            type="button"
            onClick={onToggleCollapse}
            aria-label="Collapse sidebar"
            title="Collapse sidebar"
            className="flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-text-muted transition-colors hover:bg-surface-hover hover:text-text-primary"
          >
            <PanelLeftClose className="h-4 w-4" aria-hidden="true" />
          </button>
        )}
      </div>

      <nav className="flex-1 space-y-5 overflow-y-auto px-3 py-4">
        {NAV_GROUPS.map((group) => {
          const items = DASHBOARD_NAV_ITEMS.filter((item) => item.group === group)
          return (
            <div key={group} className="space-y-1">
              {!collapsed ? (
                <p className="px-2.5 pb-1 text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                  {group}
                </p>
              ) : (
                <div className="mx-auto my-2 h-px w-6 bg-border" aria-hidden="true" />
              )}

              {items.map((item) => {
                const Icon = item.icon
                return (
                  <NavLink
                    key={item.path}
                    to={item.path}
                    title={collapsed ? item.label : undefined}
                    aria-label={collapsed ? item.label : undefined}
                    className={({ isActive }) =>
                      cn(
                        'group flex items-center rounded-xl border text-sm transition-colors duration-150',
                        collapsed ? 'justify-center p-2.5' : 'gap-3 px-3 py-2',
                        isActive
                          ? 'border-accent-border bg-accent-soft font-medium text-accent'
                          : 'border-transparent text-text-secondary hover:bg-surface-hover hover:text-text-primary',
                      )
                    }
                  >
                    <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                    {!collapsed && <span className="truncate">{item.label}</span>}
                  </NavLink>
                )
              })}
            </div>
          )
        })}
      </nav>

      <div className="shrink-0 border-t border-border p-3">
        {collapsed ? (
          <div className="flex flex-col items-center gap-2">
            <span
              title={
                isHealthy
                  ? `API Connected (v${health.version})`
                  : isError
                    ? 'API Unavailable'
                    : 'Checking API…'
              }
              className={cn(
                'h-2.5 w-2.5 rounded-full',
                isHealthy
                  ? 'bg-status-ok'
                  : isError
                    ? 'bg-status-error'
                    : 'bg-status-pending',
              )}
            />
            <button
              type="button"
              onClick={onToggleCollapse}
              aria-label="Expand sidebar"
              title="Expand sidebar"
              className="flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-text-muted transition-colors hover:bg-surface-hover hover:text-text-primary"
            >
              <PanelLeftOpen className="h-4 w-4" aria-hidden="true" />
            </button>
          </div>
        ) : (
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
        )}
      </div>
    </aside>
  )
}
