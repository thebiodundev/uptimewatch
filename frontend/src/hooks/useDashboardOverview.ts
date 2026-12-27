import { useQuery } from '@tanstack/react-query'
import { fetchDashboardOverview } from '../services'
import type { TimeRange } from '../types'

export function dashboardOverviewQueryKey(range: TimeRange) {
  return ['monitoring', 'dashboard', 'overview', range] as const
}

export function useDashboardOverview(range: TimeRange) {
  return useQuery({
    queryKey: dashboardOverviewQueryKey(range),
    queryFn: ({ signal }) => fetchDashboardOverview(range, signal),
    retry: false,
    refetchInterval: 15_000,
    refetchIntervalInBackground: false,
  })
}
