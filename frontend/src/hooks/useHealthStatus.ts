import { useQuery } from '@tanstack/react-query'
import { fetchHealthStatus } from '../services'

export const healthQueryKey = ['system', 'health'] as const

export function useHealthStatus() {
  return useQuery({
    queryKey: healthQueryKey,
    queryFn: ({ signal }) => fetchHealthStatus(signal),
    retry: false,
  })
}
