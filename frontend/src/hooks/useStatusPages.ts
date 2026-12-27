import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  assignMonitorToGroup,
  cancelMaintenanceWindow,
  completeMaintenanceWindow,
  createMaintenanceWindow,
  createPublicIncident,
  createStatusPage,
  createStatusPageGroup,
  deleteMaintenanceWindow,
  deleteStatusPage,
  deleteStatusPageGroup,
  deleteStatusPageLogo,
  fetchMaintenanceWindows,
  fetchPublicStatusHistory,
  fetchPublicStatusIncidents,
  fetchPublicStatusMaintenance,
  fetchPublicStatusPage,
  fetchStatusPage,
  fetchStatusPagePreview,
  fetchStatusPages,
  postIncidentUpdate,
  publishStatusPage,
  removeStatusPageService,
  resolveIncidentPublic,
  unpublishStatusPage,
  updateIncidentPublicSettings,
  updateMaintenanceWindow,
  updateStatusPage,
  updateStatusPageGroup,
  updateStatusPageService,
  uploadStatusPageLogo,
} from '../services'
import type {
  IncidentUpdateStatus,
  MaintenancePayload,
  StatusPagePayload,
} from '../types'
import { monitoringRootQueryKey } from './useMonitors'

export const statusPagesRootQueryKey = ['status-pages'] as const

export function useStatusPages(
  params: { page?: number; perPage?: number; search?: string } = {},
) {
  return useQuery({
    queryKey: ['status-pages', 'list', params],
    queryFn: ({ signal }) => fetchStatusPages(params, signal),
    staleTime: 15_000,
  })
}

export function useStatusPage(id: number | null) {
  return useQuery({
    queryKey: ['status-pages', 'detail', id],
    queryFn: ({ signal }) => fetchStatusPage(id!, signal),
    enabled: id !== null && id > 0,
  })
}

export function useStatusPagePreview(id: number | null, days: 7 | 30 = 30) {
  return useQuery({
    queryKey: ['status-pages', 'preview', id, days],
    queryFn: ({ signal }) => fetchStatusPagePreview(id!, days, signal),
    enabled: id !== null && id > 0,
  })
}

export function useMaintenanceWindows(statusPageId: number | null) {
  return useQuery({
    queryKey: ['status-pages', 'maintenance', statusPageId],
    queryFn: ({ signal }) => fetchMaintenanceWindows(statusPageId!, signal),
    enabled: statusPageId !== null && statusPageId > 0,
  })
}

export function usePublicStatusPage(slug: string | undefined) {
  return useQuery({
    queryKey: ['public-status', slug, 'overview'],
    queryFn: ({ signal }) => fetchPublicStatusPage(slug!, signal),
    enabled: Boolean(slug),
    retry: false,
    refetchInterval: 60_000,
  })
}

export function usePublicStatusHistory(slug: string | undefined, days: 7 | 30) {
  return useQuery({
    queryKey: ['public-status', slug, 'history', days],
    queryFn: ({ signal }) => fetchPublicStatusHistory(slug!, days, signal),
    enabled: Boolean(slug),
    retry: false,
  })
}

export function usePublicStatusIncidents(slug: string | undefined, page = 1) {
  return useQuery({
    queryKey: ['public-status', slug, 'incidents', page],
    queryFn: ({ signal }) => fetchPublicStatusIncidents(slug!, page, signal),
    enabled: Boolean(slug),
    retry: false,
  })
}

export function usePublicStatusMaintenance(slug: string | undefined) {
  return useQuery({
    queryKey: ['public-status', slug, 'maintenance'],
    queryFn: ({ signal }) => fetchPublicStatusMaintenance(slug!, signal),
    enabled: Boolean(slug),
    retry: false,
  })
}

