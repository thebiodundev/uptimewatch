export type TimeRange = '24h' | '7d' | '30d' | '90d'

export type MonitorHealthStatus = 'operational' | 'down' | 'paused' | 'pending'

export type MonitorFilterStatus = 'all' | 'active' | 'paused'

export interface Monitor {
  id: number
  name: string
  url: string
  description: string | null
  check_interval: number
  timeout: number
  expected_status_codes: string[]
  is_active: boolean
  created_at: string | null
  updated_at: string | null
}

export interface MonitorPayload {
  name: string
  url: string
  description: string | null
  check_interval: number
  timeout: number
  expected_status_codes: string[]
}

export interface MonitorListParams {
  page?: number
  perPage?: number
  search?: string
  status?: MonitorFilterStatus
}

export interface MonitorListMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
  total_monitors: number
  active_monitors: number
  paused_monitors: number
}

export interface MonitorListResponse {
  data: Monitor[]
  meta: MonitorListMeta
}

export interface MonitorMutationResponse {
  message: string
  data: Monitor
}

export interface MonitorDeleteResponse {
  message: string
}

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
