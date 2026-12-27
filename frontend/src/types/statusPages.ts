import type { PaginationMeta } from './monitoring'

export type PublicOverallStatusKey =
  | 'operational'
  | 'degraded_performance'
  | 'partial_outage'
  | 'major_outage'
  | 'maintenance'
  | 'paused'
  | 'no_data'

export type MaintenanceStatus = 'scheduled' | 'in_progress' | 'completed' | 'cancelled'

export type IncidentUpdateStatus =
  'investigating' | 'identified' | 'monitoring' | 'resolved' | 'update'

export interface OverallStatusSummary {
  status: PublicOverallStatusKey
  label: string
  summary: string
}

export interface StatusPageServiceMonitorInfo {
  id: number
  name: string
  url: string
  is_active: boolean
  current_status: string
  last_response_time_ms: number | null
  last_checked_at: string | null
}

export interface StatusPageServiceHeartbeatInfo {
  id: number
  public_id: string
  name: string
  is_active: boolean
  current_status: string
  expected_interval_minutes: number
  last_heartbeat_at: string | null
}

export interface AdminStatusPageService {
  id: number
  status_page_id: number
  status_page_group_id: number
  monitor_id: number | null
  heartbeat_monitor_id?: number | null
  service_type?: 'website' | 'heartbeat'
  display_name: string | null
  public_name: string
  description: string | null
  display_order: number
  is_visible: boolean
  monitor: StatusPageServiceMonitorInfo | null
  heartbeat_monitor?: StatusPageServiceHeartbeatInfo | null
}

export interface AdminStatusPageGroup {
  id: number
  status_page_id: number
  name: string
  description: string | null
  display_order: number
  is_visible: boolean
  services: AdminStatusPageService[]
}

export interface AdminStatusPage {
  id: number
  name: string
  slug: string
  public_path: string
  description: string | null
  organization_name: string | null
  logo_url: string | null
  has_logo: boolean
  brand_primary_color: string
  brand_accent_color: string
  seo_title: string | null
  seo_description: string | null
  is_published: boolean
  is_public: boolean
  services_count?: number
  overall?: OverallStatusSummary
  groups?: AdminStatusPageGroup[]
  created_at: string | null
  updated_at: string | null
}

export interface StatusPagePayload {
  name: string
  slug: string
  description?: string | null
  organization_name?: string | null
  brand_primary_color?: string
  brand_accent_color?: string
  seo_title?: string | null
  seo_description?: string | null
  is_published?: boolean
  is_public?: boolean
}

export interface StatusPageListResponse {
  data: AdminStatusPage[]
  meta: PaginationMeta
}

export interface StatusPageDetailResponse {
  message?: string
  data: AdminStatusPage
}

export interface AdminMaintenanceWindow {
  id: number
  status_page_id: number
  title: string
  description: string | null
  scheduled_start_at: string
  scheduled_end_at: string
  scheduled_start_local: string
  scheduled_end_local: string
  scheduled_start_display: string
  scheduled_end_display: string
  timezone: string
  status: MaintenanceStatus
  effective_status: MaintenanceStatus
  is_public: boolean
  service_ids: number[]
  services: Array<{ id: number; name: string }>
  created_at: string | null
  updated_at: string | null
}

export interface MaintenancePayload {
  title: string
  description?: string | null
  scheduled_start_at: string
  scheduled_end_at: string
  timezone: string
  status?: MaintenanceStatus
  is_public?: boolean
  service_ids?: number[]
}

export interface PublicStatusServiceItem {
  id: number
  service_type?: 'website' | 'heartbeat'
  name: string
  description: string | null
  status: PublicOverallStatusKey
  status_label: string
  last_checked_at: string | null
}

export interface PublicStatusGroupItem {
  id: number
  name: string
  description: string | null
  services: PublicStatusServiceItem[]
}

export interface PublicIncidentUpdateItem {
  id: number
  status: IncidentUpdateStatus
  message: string
  created_at: string | null
}

export interface PublicIncidentItem {
  id: number
  service_name: string
  title: string
  description: string | null
  resolution_message: string | null
  status: 'open' | 'resolved'
  started_at: string
  resolved_at: string | null
  duration_seconds: number
  updates: PublicIncidentUpdateItem[]
}

export interface PublicMaintenanceItem {
  id: number
  title: string
  description: string | null
  status: MaintenanceStatus
  timezone: string
  scheduled_start_at: string
  scheduled_end_at: string
  scheduled_start_display: string
  scheduled_end_display: string
  affected_services: Array<{ id: number; name: string }>
}

export interface PublicStatusPageData {
  page: {
    name: string
    slug: string
    description: string | null
    organization_name: string | null
    logo_url: string | null
    brand_primary_color: string
    brand_accent_color: string
    seo_title: string | null
    seo_description: string | null
    is_preview: boolean
    is_published: boolean
  }
  overall: OverallStatusSummary
  service_groups: PublicStatusGroupItem[]
  advanced_services?: Array<{
    id: string
    category: 'ssl' | 'domain' | 'dns' | 'content'
    name: string
    status: string
    status_label: string
    last_checked_at: string | null
  }>
  active_incidents: PublicIncidentItem[]
  active_maintenance: PublicMaintenanceItem[]
  upcoming_maintenance: PublicMaintenanceItem[]
  degraded_threshold_ms: number
  last_updated_at: string
  refreshed_at: string
}

export interface PublicHistoryDay {
  date: string
  uptime_percent: number | null
  total_checks: number
  successful_checks: number
  failed_checks: number
  status: 'operational' | 'degraded' | 'outage' | 'no_data'
}

export interface PublicServiceHistory {
  service_id: number
  name: string
  uptime_percent: number | null
  total_checks: number
  successful_checks: number
  days: PublicHistoryDay[]
}

export interface PublicStatusHistoryData {
  days: 7 | 30
  calculation_basis: string
  calculation_label: string
  overall_uptime_percent: number | null
  total_checks: number
  successful_checks: number
  daily: PublicHistoryDay[]
  services: PublicServiceHistory[]
}

export interface PublicIncidentsResponse {
  data: PublicIncidentItem[]
  meta: PaginationMeta
}

export interface PublicMaintenanceData {
  in_progress: PublicMaintenanceItem[]
  upcoming: PublicMaintenanceItem[]
  completed: PublicMaintenanceItem[]
}

export interface StatusPagePreviewData {
  status: PublicStatusPageData
  history: PublicStatusHistoryData
  incidents: PublicIncidentsResponse
  maintenance: PublicMaintenanceData
}
