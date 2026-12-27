import type { PaginationMeta } from './monitoring'

export type SslStatus =
  'pending' | 'valid' | 'expiring_soon' | 'expired' | 'invalid' | 'error'

export type DomainStatus =
  'pending' | 'active' | 'expiring_soon' | 'expired' | 'unknown' | 'error'

export type DnsRecordType = 'A' | 'AAAA' | 'CNAME' | 'MX' | 'NS' | 'TXT' | 'CAA'

export type DnsStatus = 'pending' | 'matched' | 'changed' | 'missing' | 'error'

export type ContentRuleType =
  'keyword_present' | 'keyword_absent' | 'page_title' | 'text_fragment' | 'content_change'

export type ContentStatus = 'pending' | 'matched' | 'failed' | 'changed' | 'error'

export interface AdvancedAlertPolicies {
  adv_notify_ssl_expiry: boolean
  adv_notify_ssl_errors: boolean
  adv_notify_domain_expiry: boolean
  adv_notify_dns_changes: boolean
  adv_notify_slow_response: boolean
  adv_notify_content_failures: boolean
}

export interface AdvancedMonitoringIncidentRecord {
  id: number
  category: 'ssl' | 'domain' | 'dns' | 'performance' | 'content'
  subject_type: string
  subject_id: number
  subject_name: string
  severity: 'warning' | 'critical'
  title: string
  description: string | null
  status: 'open' | 'resolved'
  suppressed_by_maintenance: boolean
  started_at: string | null
  resolved_at: string | null
}

export interface AdvancedMonitoringOverviewResponse {
  summary: {
    ssl_total: number
    ssl_valid: number
    ssl_expiring_soon: number
    ssl_expired: number
    ssl_errors: number
    domain_total: number
    domain_active: number
    domain_expiring_soon: number
    domain_expired: number
    domain_unknown: number
    dns_total: number
    dns_matched: number
    dns_changes_detected: number
    slow_websites: number
    content_total: number
    content_matched: number
    content_failures: number
    open_incidents: number
  }
  alert_policies: AdvancedAlertPolicies
  recent_incidents: AdvancedMonitoringIncidentRecord[]
}

export interface SslMonitorRecord {
  id: number
  monitor_id: number | null
  name: string
  hostname: string
  port: number
  check_interval_minutes: number
  alert_thresholds: number[]
  is_active: boolean
  is_public_exposed: boolean
  current_status: SslStatus
  issuer: string | null
  subject: string | null
  san_list: string[]
  valid_from_at: string | null
  expires_at: string | null
  days_remaining: number | null
  last_checked_at: string | null
  next_check_at: string | null
  last_error: string | null
  created_at: string | null
}

export interface SslCheckHistoryRecord {
  id: number
  status: SslStatus
  issuer: string | null
  subject: string | null
  expires_at: string | null
  days_remaining: number | null
  error_message: string | null
  checked_at: string | null
}

export interface SslMonitorPayload {
  name: string
  hostname: string
  port?: number
  monitor_id?: number | null
  check_interval_minutes?: number
  alert_thresholds?: number[]
  is_active?: boolean
  is_public_exposed?: boolean
  run_initial_check?: boolean
}

export interface DomainMonitorRecord {
  id: number
  name: string
  domain: string
  check_interval_minutes: number
  alert_thresholds: number[]
  is_active: boolean
  is_public_exposed: boolean
  current_status: DomainStatus
  registrar: string | null
  domain_status: string[]
  rdap_expires_at: string | null
  manual_expires_at: string | null
  effective_expires_at: string | null
  days_remaining: number | null
  expiry_source: 'rdap' | 'manual' | 'unknown'
  last_checked_at: string | null
  next_check_at: string | null
  last_error: string | null
  created_at: string | null
}

export interface DomainCheckHistoryRecord {
  id: number
  status: DomainStatus
  registrar: string | null
  expires_at: string | null
  expiry_source: 'rdap' | 'manual' | 'unknown'
  days_remaining: number | null
  error_message: string | null
  checked_at: string | null
}

export interface DomainMonitorPayload {
  name: string
  domain: string
  check_interval_minutes?: number
  alert_thresholds?: number[]
  manual_expires_at?: string | null
  is_active?: boolean
  is_public_exposed?: boolean
  run_initial_check?: boolean
}

