import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  createMonitor,
  deleteMonitor,
  fetchMonitors,
  pauseMonitor,
  resumeMonitor,
  updateMonitor,
} from '../services'
import type { MonitorListParams, MonitorPayload } from '../types'

export const monitoringRootQueryKey = ['monitoring'] as const

export function monitorsQueryKey(params: MonitorListParams) {
  return ['monitoring', 'monitors', params] as const
}

export function useMonitors(params: MonitorListParams) {
  return useQuery({
    queryKey: monitorsQueryKey(params),
    queryFn: ({ signal }) => fetchMonitors(params, signal),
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
