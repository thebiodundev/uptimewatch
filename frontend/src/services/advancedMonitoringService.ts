import { apiClient } from '../lib'
import type {
  AdvancedAlertPolicies,
  AdvancedMonitoringOverviewResponse,
  ContentCheckHistoryRecord,
  ContentMonitorPayload,
  ContentMonitorRecord,
  DnsChangeHistoryRecord,
  DnsMonitorPayload,
  DnsMonitorRecord,
  DomainCheckHistoryRecord,
  DomainMonitorPayload,
  DomainMonitorRecord,
  PaginatedListResponse,
  PerformanceIntelligenceData,
  SslCheckHistoryRecord,
  SslMonitorPayload,
  SslMonitorRecord,
} from '../types/advancedMonitoring'

export async function fetchAdvancedOverview(): Promise<AdvancedMonitoringOverviewResponse> {
  const { data } = await apiClient.get<AdvancedMonitoringOverviewResponse>(
    '/advanced-monitoring/overview',
  )
  return data
}

export async function updateAdvancedAlertPolicies(
  payload: AdvancedAlertPolicies,
): Promise<{ message: string; data: AdvancedAlertPolicies }> {
  const { data } = await apiClient.put<{ message: string; data: AdvancedAlertPolicies }>(
    '/advanced-monitoring/alert-policies',
    payload,
  )
  return data
}

// SSL Monitors
export async function fetchSslMonitors(params?: {
  page?: number
  search?: string
  status?: string
}): Promise<PaginatedListResponse<SslMonitorRecord>> {
  const { data } = await apiClient.get<PaginatedListResponse<SslMonitorRecord>>(
    '/advanced-monitoring/ssl',
    { params },
  )
  return data
}

export async function createSslMonitor(
  payload: SslMonitorPayload,
): Promise<{ message: string; data: SslMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: SslMonitorRecord }>(
    '/advanced-monitoring/ssl',
    payload,
  )
  return data
}

export async function updateSslMonitor(
  id: number,
  payload: SslMonitorPayload,
): Promise<{ message: string; data: SslMonitorRecord }> {
  const { data } = await apiClient.put<{ message: string; data: SslMonitorRecord }>(
    `/advanced-monitoring/ssl/${id}`,
    payload,
  )
  return data
}

export async function deleteSslMonitor(id: number): Promise<{ message: string }> {
  const { data } = await apiClient.delete<{ message: string }>(
    `/advanced-monitoring/ssl/${id}`,
  )
  return data
}

export async function checkSslMonitorNow(
  id: number,
): Promise<{ message: string; data: SslMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: SslMonitorRecord }>(
    `/advanced-monitoring/ssl/${id}/check-now`,
  )
  return data
}

export async function fetchSslHistory(id: number): Promise<SslCheckHistoryRecord[]> {
  const { data } = await apiClient.get<{ data: SslCheckHistoryRecord[] }>(
    `/advanced-monitoring/ssl/${id}/history`,
  )
  return data.data
}

// Domain Monitors
export async function fetchDomainMonitors(params?: {
  page?: number
  search?: string
  status?: string
}): Promise<PaginatedListResponse<DomainMonitorRecord>> {
  const { data } = await apiClient.get<PaginatedListResponse<DomainMonitorRecord>>(
    '/advanced-monitoring/domains',
    { params },
  )
  return data
}

export async function createDomainMonitor(
  payload: DomainMonitorPayload,
): Promise<{ message: string; data: DomainMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: DomainMonitorRecord }>(
    '/advanced-monitoring/domains',
    payload,
  )
  return data
}

export async function updateDomainMonitor(
  id: number,
  payload: DomainMonitorPayload,
): Promise<{ message: string; data: DomainMonitorRecord }> {
  const { data } = await apiClient.put<{ message: string; data: DomainMonitorRecord }>(
    `/advanced-monitoring/domains/${id}`,
    payload,
  )
  return data
}

export async function deleteDomainMonitor(id: number): Promise<{ message: string }> {
  const { data } = await apiClient.delete<{ message: string }>(
    `/advanced-monitoring/domains/${id}`,
  )
  return data
}

export async function refreshDomainMonitor(
  id: number,
): Promise<{ message: string; data: DomainMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: DomainMonitorRecord }>(
    `/advanced-monitoring/domains/${id}/refresh`,
  )
  return data
}

export async function fetchDomainHistory(
  id: number,
): Promise<DomainCheckHistoryRecord[]> {
  const { data } = await apiClient.get<{ data: DomainCheckHistoryRecord[] }>(
    `/advanced-monitoring/domains/${id}/history`,
  )
  return data.data
}