export function useStatusPageMutations() {
  const queryClient = useQueryClient()
  const invalidateAll = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: statusPagesRootQueryKey }),
      queryClient.invalidateQueries({ queryKey: monitoringRootQueryKey }),
    ])
  }

  return {
    createPage: useMutation({
      mutationFn: (payload: StatusPagePayload) => createStatusPage(payload),
      onSuccess: invalidateAll,
    }),
    updatePage: useMutation({
      mutationFn: ({ id, payload }: { id: number; payload: StatusPagePayload }) =>
        updateStatusPage(id, payload),
      onSuccess: invalidateAll,
    }),
    deletePage: useMutation({
      mutationFn: (id: number) => deleteStatusPage(id),
      onSuccess: invalidateAll,
    }),
    publishPage: useMutation({
      mutationFn: (id: number) => publishStatusPage(id),
      onSuccess: invalidateAll,
    }),
    unpublishPage: useMutation({
      mutationFn: (id: number) => unpublishStatusPage(id),
      onSuccess: invalidateAll,
    }),
    uploadLogo: useMutation({
      mutationFn: ({ id, file }: { id: number; file: File }) =>
        uploadStatusPageLogo(id, file),
      onSuccess: invalidateAll,
    }),
    deleteLogo: useMutation({
      mutationFn: (id: number) => deleteStatusPageLogo(id),
      onSuccess: invalidateAll,
    }),
    createGroup: useMutation({
      mutationFn: ({
        statusPageId,
        payload,
      }: {
        statusPageId: number
        payload: {
          name: string
          description?: string | null
          display_order?: number
          is_visible?: boolean
        }
      }) => createStatusPageGroup(statusPageId, payload),
      onSuccess: invalidateAll,
    }),
    updateGroup: useMutation({
      mutationFn: ({
        statusPageId,
        groupId,
        payload,
      }: {
        statusPageId: number
        groupId: number
        payload: {
          name: string
          description?: string | null
          display_order?: number
          is_visible?: boolean
        }
      }) => updateStatusPageGroup(statusPageId, groupId, payload),
      onSuccess: invalidateAll,
    }),
    deleteGroup: useMutation({
      mutationFn: ({
        statusPageId,
        groupId,
      }: {
        statusPageId: number
        groupId: number
      }) => deleteStatusPageGroup(statusPageId, groupId),
      onSuccess: invalidateAll,
    }),
    assignService: useMutation({
      mutationFn: ({
        statusPageId,
        groupId,
        payload,
      }: {
        statusPageId: number
        groupId: number
        payload: {
          monitor_id?: number
          heartbeat_monitor_id?: number
          display_name?: string | null
          description?: string | null
          display_order?: number
          is_visible?: boolean
        }
      }) => assignMonitorToGroup(statusPageId, groupId, payload),
      onSuccess: invalidateAll,
    }),
    updateService: useMutation({
      mutationFn: ({
        statusPageId,
        serviceId,
        payload,
      }: {
        statusPageId: number
        serviceId: number
        payload: {
          status_page_group_id?: number
          display_name?: string | null
          description?: string | null
          display_order?: number
          is_visible?: boolean
        }
      }) => updateStatusPageService(statusPageId, serviceId, payload),
      onSuccess: invalidateAll,
    }),
    removeService: useMutation({
      mutationFn: ({
        statusPageId,
        serviceId,
      }: {
        statusPageId: number
        serviceId: number
      }) => removeStatusPageService(statusPageId, serviceId),
      onSuccess: invalidateAll,
    }),
    createMaintenance: useMutation({
      mutationFn: ({
        statusPageId,
        payload,
      }: {
        statusPageId: number
        payload: MaintenancePayload
      }) => createMaintenanceWindow(statusPageId, payload),
      onSuccess: invalidateAll,
    }),
    updateMaintenance: useMutation({
      mutationFn: ({
        statusPageId,
        maintenanceId,
        payload,
      }: {
        statusPageId: number
        maintenanceId: number
        payload: MaintenancePayload
      }) => updateMaintenanceWindow(statusPageId, maintenanceId, payload),
      onSuccess: invalidateAll,
    }),
    completeMaintenance: useMutation({
      mutationFn: ({
        statusPageId,
        maintenanceId,
      }: {
        statusPageId: number
        maintenanceId: number
      }) => completeMaintenanceWindow(statusPageId, maintenanceId),
      onSuccess: invalidateAll,
    }),
    cancelMaintenance: useMutation({
      mutationFn: ({
        statusPageId,
        maintenanceId,
      }: {
        statusPageId: number
        maintenanceId: number
      }) => cancelMaintenanceWindow(statusPageId, maintenanceId),
      onSuccess: invalidateAll,
    }),
    deleteMaintenance: useMutation({
      mutationFn: ({
        statusPageId,
        maintenanceId,
      }: {
        statusPageId: number
        maintenanceId: number
      }) => deleteMaintenanceWindow(statusPageId, maintenanceId),
      onSuccess: invalidateAll,
    }),
    createIncident: useMutation({
      mutationFn: (payload: {
        monitor_id: number
        public_title: string
        public_description?: string | null
        is_public?: boolean
        initial_update_status?: IncidentUpdateStatus
      }) => createPublicIncident(payload),
      onSuccess: invalidateAll,
    }),
    updateIncidentPublic: useMutation({
      mutationFn: ({
        incidentId,
        payload,
      }: {
        incidentId: number
        payload: {
          is_public: boolean
          public_title?: string | null
          public_description?: string | null
          public_resolution_message?: string | null
        }
      }) => updateIncidentPublicSettings(incidentId, payload),
      onSuccess: invalidateAll,
    }),
    postIncidentUpdate: useMutation({
      mutationFn: ({
        incidentId,
        payload,
      }: {
        incidentId: number
        payload: {
          status: IncidentUpdateStatus
          message: string
          is_public?: boolean
          resolve_incident?: boolean
        }
      }) => postIncidentUpdate(incidentId, payload),
      onSuccess: invalidateAll,
    }),
    resolveIncident: useMutation({
      mutationFn: ({
        incidentId,
        resolutionMessage,
      }: {
        incidentId: number
        resolutionMessage?: string | null
      }) => resolveIncidentPublic(incidentId, resolutionMessage),
      onSuccess: invalidateAll,
    }),
  }
}
