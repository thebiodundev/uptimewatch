import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  fetchMonitorReportDetail,
  fetchReportOverview,
  updateGlobalSlaTarget,
} from '../services'
import type { ReportFilterParams } from '../types'

export const reportsRootQueryKey = ['reports'] as const

export const reportOverviewQueryKey = (params: ReportFilterParams) =>
  ['reports', 'overview', params] as const

export const monitorReportDetailQueryKey = (
  monitorId: number,
  params: ReportFilterParams,
) => ['reports', 'monitor-detail', monitorId, params] as const

function isFilterValid(params: ReportFilterParams): boolean {
  if (params.range !== 'custom') {
    return true
  }
  return Boolean(params.from && params.to && params.from <= params.to)
}

export function useReportOverview(params: ReportFilterParams) {
  return useQuery({
    queryKey: reportOverviewQueryKey(params),
    queryFn: ({ signal }) => fetchReportOverview(params, signal),
    enabled: isFilterValid(params),
    staleTime: 30_000,
  })
}

export function useMonitorReportDetail(
  monitorId: number | null,
  params: ReportFilterParams,
) {
  return useQuery({
    queryKey: monitorReportDetailQueryKey(monitorId ?? 0, params),
    queryFn: ({ signal }) => fetchMonitorReportDetail(monitorId!, params, signal),
    enabled: monitorId !== null && monitorId > 0 && isFilterValid(params),
    staleTime: 30_000,
  })
}

export function useUpdateGlobalSla() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (targetPercent: number) => updateGlobalSlaTarget(targetPercent),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: reportsRootQueryKey })
    },
  })
}