// DNS Monitors
export async function fetchDnsMonitors(params?: {
  page?: number
  search?: string
  status?: string
  record_type?: string
}): Promise<PaginatedListResponse<DnsMonitorRecord>> {
  const { data } = await apiClient.get<PaginatedListResponse<DnsMonitorRecord>>(
    '/advanced-monitoring/dns',
    { params },
  )
  return data
}

export async function createDnsMonitor(
  payload: DnsMonitorPayload,
): Promise<{ message: string; data: DnsMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: DnsMonitorRecord }>(
    '/advanced-monitoring/dns',
    payload,
  )
  return data
}

export async function updateDnsMonitor(
  id: number,
  payload: DnsMonitorPayload,
): Promise<{ message: string; data: DnsMonitorRecord }> {
  const { data } = await apiClient.put<{ message: string; data: DnsMonitorRecord }>(
    `/advanced-monitoring/dns/${id}`,
    payload,
  )
  return data
}

export async function deleteDnsMonitor(id: number): Promise<{ message: string }> {
  const { data } = await apiClient.delete<{ message: string }>(
    `/advanced-monitoring/dns/${id}`,
  )
  return data
}

export async function checkDnsMonitorNow(
  id: number,
): Promise<{ message: string; data: DnsMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: DnsMonitorRecord }>(
    `/advanced-monitoring/dns/${id}/check-now`,
  )
  return data
}

export async function acknowledgeDnsMonitor(
  id: number,
): Promise<{ message: string; data: DnsMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: DnsMonitorRecord }>(
    `/advanced-monitoring/dns/${id}/acknowledge`,
  )
  return data
}

export async function fetchDnsHistory(id: number): Promise<DnsChangeHistoryRecord[]> {
  const { data } = await apiClient.get<{ data: DnsChangeHistoryRecord[] }>(
    `/advanced-monitoring/dns/${id}/history`,
  )
  return data.data
}

// Performance Intelligence
export async function fetchPerformanceIntelligence(params?: {
  range?: '24h' | '7d' | '30d'
  monitor_id?: number | null
}): Promise<PerformanceIntelligenceData> {
  const { data } = await apiClient.get<{ data: PerformanceIntelligenceData }>(
    '/advanced-monitoring/performance',
    { params },
  )
  return data.data
}

export async function updateMonitorLatencyThresholds(
  monitorId: number,
  payload: { latency_threshold_ms: number; latency_consecutive_threshold: number },
): Promise<{ message: string }> {
  const { data } = await apiClient.put<{ message: string }>(
    `/advanced-monitoring/performance/monitors/${monitorId}/thresholds`,
    payload,
  )
  return data
}

// Content Monitors
export async function fetchContentMonitors(params?: {
  page?: number
  search?: string
  status?: string
  rule_type?: string
}): Promise<PaginatedListResponse<ContentMonitorRecord>> {
  const { data } = await apiClient.get<PaginatedListResponse<ContentMonitorRecord>>(
    '/advanced-monitoring/content',
    { params },
  )
  return data
}

export async function createContentMonitor(
  payload: ContentMonitorPayload,
): Promise<{ message: string; data: ContentMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: ContentMonitorRecord }>(
    '/advanced-monitoring/content',
    payload,
  )
  return data
}

export async function updateContentMonitor(
  id: number,
  payload: ContentMonitorPayload,
): Promise<{ message: string; data: ContentMonitorRecord }> {
  const { data } = await apiClient.put<{ message: string; data: ContentMonitorRecord }>(
    `/advanced-monitoring/content/${id}`,
    payload,
  )
  return data
}

export async function deleteContentMonitor(id: number): Promise<{ message: string }> {
  const { data } = await apiClient.delete<{ message: string }>(
    `/advanced-monitoring/content/${id}`,
  )
  return data
}

export async function checkContentMonitorNow(
  id: number,
): Promise<{ message: string; data: ContentMonitorRecord }> {
  const { data } = await apiClient.post<{ message: string; data: ContentMonitorRecord }>(
    `/advanced-monitoring/content/${id}/check-now`,
  )
  return data
}

export async function fetchContentHistory(
  id: number,
): Promise<ContentCheckHistoryRecord[]> {
  const { data } = await apiClient.get<{ data: ContentCheckHistoryRecord[] }>(
    `/advanced-monitoring/content/${id}/history`,
  )
  return data.data
}
