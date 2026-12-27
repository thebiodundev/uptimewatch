import type { ReportAdvancedMonitoringSummary } from './advancedMonitoring'
import type { MonitorCurrentStatus, PaginationMeta } from './monitoring'

export type ReportRangePreset =
  '24h' | '7d' | '30d' | '90d' | 'this_month' | 'last_month' | 'custom'

export type ReportGranularity = 'hourly' | 'daily' | 'monthly'

export type SlaComplianceStatus = 'achieved' | 'missed' | 'insufficient_data'

export type CsvExportType =
  'monitors' | 'uptime' | 'checks' | 'incidents' | 'response_times'

export interface ReportFilterParams {
  range: ReportRangePreset
  from?: string
  to?: string
  monitorId?: number | null
  slaTarget?: number | null
  checksPage?: number
  incidentsPage?: number
}

export interface ReportDateRangeMeta {
  preset: ReportRangePreset
  label: string
  from: string
  to: string
  from_display: string
  to_display: string
  evaluation_time: string
  previous_from: string
  previous_to: string
  timezone: string
  granularity: ReportGranularity
  elapsed_seconds: number
}

export interface ReportMeta {
  generated_at: string
  range: ReportDateRangeMeta
  scope: 'all_monitors' | 'single_monitor'
  monitor: {
    id: number
    name: string
    url: string
  } | null
}

export interface ReportSummaryMetrics {
  overall_uptime_percent: number | null
  total_checks: number
  successful_checks: number
  failed_checks: number
  total_incidents: number
  open_incidents: number
  resolved_incidents: number
  average_response_time_ms: number | null
  previous_average_response_time_ms: number | null
  response_time_delta_ms: number | null
  response_time_delta_percent: number | null
  total_downtime_seconds: number
  monitors_in_scope: number
  monitors_with_checks: number
}

export interface ReportUptimeTrendPoint {
  bucket: string
  timestamp: string
  label: string
  uptime_percent: number | null
  total_checks: number
  successful_checks: number
  failed_checks: number
}

export interface ReportResponseTimeTrendPoint {
  bucket: string
  timestamp: string
  label: string
  average_ms: number
  min_ms: number
  max_ms: number
  samples: number
}

export interface ReportTrends {
  granularity: ReportGranularity
  uptime: ReportUptimeTrendPoint[]
  response_times: ReportResponseTimeTrendPoint[]
}

export interface SlowestMonitorItem {
  monitor_id: number
  name: string
  url: string
  average_ms: number
  min_ms: number | null
  max_ms: number | null
  samples: number
}

export interface ReportResponseTimeMetrics {
  sample_count: number
  average_ms: number | null
  min_ms: number | null
  max_ms: number | null
  median_ms: number | null
  p95_ms: number | null
  p99_ms: number | null
  p95_min_samples: number
  p99_min_samples: number
  comparison: {
    previous_average_ms: number | null
    delta_ms: number | null
    delta_percent: number | null
    direction: 'improved' | 'degraded' | 'stable' | 'no_data'
  }
  slowest_monitors: SlowestMonitorItem[]
}

export interface UnreliableMonitorItem {
  monitor_id: number
  name: string
  url: string
  incident_count: number
  open_incidents: number
  total_downtime_seconds: number
  failed_checks: number
}

export interface HighestFailureMonitorItem {
  monitor_id: number
  name: string
  url: string
  failed_checks: number
  total_checks: number
  incident_count: number
}

export interface ReportIncidentAnalytics {
  total_incidents: number
  open_incidents: number
  resolved_incidents: number
  total_downtime_seconds: number
  average_downtime_seconds: number
  longest_downtime_seconds: number
  incident_frequency_per_day: number
  most_unreliable_monitors: UnreliableMonitorItem[]
  highest_failure_monitors: HighestFailureMonitorItem[]
}

export interface PerMonitorSlaItem {
  monitor_id: number
  name: string
  url: string
  is_active: boolean
  target_percent: number
  uses_custom_target: boolean
  actual_availability_percent: number | null
  duration_based_availability_percent: number | null
  availability_difference_percent: number | null
  status: SlaComplianceStatus
  allowed_downtime_seconds: number
  actual_downtime_seconds: number
  remaining_downtime_budget_seconds: number
  total_checks: number
}