export interface DnsMonitorRecord {
  id: number
  name: string
  domain: string
  record_type: DnsRecordType
  expected_values: string[]
  actual_values: string[]
  check_interval_minutes: number
  is_active: boolean
  is_public_exposed: boolean
  current_status: DnsStatus
  has_unacknowledged_change: boolean
  last_changed_at: string | null
  last_checked_at: string | null
  next_check_at: string | null
  last_error: string | null
  created_at: string | null
}

export interface DnsChangeHistoryRecord {
  id: number
  status: DnsStatus
  expected_values: string[]
  actual_values: string[]
  added_values: string[]
  removed_values: string[]
  diff_summary: string | null
  error_message: string | null
  checked_at: string | null
}

export interface DnsMonitorPayload {
  name: string
  domain: string
  record_type: DnsRecordType
  expected_values: string[]
  check_interval_minutes?: number
  is_active?: boolean
  is_public_exposed?: boolean
  run_initial_check?: boolean
}

export interface ContentMonitorRecord {
  id: number
  monitor_id: number | null
  name: string
  url: string
  rule_type: ContentRuleType
  expected_value: string | null
  max_response_bytes: number
  check_interval_minutes: number
  timeout_seconds: number
  is_active: boolean
  is_public_exposed: boolean
  current_status: ContentStatus
  last_content_hash: string | null
  last_page_title: string | null
  last_http_status: number | null
  last_response_time_ms: number | null
  consecutive_failures: number
  last_checked_at: string | null
  next_check_at: string | null
  last_error: string | null
  created_at: string | null
}

export interface ContentCheckHistoryRecord {
  id: number
  status: ContentStatus
  http_status_code: number | null
  response_time_ms: number | null
  bytes_read: number | null
  content_hash: string | null
  page_title: string | null
  matched: boolean
  summary: string | null
  error_message: string | null
  checked_at: string | null
}

export interface ContentMonitorPayload {
  name: string
  url: string
  monitor_id?: number | null
  rule_type: ContentRuleType
  expected_value?: string | null
  max_response_bytes?: number
  check_interval_minutes?: number
  timeout_seconds?: number
  is_active?: boolean
  is_public_exposed?: boolean
  run_initial_check?: boolean
}

export interface PerformanceSeriesPoint {
  timestamp: string
  label: string
  avg_ms: number | null
  p50_ms: number | null
  p95_ms: number | null
  p99_ms: number | null
  min_ms: number | null
  max_ms: number | null
  samples: number
}

export interface PerformanceMonitorRow {
  monitor_id: number
  name: string
  url: string
  is_active: boolean
  current_status: string
  latency_threshold_ms: number
  latency_consecutive_threshold: number
  consecutive_slow_checks: number
  is_performance_degraded: boolean
  is_slow: boolean
  has_spike: boolean
  last_response_time_ms: number | null
  samples: number
  avg_ms: number | null
  min_ms: number | null
  max_ms: number | null
  p50_ms: number | null
  p95_ms: number | null
  p99_ms: number | null
  previous_avg_ms: number | null
  delta_percent: number | null
}

export interface PerformanceIntelligenceData {
  range: '24h' | '7d' | '30d'
  from: string
  to: string
  summary: {
    samples: number
    avg_ms: number | null
    min_ms: number | null
    max_ms: number | null
    p50_ms: number | null
    p95_ms: number | null
    p99_ms: number | null
    previous_avg_ms: number | null
    delta_ms: number | null
    delta_percent: number | null
    slow_monitors_count: number
    spike_monitors_count: number
  }
  series: PerformanceSeriesPoint[]
  monitors: PerformanceMonitorRow[]
}

export interface DashboardAdvancedMonitoringSummary {
  sslExpiringSoon: number
  sslExpired: number
  domainsExpiringSoon: number
  dnsChangesDetected: number
  slowWebsites: number
  contentFailures: number
  recentIncidents: Array<{
    id: number
    category: string
    subjectName: string
    severity: string
    title: string
    status: string
    startedAt: string | null
  }>
}

export interface ReportAdvancedMonitoringSummary {
  ssl: {
    total: number
    valid: number
    expiring_soon: number
    expired: number
    errors: number
  }
  domains: {
    total: number
    active: number
    expiring_soon: number
    expired: number
    unknown: number
  }
  dns: { total: number; matched: number; changes_detected: number }
  content: { total: number; matched: number; failures: number }
  slow_websites: number
  incidents_in_range: number
  open_incidents: number
}

export interface PaginatedListResponse<T> {
  data: T[]
  meta: PaginationMeta
}
