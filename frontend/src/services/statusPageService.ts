import axios from 'axios'
import { apiClient } from '../lib'
import type {
  AdminMaintenanceWindow,
  IncidentRecord,
  IncidentUpdateStatus,
  MaintenancePayload,
  PublicIncidentsResponse,
  PublicMaintenanceData,
  PublicStatusHistoryData,
  PublicStatusPageData,
  StatusPageDetailResponse,
  StatusPageListResponse,
  StatusPagePayload,
  StatusPagePreviewData,
} from '../types'

// Dedicated unauthenticated HTTP client for public status pages (never sends admin cookies)
const publicApiClient = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api/v1',
  timeout: 10000,
  withCredentials: false,
  headers: {
    Accept: 'application/json',
  },
})

// ---- Public Unauthenticated Endpoints ----

export async function fetchPublicStatusPage(
  slug: string,
  signal?: AbortSignal,
): Promise<{ data: PublicStatusPageData }> {
  const response = await publicApiClient.get<{ data: PublicStatusPageData }>(
    `/public/status-pages/${encodeURIComponent(slug)}`,
    { signal },
  )
  return response.data
}

export async function fetchPublicStatusHistory(
  slug: string,
  days: 7 | 30,
  signal?: AbortSignal,
): Promise<{ data: PublicStatusHistoryData }> {
  const response = await publicApiClient.get<{ data: PublicStatusHistoryData }>(
    `/public/status-pages/${encodeURIComponent(slug)}/history`,
    { params: { days }, signal },
  )
  return response.data
}

export async function fetchPublicStatusIncidents(
  slug: string,
  page = 1,
  signal?: AbortSignal,
): Promise<PublicIncidentsResponse> {
  const response = await publicApiClient.get<PublicIncidentsResponse>(
    `/public/status-pages/${encodeURIComponent(slug)}/incidents`,
    { params: { page, per_page: 10 }, signal },
  )
  return response.data
}

export async function fetchPublicStatusMaintenance(
  slug: string,
  signal?: AbortSignal,
): Promise<{ data: PublicMaintenanceData }> {
  const response = await publicApiClient.get<{ data: PublicMaintenanceData }>(
    `/public/status-pages/${encodeURIComponent(slug)}/maintenance`,
    { signal },
  )
  return response.data
}

// ---- Authenticated Admin Endpoints ----

export async function fetchStatusPages(
  params: { page?: number; perPage?: number; search?: string } = {},
  signal?: AbortSignal,
): Promise<StatusPageListResponse> {
  const response = await apiClient.get<StatusPageListResponse>('/status-pages', {
    params: {
      page: params.page ?? 1,
      per_page: params.perPage ?? 15,
      ...(params.search?.trim() ? { search: params.search.trim() } : {}),
    },
    signal,
  })
  return response.data
}

export async function fetchStatusPage(
  id: number,
  signal?: AbortSignal,
): Promise<StatusPageDetailResponse> {
  const response = await apiClient.get<StatusPageDetailResponse>(`/status-pages/${id}`, {
    signal,
  })
  return response.data
}

export async function createStatusPage(
  payload: StatusPagePayload,
): Promise<StatusPageDetailResponse> {
  const response = await apiClient.post<StatusPageDetailResponse>(
    '/status-pages',
    payload,
  )
  return response.data
}

export async function updateStatusPage(
  id: number,
  payload: StatusPagePayload,
): Promise<StatusPageDetailResponse> {
  const response = await apiClient.put<StatusPageDetailResponse>(
    `/status-pages/${id}`,
    payload,
  )
  return response.data
}

export async function deleteStatusPage(id: number): Promise<{ message: string }> {
  const response = await apiClient.delete<{ message: string }>(`/status-pages/${id}`)
  return response.data
}

export async function publishStatusPage(id: number): Promise<StatusPageDetailResponse> {
  const response = await apiClient.patch<StatusPageDetailResponse>(
    `/status-pages/${id}/publish`,
  )
  return response.data
}

export async function unpublishStatusPage(id: number): Promise<StatusPageDetailResponse> {
  const response = await apiClient.patch<StatusPageDetailResponse>(
    `/status-pages/${id}/unpublish`,
  )
  return response.data
}

export async function uploadStatusPageLogo(
  id: number,
  file: File,
): Promise<StatusPageDetailResponse> {
  const formData = new FormData()
  formData.append('logo', file)

  const response = await apiClient.post<StatusPageDetailResponse>(
    `/status-pages/${id}/logo`,
    formData,
    {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    },
  )
  return response.data
}

export async function deleteStatusPageLogo(
  id: number,
): Promise<StatusPageDetailResponse> {
  const response = await apiClient.delete<StatusPageDetailResponse>(
    `/status-pages/${id}/logo`,
  )
  return response.data
}

export async function fetchStatusPagePreview(
  id: number,
  days: 7 | 30 = 30,
  signal?: AbortSignal,
): Promise<{ data: StatusPagePreviewData }> {
  const response = await apiClient.get<{ data: StatusPagePreviewData }>(
    `/status-pages/${id}/preview`,
    { params: { days }, signal },
  )
  return response.data
}

export async function createStatusPageGroup(
  statusPageId: number,
  payload: {
    name: string
    description?: string | null
    display_order?: number
    is_visible?: boolean
  },
): Promise<{ message: string }> {
  const response = await apiClient.post<{ message: string }>(
    `/status-pages/${statusPageId}/groups`,
    payload,
  )
  return response.data
}

