import { Activity, FileSearch, Globe2, Network, Radar, ShieldCheck } from 'lucide-react'
import { NavLink } from 'react-router'

const SUB_NAV_ITEMS = [
  { to: '/advanced-monitoring', label: 'Overview', icon: Radar, end: true },
  {
    to: '/advanced-monitoring/ssl',
    label: 'SSL Certificates',
    icon: ShieldCheck,
    end: false,
  },
  { to: '/advanced-monitoring/domains', label: 'Domains', icon: Globe2, end: false },
  { to: '/advanced-monitoring/dns', label: 'DNS Records', icon: Network, end: false },
  {
    to: '/advanced-monitoring/performance',
    label: 'Performance',
    icon: Activity,
    end: false,
  },
  { to: '/advanced-monitoring/content', label: 'Content', icon: FileSearch, end: false },
] as const

export function AdvancedMonitoringNav() {
  return (
    <nav
      aria-label="Advanced monitoring sections"
      className="flex items-center gap-1 overflow-x-auto rounded-xl border border-border bg-surface p-1.5"
    >
      {SUB_NAV_ITEMS.map(({ to, label, icon: Icon, end }) => (
        <NavLink
          key={to}
          to={to}
          end={end}
          className={({ isActive }) =>
            `inline-flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium transition-colors ${
              isActive
                ? 'bg-accent text-accent-contrast shadow-xs'
                : 'text-text-muted hover:bg-surface-hover hover:text-text-primary'
            }`
          }
        >
          <Icon className="h-3.5 w-3.5" />
          <span>{label}</span>
        </NavLink>
      ))}
    </nav>
  )
}

export function getAdvancedStatusBadgeClass(status: string): string {
  switch (status) {
    case 'valid':
    case 'active':
    case 'matched':
    case 'resolved':
      return 'border-status-ok-border bg-status-ok-bg text-status-ok'
    case 'expiring_soon':
    case 'changed':
    case 'warning':
      return 'border-status-pending-border bg-status-pending-bg text-status-pending'
    case 'expired':
    case 'invalid':
    case 'missing':
    case 'failed':
    case 'error':
    case 'critical':
    case 'open':
      return 'border-status-error-border bg-status-error-bg text-status-error'
    default:
      return 'border-border bg-bg-subtle text-text-muted'
  }
}

export function formatAdvancedStatusLabel(status: string): string {
  return status.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
}

export function formatShortDateTime(iso: string | null | undefined): string {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return '—'
  return date.toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}
