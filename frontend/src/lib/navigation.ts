import {
  AlertTriangle,
  BarChart3,
  Bell,
  Globe,
  HeartPulse,
  History,
  LayoutDashboard,
  Radar,
  Radio,
  Settings,
  type LucideIcon,
} from 'lucide-react'

export interface DashboardNavItem {
  path: string
  label: string
  pageTitle: string
  description: string
  group: 'Monitoring' | 'Workspace'
  icon: LucideIcon
}

export interface BreadcrumbItem {
  label: string
  to?: string
}

export const DASHBOARD_NAV_ITEMS: ReadonlyArray<DashboardNavItem> = [
  {
    path: '/dashboard',
    label: 'Overview',
    pageTitle: 'Overview',
    description: 'Real-time operational summary of your monitored websites.',
    group: 'Monitoring',
    icon: LayoutDashboard,
  },
  {
    path: '/monitors',
    label: 'Monitors',
    pageTitle: 'Monitors',
    description: 'Configure and track HTTP/HTTPS endpoints across your sites.',
    group: 'Monitoring',
    icon: Globe,
  },
  {
    path: '/heartbeats',
    label: 'Heartbeats',
    pageTitle: 'Heartbeats',
    description:
      'Monitor external cron jobs, workers, and scheduled scripts via push pings.',
    group: 'Monitoring',
    icon: HeartPulse,
  },
  {
    path: '/advanced-monitoring',
    label: 'Advanced',
    pageTitle: 'Advanced Monitoring',
    description:
      'Monitor SSL certificates, domain expiry, DNS integrity, latency percentiles, and content rules.',
    group: 'Monitoring',
    icon: Radar,
  },
  {
    path: '/incidents',
    label: 'Incidents',
    pageTitle: 'Incidents',
    description: 'Track downtime events, impact durations, and recovery timelines.',
    group: 'Monitoring',
    icon: AlertTriangle,
  },
  {
    path: '/history',
    label: 'History',
    pageTitle: 'Monitoring History',
    description: 'Inspect individual check executions, status codes, and latency logs.',
    group: 'Monitoring',
    icon: History,
  },
  {
    path: '/reports',
    label: 'Reports',
    pageTitle: 'Reports',
    description: 'Generate availability summaries and SLA uptime breakdowns.',
    group: 'Workspace',
    icon: BarChart3,
  },
  {
    path: '/status-pages',
    label: 'Status Pages',
    pageTitle: 'Status Pages',
    description: 'Publish shareable public status pages, incidents, and maintenance.',
    group: 'Workspace',
    icon: Radio,
  },
  {
    path: '/notifications',
    label: 'Notifications',
    pageTitle: 'Notifications',
    description: 'Manage email and Telegram downtime alerting channels.',
    group: 'Workspace',
    icon: Bell,
  },
  {
    path: '/settings',
    label: 'Settings',
    pageTitle: 'Settings',
    description: 'Manage administrator preferences, appearance, and system health.',
    group: 'Workspace',
    icon: Settings,
  },
]

export function getNavigationMeta(pathname: string): {
  title: string
  breadcrumbs: BreadcrumbItem[]
  item: DashboardNavItem | null
} {
  const matched =
    DASHBOARD_NAV_ITEMS.find(
      (item) => pathname === item.path || pathname.startsWith(`${item.path}/`),
    ) ?? null

  if (!matched) {
    return {
      title: 'Dashboard',
      breadcrumbs: [{ label: 'UptimeWatch', to: '/dashboard' }],
      item: null,
    }
  }

  if (matched.path === '/dashboard') {
    return {
      title: matched.pageTitle,
      breadcrumbs: [{ label: 'UptimeWatch' }, { label: matched.pageTitle }],
      item: matched,
    }
  }

  if (pathname.startsWith('/heartbeats/')) {
    const heartbeatId = pathname.replace('/heartbeats/', '')
    return {
      title: `Heartbeat #${heartbeatId}`,
      breadcrumbs: [
        { label: 'UptimeWatch', to: '/dashboard' },
        { label: 'Heartbeats', to: '/heartbeats' },
        { label: `#${heartbeatId}` },
      ],
      item: matched,
    }
  }

  if (pathname.startsWith('/incidents/')) {
    const incidentId = pathname.replace('/incidents/', '')
    return {
      title: `Incident #${incidentId}`,
      breadcrumbs: [
        { label: 'UptimeWatch', to: '/dashboard' },
        { label: 'Incidents', to: '/incidents' },
        { label: `#${incidentId}` },
      ],
      item: matched,
    }
  }

  if (pathname.startsWith('/reports/monitors/')) {
    const monitorId = pathname.replace('/reports/monitors/', '')
    return {
      title: `Monitor #${monitorId} Report`,
      breadcrumbs: [
        { label: 'UptimeWatch', to: '/dashboard' },
        { label: 'Reports', to: '/reports' },
        { label: `Monitor #${monitorId}` },
      ],
      item: matched,
    }
  }

  if (pathname.startsWith('/advanced-monitoring/')) {
    const subSection = pathname.replace('/advanced-monitoring/', '')
    const subTitles: Record<string, string> = {
      ssl: 'SSL Certificates',
      domains: 'Domain Expiry',
      dns: 'DNS Records',
      performance: 'Performance Intelligence',
      content: 'Content Monitoring',
    }
    const label = subTitles[subSection] ?? subSection
    return {
      title: label,
      breadcrumbs: [
        { label: 'UptimeWatch', to: '/dashboard' },
        { label: 'Advanced Monitoring', to: '/advanced-monitoring' },
        { label },
      ],
      item: matched,
    }
  }

  if (pathname.startsWith('/status-pages/')) {
    const pageId = pathname.replace('/status-pages/', '')
    return {
      title: `Status Page #${pageId}`,
      breadcrumbs: [
        { label: 'UptimeWatch', to: '/dashboard' },
        { label: 'Status Pages', to: '/status-pages' },
        { label: `#${pageId}` },
      ],
      item: matched,
    }
  }

  return {
    title: matched.pageTitle,
    breadcrumbs: [
      { label: 'UptimeWatch', to: '/dashboard' },
      { label: matched.pageTitle },
    ],
    item: matched,
  }
}
