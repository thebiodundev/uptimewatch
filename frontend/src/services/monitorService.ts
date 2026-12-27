import { apiClient } from '../lib'
import type {
  CheckNowResponse,
  IncidentDetailResponse,
  IncidentListParams,
  IncidentListResponse,
  Monitor,
  MonitorCheckListParams,
  MonitorCheckListResponse,
  MonitorDeleteResponse,
  MonitorListParams,
  MonitorListResponse,
  MonitorMutationResponse,
  MonitorPayload,
} from '../types'

export async function fetchMonitors(
  params: MonitorListParams = {},
  signal?: AbortSignal,
): Promise<MonitorListResponse> {
  const response = await apiClient.get<MonitorListResponse>('/monitors', {
    params: {
      page: params.page ?? 1,
      per_page: params.perPage ?? 10,
      ...(params.search?.trim() ? { search: params.search.trim() } : {}),
      ...(params.status && params.status !== 'all' ? { status: params.status } : {}),
    },
    signal,
  })

  return response.data
}

export async function fetchMonitor(id: number, signal?: AbortSignal): Promise<Monitor> {
  const response = await apiClient.get<{ data: Monitor }>(`/monitors/${id}`, { signal })
  return response.data.data
}

export async function createMonitor(
  payload: MonitorPayload,
): Promise<MonitorMutationResponse> {
  const response = await apiClient.post<MonitorMutationResponse>('/monitors', payload)
  return response.data
}

export async function updateMonitor(
  id: number,
  payload: MonitorPayload,
): Promise<MonitorMutationResponse> {
  const response = await apiClient.put<MonitorMutationResponse>(
    `/monitors/${id}`,
    payload,
  )
  return response.data
}

export async function pauseMonitor(id: number): Promise<MonitorMutationResponse> {
  const response = await apiClient.patch<MonitorMutationResponse>(`/monitors/${id}/pause`)
  return response.data
}

export async function resumeMonitor(id: number): Promise<MonitorMutationResponse> {
  const response = await apiClient.patch<MonitorMutationResponse>(
    `/monitors/${id}/resume`,
  )
  return response.data
}

export async function deleteMonitor(id: number): Promise<MonitorDeleteResponse> {
  const response = await apiClient.delete<MonitorDeleteResponse>(`/monitors/${id}`)
  return response.data
}

export async function triggerMonitorCheckNow(id: number): Promise<CheckNowResponse> {
  const response = await apiClient.post<CheckNowResponse>(`/monitors/${id}/check-now`)
  return response.data
}

export async function fetchMonitorChecks(
  monitorId: number,
  params: Omit<MonitorCheckListParams, 'monitorId'> = {},
  signal?: AbortSignal,
): Promise<MonitorCheckListResponse> {
  const response = await apiClient.get<MonitorCheckListResponse>(
    `/monitors/${monitorId}/checks`,
    {
      params: {
        page: params.page ?? 1,
        per_page: params.perPage ?? 20,
        ...(params.status && params.status !== 'all' ? { status: params.status } : {}),
        ...(params.range ? { range: params.range } : {}),
      },
      signal,
    },
  )

  return response.data
}

export async function fetchAllChecks(
  params: MonitorCheckListParams = {},
  signal?: AbortSignal,
): Promise<MonitorCheckListResponse> {
  const response = await apiClient.get<MonitorCheckListResponse>('/checks', {
    params: {
      page: params.page ?? 1,
      per_page: params.perPage ?? 20,
      ...(params.monitorId ? { monitor_id: params.monitorId } : {}),
      ...(params.status && params.status !== 'all' ? { status: params.status } : {}),
      ...(params.range ? { range: params.range } : {}),
    },
    signal,
  })

  return response.data
}

export async function fetchIncidents(
  params: IncidentListParams = {},
  signal?: AbortSignal,
): Promise<IncidentListResponse> {
  const response = await apiClient.get<IncidentListResponse>('/incidents', {
    params: {
      page: params.page ?? 1,
      per_page: params.perPage ?? 20,
      ...(params.monitorId ? { monitor_id: params.monitorId } : {}),
      ...(params.status && params.status !== 'all' ? { status: params.status } : {}),
      ...(params.range ? { range: params.range } : {}),
    },
    signal,
  })

  return response.data
}

export async function fetchIncidentDetail(
  id: number,
  signal?: AbortSignal,
): Promise<IncidentDetailResponse> {
  const response = await apiClient.get<IncidentDetailResponse>(`/incidents/${id}`, {
    signal,
  })
  return response.data
}
