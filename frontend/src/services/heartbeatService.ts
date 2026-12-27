import { apiClient } from '../lib'
import type {
  HeartbeatDetailResponse,
  HeartbeatEventsResponse,
  HeartbeatIncidentsResponse,
  HeartbeatListParams,
  HeartbeatListResponse,
  HeartbeatMutationResponse,
  HeartbeatPayload,
  HeartbeatSetupResponse,
} from '../types'

export async function fetchHeartbeats(
  params: HeartbeatListParams = {},
  signal?: AbortSignal,
): Promise<HeartbeatListResponse> {
  const response = await apiClient.get<HeartbeatListResponse>('/heartbeats', {
    params: {
      page: params.page ?? 1,
      per_page: params.perPage ?? 15,
      ...(params.search?.trim() ? { search: params.search.trim() } : {}),
      ...(params.status && params.status !== 'all' ? { status: params.status } : {}),
    },
    signal,
  })
  return response.data
}

export async function fetchHeartbeat(
  id: number,
  signal?: AbortSignal,
): Promise<HeartbeatDetailResponse> {
  const response = await apiClient.get<HeartbeatDetailResponse>(`/heartbeats/${id}`, {
    signal,
  })
  return response.data
}

export async function createHeartbeat(
  payload: HeartbeatPayload,
): Promise<HeartbeatSetupResponse> {
  const response = await apiClient.post<HeartbeatSetupResponse>('/heartbeats', payload)
  return response.data
}

export async function updateHeartbeat(
  id: number,
  payload: HeartbeatPayload,
): Promise<HeartbeatMutationResponse> {
  const response = await apiClient.put<HeartbeatMutationResponse>(
    `/heartbeats/${id}`,
    payload,
  )
  return response.data
}

export async function pauseHeartbeat(id: number): Promise<HeartbeatMutationResponse> {
  const response = await apiClient.patch<HeartbeatMutationResponse>(
    `/heartbeats/${id}/pause`,
  )
  return response.data
}

export async function resumeHeartbeat(id: number): Promise<HeartbeatMutationResponse> {
  const response = await apiClient.patch<HeartbeatMutationResponse>(
    `/heartbeats/${id}/resume`,
  )
  return response.data
}

export async function regenerateHeartbeatToken(
  id: number,
): Promise<HeartbeatSetupResponse> {
  const response = await apiClient.post<HeartbeatSetupResponse>(
    `/heartbeats/${id}/regenerate-token`,
  )
  return response.data
}

export async function deleteHeartbeat(id: number): Promise<{ message: string }> {
  const response = await apiClient.delete<{ message: string }>(`/heartbeats/${id}`)
  return response.data
}

export async function fetchHeartbeatEvents(
  id: number,
  page = 1,
  perPage = 20,
  signal?: AbortSignal,
): Promise<HeartbeatEventsResponse> {
  const response = await apiClient.get<HeartbeatEventsResponse>(
    `/heartbeats/${id}/events`,
    {
      params: { page, per_page: perPage },
      signal,
    },
  )
  return response.data
}

export async function fetchHeartbeatIncidents(
  id: number,
  page = 1,
  perPage = 15,
  signal?: AbortSignal,
): Promise<HeartbeatIncidentsResponse> {
  const response = await apiClient.get<HeartbeatIncidentsResponse>(
    `/heartbeats/${id}/incidents`,
    {
      params: { page, per_page: perPage },
      signal,
    },
  )
  return response.data
}
