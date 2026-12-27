import type { IncidentRecord, PaginationMeta } from './monitoring'

export type HeartbeatCurrentStatus = 'pending' | 'up' | 'down'

export type HeartbeatDisplayStatus = 'healthy' | 'down' | 'pending' | 'paused'

export type HeartbeatFilterStatus = 'all' | 'healthy' | 'down' | 'pending' | 'paused'

export interface HeartbeatOpenIncident {
  id: number
  title: string
  started_at: string
  duration_seconds: number
}

export interface HeartbeatMonitor {
  id: number
  public_id: string
  name: string
  description: string | null
  token_prefix: string
  expected_interval_minutes: number
  grace_period_minutes: number
  is_active: boolean
  current_status: HeartbeatCurrentStatus
  display_status: HeartbeatDisplayStatus
  last_heartbeat_at: string | null
  next_expected_at: string | null
  deadline_at: string | null
  last_incident_at: string | null
  events_count?: number
  incidents_count?: number
  open_incident?: HeartbeatOpenIncident | null
  created_at: string | null
  updated_at: string | null
}

export interface HeartbeatSetupSecret {
  token: string
  endpoint_path: string
  endpoint_url: string
}

export interface HeartbeatSummary {
  total: number
  healthy: number
  down: number
  pending: number
  paused: number
}

export interface HeartbeatListParams {
  page?: number
  perPage?: number
  search?: string
  status?: HeartbeatFilterStatus
}

export interface HeartbeatListResponse {
  data: HeartbeatMonitor[]
  meta: PaginationMeta
  summary: HeartbeatSummary
}

export interface HeartbeatPayload {
  name: string
  description: string | null
  expected_interval_minutes: number
  grace_period_minutes: number
}

export interface HeartbeatDetailResponse {
  data: HeartbeatMonitor
}

export interface HeartbeatMutationResponse {
  message: string
  data: HeartbeatMonitor
}

export interface HeartbeatSetupResponse {
  message: string
  data: HeartbeatMonitor
  setup: HeartbeatSetupSecret
}

export interface HeartbeatEvent {
  id: number
  heartbeat_monitor_id: number
  received_at: string
  user_agent: string | null
  metadata: Record<string, string> | null
  created_at: string | null
}

export interface HeartbeatEventsResponse {
  data: HeartbeatEvent[]
  meta: PaginationMeta
}

export interface HeartbeatIncidentsResponse {
  data: IncidentRecord[]
  meta: PaginationMeta
}
