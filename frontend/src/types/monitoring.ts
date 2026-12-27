export type TimeRange = '24h' | '7d' | '30d' | '90d'

export type MonitorHealthStatus = 'operational' | 'down' | 'paused' | 'pending'

export interface DashboardSummary {
  totalMonitors: number
  operational: number
  down: number
  overallUptimePercent: number | null
}

export interface UptimeDataPoint {
  timestamp: string
  label: string
  uptimePercent: number
}

export interface ResponseTimeDataPoint {
  timestamp: string
  label: string
  responseTimeMs: number
}

export interface MonitorSummary {
  id: number | string
  name: string
  url: string
  status: MonitorHealthStatus
  responseTimeMs: number | null
  lastCheckedAt: string | null
  uptimePercent: number | null
}

export interface IncidentSummary {
  id: number | string
  monitorName: string
  status: 'ongoing' | 'resolved'
  summary: string
  startedAt: string
  resolvedAt: string | null
}

export interface ActivityItem {
  id: number | string
  type: 'check' | 'incident' | 'notification' | 'system'
  title: string
  description: string
  occurredAt: string
}

export interface DashboardOverviewData {
  range: TimeRange
  summary: DashboardSummary
  uptimeHistory: UptimeDataPoint[]
  responseTimeHistory: ResponseTimeDataPoint[]
  monitors: MonitorSummary[]
  recentIncidents: IncidentSummary[]
  recentActivity: ActivityItem[]
}

export type MonitoringEndpointStatus = 'connected' | 'unavailable'

export interface DashboardOverviewResult {
  endpointStatus: MonitoringEndpointStatus
  data: DashboardOverviewData
}
