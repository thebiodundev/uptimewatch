import type { DashboardAdvancedMonitoringSummary } from './advancedMonitoring'
import type { HeartbeatSummary } from './heartbeats'
import type { DashboardNotificationsSummary } from './notifications'

export type TimeRange = '24h' | '7d' | '30d' | '90d'

export type MonitorHealthStatus = 'operational' | 'down' | 'paused' | 'pending'

export type MonitorCurrentStatus = 'unknown' | 'up' | 'down'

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
  sla_target_percent?: number | null
  current_status?: MonitorCurrentStatus
  last_checked_at?: string | null
  next_check_at?: string | null
  consecutive_failures?: number
  last_response_time_ms?: number | null
  last_http_status?: number | null
  last_error?: string | null
  check_in_progress?: boolean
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
  sla_target_percent?: number | null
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

export interface CheckNowResponse {
  message: string
  status: 'queued'
  monitor_id: number
  queued_at: string
}

export interface MonitorCheckRecord {
  id: number
  monitor_id: number
  monitor?: {
    id: number
    name: string
    url: string
  } | null
  status: 'up' | 'down'
  http_status_code: number | null
  response_time_ms: number | null
  error_message: string | null
  checked_at: string
  created_at: string | null
}

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

export interface MonitorCheckListResponse {
  data: MonitorCheckRecord[]
  meta: PaginationMeta
}

export interface MonitorCheckListParams {
  page?: number
  perPage?: number
  monitorId?: number | null
  status?: 'all' | 'up' | 'down'
  range?: TimeRange
}

export interface IncidentRecord {
  id: number
  source_type?: 'website' | 'heartbeat'
  monitor_id: number | null
  heartbeat_monitor_id?: number | null
  monitor?: {
    id: number
    name: string
    url: string
    current_status?: MonitorCurrentStatus
    is_active?: boolean
  } | null
  heartbeat_monitor?: {
    id: number
    public_id: string
    name: string
    current_status?: string
    is_active?: boolean
    expected_interval_minutes?: number
    grace_period_minutes?: number
  } | null
  title: string
  description: string | null
  status: 'open' | 'resolved'
  is_public?: boolean
  public_title?: string | null
  public_description?: string | null
  public_resolution_message?: string | null
  updates?: Array<{
    id: number
    status: string
    message: string
    is_public: boolean
    created_at: string | null
  }>
  started_at: string
  resolved_at: string | null
  duration_seconds: number
  created_at: string | null
  updated_at: string | null
}

export interface IncidentListMeta extends PaginationMeta {
  open_incidents: number
  resolved_incidents: number
}

export interface IncidentListResponse {
  data: IncidentRecord[]
  meta: IncidentListMeta
}

export interface IncidentDetailResponse {
  data: IncidentRecord
  checks: MonitorCheckRecord[]
}

export interface IncidentListParams {
  page?: number
  perPage?: number
  monitorId?: number | null
  status?: 'all' | 'open' | 'resolved'
  range?: TimeRange
}

export interface DashboardSummary {
  totalMonitors: number
  activeMonitors?: number
  pausedMonitors?: number
  operational: number
  down: number
  unknown?: number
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
  isActive?: boolean
  status: MonitorHealthStatus
  responseTimeMs: number | null
  lastCheckedAt: string | null
  lastHttpStatus?: number | null
  uptimePercent: number | null
  checkInProgress?: boolean
}

export interface IncidentSummary {
  id: number | string
  sourceType?: 'website' | 'heartbeat'
  monitorId?: number | null
  heartbeatMonitorId?: number | null
  monitorName: string
  status: 'ongoing' | 'resolved'
  summary: string
  startedAt: string
  resolvedAt: string | null
  durationSeconds?: number
}

export interface ActivityItem {
  id: number | string
  type: 'check' | 'incident' | 'notification' | 'heartbeat' | 'system'
  title: string
  description: string
  occurredAt: string
}

export interface DashboardOverviewData {
  range: TimeRange
  summary: DashboardSummary
  heartbeats?: HeartbeatSummary
  advancedMonitoring?: DashboardAdvancedMonitoringSummary
  notifications?: DashboardNotificationsSummary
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
