import type {
  DashboardOverviewData,
  DashboardOverviewResult,
  MonitorSummary,
  TimeRange,
} from '../types'
import { fetchMonitors } from './monitorService'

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

export async function fetchDashboardOverview(
  range: TimeRange,
  signal?: AbortSignal,
): Promise<DashboardOverviewResult> {
  const response = await fetchMonitors({ page: 1, perPage: 50 }, signal)

  const monitorSummaries: MonitorSummary[] = response.data.map((monitor) => ({
    id: monitor.id,
    name: monitor.name,
    url: monitor.url,
    // Unchecked websites are NEVER classified as operational; active monitors show pending ("Not checked yet")
    status: monitor.is_active ? 'pending' : 'paused',
    responseTimeMs: null,
    lastCheckedAt: null,
    uptimePercent: null,
  }))

  return {
    endpointStatus: 'connected',
    data: {
      range,
      summary: {
        totalMonitors: response.meta.total_monitors,
        operational: 0,
        down: 0,
        overallUptimePercent: null,
      },
      uptimeHistory: [],
      responseTimeHistory: [],
      monitors: monitorSummaries,
      recentIncidents: [],
      recentActivity: [],
    },
  }
}
