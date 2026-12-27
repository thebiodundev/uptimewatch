import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  createMonitor,
  deleteMonitor,
  fetchAllChecks,
  fetchIncidentDetail,
  fetchIncidents,
  fetchMonitors,
  pauseMonitor,
  resumeMonitor,
  triggerMonitorCheckNow,
  updateMonitor,
} from '../services'
import type {
  IncidentListParams,
  MonitorCheckListParams,
  MonitorListParams,
  MonitorPayload,
} from '../types'

export const monitoringRootQueryKey = ['monitoring'] as const

export function monitorsQueryKey(params: MonitorListParams) {
  return ['monitoring', 'monitors', params] as const
}

export function checksQueryKey(params: MonitorCheckListParams) {
  return ['monitoring', 'checks', params] as const
}

export function incidentsQueryKey(params: IncidentListParams) {
  return ['monitoring', 'incidents', params] as const
}

export function incidentDetailQueryKey(id: number) {
  return ['monitoring', 'incidents', 'detail', id] as const
}

export function useMonitors(params: MonitorListParams, options?: { pollFast?: boolean }) {
  return useQuery({
    queryKey: monitorsQueryKey(params),
    queryFn: ({ signal }) => fetchMonitors(params, signal),
    retry: false,
    refetchInterval: (query) => {
      if (options?.pollFast) {
        return 3_000
      }
      const hasInProgress = query.state.data?.data.some(
        (monitor) => monitor.check_in_progress,
      )
      return hasInProgress ? 3_000 : 30_000
    },
    refetchIntervalInBackground: false,
  })
}

export function useAllChecks(params: MonitorCheckListParams) {
  return useQuery({
    queryKey: checksQueryKey(params),
    queryFn: ({ signal }) => fetchAllChecks(params, signal),
    retry: false,
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
  })
}

export function useIncidents(params: IncidentListParams) {
  return useQuery({
    queryKey: incidentsQueryKey(params),
    queryFn: ({ signal }) => fetchIncidents(params, signal),
    retry: false,
    refetchInterval: 20_000,
    refetchIntervalInBackground: false,
  })
}

export function useIncidentDetail(id: number | null) {
  return useQuery({
    queryKey: incidentDetailQueryKey(id ?? 0),
    queryFn: ({ signal }) => fetchIncidentDetail(id!, signal),
    enabled: id !== null && id > 0,
    retry: false,
  })
}

export function useCreateMonitor() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (payload: MonitorPayload) => createMonitor(payload),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: monitoringRootQueryKey })
    },
  })
}

export function useUpdateMonitor() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: MonitorPayload }) =>
      updateMonitor(id, payload),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: monitoringRootQueryKey })
    },
  })
}

export function usePauseMonitor() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: number) => pauseMonitor(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: monitoringRootQueryKey })
    },
  })
}

export function useResumeMonitor() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: number) => resumeMonitor(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: monitoringRootQueryKey })
    },
  })
}

export function useDeleteMonitor() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: number) => deleteMonitor(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: monitoringRootQueryKey })
    },
  })
}

export function useCheckMonitorNow() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: number) => triggerMonitorCheckNow(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: monitoringRootQueryKey })
    },
  })
}
