import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  acknowledgeDnsMonitor,
  checkContentMonitorNow,
  checkDnsMonitorNow,
  checkSslMonitorNow,
  createContentMonitor,
  createDnsMonitor,
  createDomainMonitor,
  createSslMonitor,
  deleteContentMonitor,
  deleteDnsMonitor,
  deleteDomainMonitor,
  deleteSslMonitor,
  fetchAdvancedOverview,
  fetchContentHistory,
  fetchContentMonitors,
  fetchDnsHistory,
  fetchDnsMonitors,
  fetchDomainHistory,
  fetchDomainMonitors,
  fetchPerformanceIntelligence,
  fetchSslHistory,
  fetchSslMonitors,
  refreshDomainMonitor,
  updateAdvancedAlertPolicies,
  updateContentMonitor,
  updateDnsMonitor,
  updateDomainMonitor,
  updateMonitorLatencyThresholds,
  updateSslMonitor,
} from '../services/advancedMonitoringService'
import type {
  AdvancedAlertPolicies,
  ContentMonitorPayload,
  DnsMonitorPayload,
  DomainMonitorPayload,
  SslMonitorPayload,
} from '../types/advancedMonitoring'

export const advancedMonitoringRootKey = ['advanced-monitoring'] as const

export function useAdvancedOverview() {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'overview'],
    queryFn: fetchAdvancedOverview,
  })
}

export function useSslMonitors(params?: {
  page?: number
  search?: string
  status?: string
}) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'ssl', params],
    queryFn: () => fetchSslMonitors(params),
  })
}

export function useSslHistory(id: number | null) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'ssl-history', id],
    queryFn: () => fetchSslHistory(id as number),
    enabled: id !== null,
  })
}

export function useDomainMonitors(params?: {
  page?: number
  search?: string
  status?: string
}) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'domains', params],
    queryFn: () => fetchDomainMonitors(params),
  })
}

export function useDomainHistory(id: number | null) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'domain-history', id],
    queryFn: () => fetchDomainHistory(id as number),
    enabled: id !== null,
  })
}

export function useDnsMonitors(params?: {
  page?: number
  search?: string
  status?: string
  record_type?: string
}) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'dns', params],
    queryFn: () => fetchDnsMonitors(params),
  })
}

export function useDnsHistory(id: number | null) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'dns-history', id],
    queryFn: () => fetchDnsHistory(id as number),
    enabled: id !== null,
  })
}

export function usePerformanceIntelligence(params?: {
  range?: '24h' | '7d' | '30d'
  monitor_id?: number | null
}) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'performance', params],
    queryFn: () => fetchPerformanceIntelligence(params),
  })
}

export function useContentMonitors(params?: {
  page?: number
  search?: string
  status?: string
  rule_type?: string
}) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'content', params],
    queryFn: () => fetchContentMonitors(params),
  })
}

export function useContentHistory(id: number | null) {
  return useQuery({
    queryKey: [...advancedMonitoringRootKey, 'content-history', id],
    queryFn: () => fetchContentHistory(id as number),
    enabled: id !== null,
  })
}

export function useAdvancedMonitoringMutations() {
  const qc = useQueryClient()
  const invalidateAll = () => {
    void qc.invalidateQueries({ queryKey: advancedMonitoringRootKey })
    void qc.invalidateQueries({ queryKey: ['dashboard-overview'] })
  }

  return {
    updateAlertPolicies: useMutation({
      mutationFn: (payload: AdvancedAlertPolicies) =>
        updateAdvancedAlertPolicies(payload),
      onSuccess: invalidateAll,
    }),
    createSsl: useMutation({
      mutationFn: (payload: SslMonitorPayload) => createSslMonitor(payload),
      onSuccess: invalidateAll,
    }),
    updateSsl: useMutation({
      mutationFn: ({ id, payload }: { id: number; payload: SslMonitorPayload }) =>
        updateSslMonitor(id, payload),
      onSuccess: invalidateAll,
    }),
    deleteSsl: useMutation({
      mutationFn: (id: number) => deleteSslMonitor(id),
      onSuccess: invalidateAll,
    }),
    checkSslNow: useMutation({
      mutationFn: (id: number) => checkSslMonitorNow(id),
      onSuccess: invalidateAll,
    }),
    createDomain: useMutation({
      mutationFn: (payload: DomainMonitorPayload) => createDomainMonitor(payload),
      onSuccess: invalidateAll,
    }),
    updateDomain: useMutation({
      mutationFn: ({ id, payload }: { id: number; payload: DomainMonitorPayload }) =>
        updateDomainMonitor(id, payload),
      onSuccess: invalidateAll,
    }),
    deleteDomain: useMutation({
      mutationFn: (id: number) => deleteDomainMonitor(id),
      onSuccess: invalidateAll,
    }),
    refreshDomain: useMutation({
      mutationFn: (id: number) => refreshDomainMonitor(id),
      onSuccess: invalidateAll,
    }),
    createDns: useMutation({
      mutationFn: (payload: DnsMonitorPayload) => createDnsMonitor(payload),
      onSuccess: invalidateAll,
    }),
    updateDns: useMutation({
      mutationFn: ({ id, payload }: { id: number; payload: DnsMonitorPayload }) =>
        updateDnsMonitor(id, payload),
      onSuccess: invalidateAll,
    }),
    deleteDns: useMutation({
      mutationFn: (id: number) => deleteDnsMonitor(id),
      onSuccess: invalidateAll,
    }),
    checkDnsNow: useMutation({
      mutationFn: (id: number) => checkDnsMonitorNow(id),
      onSuccess: invalidateAll,
    }),
    acknowledgeDns: useMutation({
      mutationFn: (id: number) => acknowledgeDnsMonitor(id),
      onSuccess: invalidateAll,
    }),
    updateLatencyThresholds: useMutation({
      mutationFn: ({
        monitorId,
        latency_threshold_ms,
        latency_consecutive_threshold,
      }: {
        monitorId: number
        latency_threshold_ms: number
        latency_consecutive_threshold: number
      }) =>
        updateMonitorLatencyThresholds(monitorId, {
          latency_threshold_ms,
          latency_consecutive_threshold,
        }),
      onSuccess: invalidateAll,
    }),
    createContent: useMutation({
      mutationFn: (payload: ContentMonitorPayload) => createContentMonitor(payload),
      onSuccess: invalidateAll,
    }),
    updateContent: useMutation({
      mutationFn: ({ id, payload }: { id: number; payload: ContentMonitorPayload }) =>
        updateContentMonitor(id, payload),
      onSuccess: invalidateAll,
    }),
    deleteContent: useMutation({
      mutationFn: (id: number) => deleteContentMonitor(id),
      onSuccess: invalidateAll,
    }),
    checkContentNow: useMutation({
      mutationFn: (id: number) => checkContentMonitorNow(id),
      onSuccess: invalidateAll,
    }),
  }
}
