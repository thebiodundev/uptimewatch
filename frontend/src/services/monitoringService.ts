import { isAxiosError } from 'axios'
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
      operational: 0,
      down: 0,
      overallUptimePercent: null,
    },
    uptimeHistory: [],
    responseTimeHistory: [],
    monitors: [],
    recentIncidents: [],
    recentActivity: [],
  }
}

function isMonitoringApiEnabled(): boolean {
  return import.meta.env.VITE_ENABLE_MONITORING_API === 'true'
}

export async function fetchDashboardOverview(
  range: TimeRange,
  signal?: AbortSignal,
): Promise<DashboardOverviewResult> {
  if (!isMonitoringApiEnabled()) {
    return {
      endpointStatus: 'unavailable',
      data: createEmptyDashboardOverview(range),
    }
  }

  try {
    const response = await apiClient.get<DashboardOverviewData>('/dashboard/overview', {
      params: { range },
      signal,
    })

    if (!response.data || !response.data.summary) {
      throw new Error('Backend API returned an unexpected dashboard overview payload.')
    }

    return {
      endpointStatus: 'connected',
      data: response.data,
    }
  } catch (error: unknown) {
    if (
      isAxiosError(error) &&
      (error.response?.status === 404 || error.response?.status === 501)
    ) {
      return {
        endpointStatus: 'unavailable',
        data: createEmptyDashboardOverview(range),
      }
    }

    throw error
  }
}