export async function updateStatusPageGroup(
  statusPageId: number,
  groupId: number,
  payload: {
    name: string
    description?: string | null
    display_order?: number
    is_visible?: boolean
  },
): Promise<{ message: string }> {
  const response = await apiClient.put<{ message: string }>(
    `/status-pages/${statusPageId}/groups/${groupId}`,
    payload,
  )
  return response.data
}

export async function deleteStatusPageGroup(
  statusPageId: number,
  groupId: number,
): Promise<{ message: string }> {
  const response = await apiClient.delete<{ message: string }>(
    `/status-pages/${statusPageId}/groups/${groupId}`,
  )
  return response.data
}

export async function assignMonitorToGroup(
  statusPageId: number,
  groupId: number,
  payload: {
    monitor_id?: number
    heartbeat_monitor_id?: number
    display_name?: string | null
    description?: string | null
    display_order?: number
    is_visible?: boolean
  },
): Promise<{ message: string }> {
  const response = await apiClient.post<{ message: string }>(
    `/status-pages/${statusPageId}/groups/${groupId}/services`,
    payload,
  )
  return response.data
}

export async function updateStatusPageService(
  statusPageId: number,
  serviceId: number,
  payload: {
    status_page_group_id?: number
    display_name?: string | null
    description?: string | null
    display_order?: number
    is_visible?: boolean
  },
): Promise<{ message: string }> {
  const response = await apiClient.put<{ message: string }>(
    `/status-pages/${statusPageId}/services/${serviceId}`,
    payload,
  )
  return response.data
}

export async function removeStatusPageService(
  statusPageId: number,
  serviceId: number,
): Promise<{ message: string }> {
  const response = await apiClient.delete<{ message: string }>(
    `/status-pages/${statusPageId}/services/${serviceId}`,
  )
  return response.data
}

export async function fetchMaintenanceWindows(
  statusPageId: number,
  signal?: AbortSignal,
): Promise<{ data: AdminMaintenanceWindow[] }> {
  const response = await apiClient.get<{ data: AdminMaintenanceWindow[] }>(
    `/status-pages/${statusPageId}/maintenance`,
    { signal },
  )
  return response.data
}

export async function createMaintenanceWindow(
  statusPageId: number,
  payload: MaintenancePayload,
): Promise<{ message: string; data: AdminMaintenanceWindow }> {
  const response = await apiClient.post<{
    message: string
    data: AdminMaintenanceWindow
  }>(`/status-pages/${statusPageId}/maintenance`, payload)
  return response.data
}

export async function updateMaintenanceWindow(
  statusPageId: number,
  maintenanceId: number,
  payload: MaintenancePayload,
): Promise<{ message: string; data: AdminMaintenanceWindow }> {
  const response = await apiClient.put<{ message: string; data: AdminMaintenanceWindow }>(
    `/status-pages/${statusPageId}/maintenance/${maintenanceId}`,
    payload,
  )
  return response.data
}

export async function completeMaintenanceWindow(
  statusPageId: number,
  maintenanceId: number,
): Promise<{ message: string; data: AdminMaintenanceWindow }> {
  const response = await apiClient.patch<{
    message: string
    data: AdminMaintenanceWindow
  }>(`/status-pages/${statusPageId}/maintenance/${maintenanceId}/complete`)
  return response.data
}

export async function cancelMaintenanceWindow(
  statusPageId: number,
  maintenanceId: number,
): Promise<{ message: string; data: AdminMaintenanceWindow }> {
  const response = await apiClient.patch<{
    message: string
    data: AdminMaintenanceWindow
  }>(`/status-pages/${statusPageId}/maintenance/${maintenanceId}/cancel`)
  return response.data
}

export async function deleteMaintenanceWindow(
  statusPageId: number,
  maintenanceId: number,
): Promise<{ message: string }> {
  const response = await apiClient.delete<{ message: string }>(
    `/status-pages/${statusPageId}/maintenance/${maintenanceId}`,
  )
  return response.data
}

export async function createPublicIncident(payload: {
  monitor_id: number
  public_title: string
  public_description?: string | null
  is_public?: boolean
  initial_update_status?: IncidentUpdateStatus
}): Promise<{ message: string; data: IncidentRecord }> {
  const response = await apiClient.post<{ message: string; data: IncidentRecord }>(
    '/incidents',
    payload,
  )
  return response.data
}

export async function updateIncidentPublicSettings(
  incidentId: number,
  payload: {
    is_public: boolean
    public_title?: string | null
    public_description?: string | null
    public_resolution_message?: string | null
  },
): Promise<{ message: string; data: IncidentRecord }> {
  const response = await apiClient.put<{ message: string; data: IncidentRecord }>(
    `/incidents/${incidentId}/public`,
    payload,
  )
  return response.data
}

export async function postIncidentUpdate(
  incidentId: number,
  payload: {
    status: IncidentUpdateStatus
    message: string
    is_public?: boolean
    resolve_incident?: boolean
  },
): Promise<{ message: string; data: IncidentRecord }> {
  const response = await apiClient.post<{ message: string; data: IncidentRecord }>(
    `/incidents/${incidentId}/updates`,
    payload,
  )
  return response.data
}

export async function resolveIncidentPublic(
  incidentId: number,
  publicResolutionMessage?: string | null,
): Promise<{ message: string; data: IncidentRecord }> {
  const response = await apiClient.patch<{ message: string; data: IncidentRecord }>(
    `/incidents/${incidentId}/resolve`,
    { public_resolution_message: publicResolutionMessage ?? null },
  )
  return response.data
}
