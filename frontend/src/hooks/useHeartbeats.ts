import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  createHeartbeat,
  deleteHeartbeat,
  fetchHeartbeat,
  fetchHeartbeatEvents,
  fetchHeartbeatIncidents,
  fetchHeartbeats,
  pauseHeartbeat,
  regenerateHeartbeatToken,
  resumeHeartbeat,
  updateHeartbeat,
} from '../services'
import type { HeartbeatListParams, HeartbeatPayload } from '../types'
import { monitoringRootQueryKey } from './useMonitors'
import { reportsRootQueryKey } from './useReports'
import { statusPagesRootQueryKey } from './useStatusPages'

export const heartbeatsRootQueryKey = ['heartbeats'] as const

export function useHeartbeats(params: HeartbeatListParams = {}) {
  return useQuery({
    queryKey: ['heartbeats', 'list', params],
    queryFn: ({ signal }) => fetchHeartbeats(params, signal),
    staleTime: 15_000,
    refetchInterval: 30_000,
  })
}

export function useHeartbeat(id: number | null) {
  return useQuery({
    queryKey: ['heartbeats', 'detail', id],
    queryFn: ({ signal }) => fetchHeartbeat(id!, signal),
    enabled: id !== null && id > 0,
    refetchInterval: 30_000,
  })
}

export function useHeartbeatEvents(id: number | null, page = 1) {
  return useQuery({
    queryKey: ['heartbeats', 'events', id, page],
    queryFn: ({ signal }) => fetchHeartbeatEvents(id!, page, 20, signal),
    enabled: id !== null && id > 0,
    refetchInterval: 30_000,
  })
}

export function useHeartbeatIncidents(id: number | null, page = 1) {
  return useQuery({
    queryKey: ['heartbeats', 'incidents', id, page],
    queryFn: ({ signal }) => fetchHeartbeatIncidents(id!, page, 15, signal),
    enabled: id !== null && id > 0,
    refetchInterval: 30_000,
  })
}

export function useHeartbeatMutations() {
  const queryClient = useQueryClient()

  const invalidateAll = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: heartbeatsRootQueryKey }),
      queryClient.invalidateQueries({ queryKey: monitoringRootQueryKey }),
      queryClient.invalidateQueries({ queryKey: reportsRootQueryKey }),
      queryClient.invalidateQueries({ queryKey: statusPagesRootQueryKey }),
    ])
  }

  return {
    createHeartbeat: useMutation({
      mutationFn: (payload: HeartbeatPayload) => createHeartbeat(payload),
      onSuccess: invalidateAll,
    }),
    updateHeartbeat: useMutation({
      mutationFn: ({ id, payload }: { id: number; payload: HeartbeatPayload }) =>
        updateHeartbeat(id, payload),
      onSuccess: invalidateAll,
    }),
    pauseHeartbeat: useMutation({
      mutationFn: (id: number) => pauseHeartbeat(id),
      onSuccess: invalidateAll,
    }),
    resumeHeartbeat: useMutation({
      mutationFn: (id: number) => resumeHeartbeat(id),
      onSuccess: invalidateAll,
    }),
    regenerateToken: useMutation({
      mutationFn: (id: number) => regenerateHeartbeatToken(id),
      onSuccess: invalidateAll,
    }),
    deleteHeartbeat: useMutation({
      mutationFn: (id: number) => deleteHeartbeat(id),
      onSuccess: invalidateAll,
    }),
  }
}
