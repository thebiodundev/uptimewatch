import { apiClient } from '../lib'
import type { DashboardOverviewData, DashboardOverviewResult, TimeRange } from '../types'

export const TIME_RANGE_OPTIONS: ReadonlyArray<{
  value: TimeRange
  label: string
  shortLabel: string
}> = [
  { value: '24h', label: '24 hours', shortLabel: '24h' },
  { value: '7d', label: '7 days', shortLabel: '7d' },
  { value: '30d', label: '30 days', shortLabel: '30d' },
  { value: '90d', label: '90 days', shortLabel: '90d' },
]

export function createEmptyDashboardOverview(range: TimeRange): DashboardOverviewData {
  return {
    range,
    summary: {
      totalMonitors: 0,
      activeMonitors: 0,
      pausedMonitors: 0,
      operational: 0,
      down: 0,
      unknown: 0,
      overallUptimePercent: null,
    },
    uptimeHistory: [],
    responseTimeHistory: [],
    monitors: [],
    recentIncidents: [],
    recentActivity: [],
  }
}

export async function fetchDashboardOverview(
  range: TimeRange,
  signal?: AbortSignal,
): Promise<DashboardOverviewResult> {
  const response = await apiClient.get<DashboardOverviewData>('/dashboard/overview', {
    params: { range },
    signal,
  })

  return {
    endpointStatus: 'connected',
    data: response.data,
  }
}