export interface ReportSlaTracking {
  global_target_percent: number
  effective_target_percent: number
  presets: number[]
  min_target_percent: number
  max_target_percent: number
  actual_availability_percent: number | null
  duration_based_availability_percent: number | null
  availability_difference_percent: number | null
  status: SlaComplianceStatus
  achieved: boolean
  window_seconds: number
  allowed_downtime_seconds: number
  actual_downtime_seconds: number
  remaining_downtime_budget_seconds: number
  measurement_model: {
    availability_basis: string
    downtime_budget_basis: string
    limitations: string[]
  }
  summary_counts: {
    achieved: number
    missed: number
    insufficient_data: number
  }
  monitors: PerMonitorSlaItem[]
}

export interface ReportMonitorPerformanceRow {
  monitor_id: number
  name: string
  url: string
  is_active: boolean
  current_status: MonitorCurrentStatus
  uptime_percent: number | null
  total_checks: number
  successful_checks: number
  failed_checks: number
  average_response_time_ms: number | null
  min_response_time_ms: number | null
  max_response_time_ms: number | null
  incident_count: number
  open_incidents: number
  total_downtime_seconds: number
  sla_target_percent: number
  sla_status: SlaComplianceStatus
  last_checked_at: string | null
}

export interface ReportHeartbeatMonitorRow {
  id: number
  name: string
  is_active: boolean
  current_status: string
  expected_interval_minutes: number
  grace_period_minutes: number
  events_received: number
  incident_count: number
  downtime_seconds: number
  availability_percent: number | null
  last_heartbeat_at: string | null
}

export interface ReportHeartbeatsAnalytics {
  total_monitors: number
  active_monitors: number
  healthy_monitors: number
  down_monitors: number
  paused_monitors: number
  events_received: number
  total_incidents: number
  open_incidents: number
  resolved_incidents: number
  total_downtime_seconds: number
  availability_percent: number | null
  monitors: ReportHeartbeatMonitorRow[]
}

export interface ReportOverviewData {
  meta: ReportMeta
  summary: ReportSummaryMetrics
  uptime: {
    overall_uptime_percent: number | null
    total_checks: number
    successful_checks: number
    failed_checks: number
    has_data: boolean
    monitor_ranking: ReportMonitorPerformanceRow[]
  }
  response_times: ReportResponseTimeMetrics
  incidents: ReportIncidentAnalytics
  sla: ReportSlaTracking
  trends: ReportTrends
  monitors: ReportMonitorPerformanceRow[]
  heartbeats?: ReportHeartbeatsAnalytics | null
  advanced_monitoring?: ReportAdvancedMonitoringSummary | null
}

export interface ReportOverviewResponse {
  data: ReportOverviewData
}

export interface ReportIncidentRow {
  id: number
  monitor_id: number
  monitor_name: string
  monitor_url: string | null
  title: string
  description: string | null
  status: 'open' | 'resolved'
  is_ongoing: boolean
  started_at: string
  resolved_at: string | null
  duration_seconds: number
  window_downtime_seconds: number
}

export interface ReportCheckRow {
  id: number
  status: 'up' | 'down'
  http_status_code: number | null
  response_time_ms: number | null
  error_message: string | null
  checked_at: string
}

export interface MonitorReportDetailData {
  meta: ReportMeta
  monitor: {
    id: number
    name: string
    url: string
    description: string | null
    is_active: boolean
    current_status: MonitorCurrentStatus
    check_interval: number
    timeout: number
    expected_status_codes: string[]
    sla_target_percent: number | null
    last_checked_at: string | null
    last_response_time_ms: number | null
    last_http_status: number | null
  }
  summary: ReportSummaryMetrics
  response_times: ReportResponseTimeMetrics
  incidents_summary: ReportIncidentAnalytics
  sla: ReportSlaTracking
  trends: ReportTrends
  recent_checks: {
    data: ReportCheckRow[]
    meta: PaginationMeta
  }
  incident_history: {
    data: ReportIncidentRow[]
    meta: PaginationMeta
  }
}

export interface MonitorReportDetailResponse {
  data: MonitorReportDetailData
}

export interface UpdateGlobalSlaResponse {
  message: string
  data: {
    global_sla_target_percent: number
  }
}

export interface ExportDownloadResult {
  filename: string
  size: number
}
