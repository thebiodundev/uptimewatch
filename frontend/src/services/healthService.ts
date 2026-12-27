import { apiClient } from '../lib'
import type { HealthResponse } from '../types'

export async function fetchHealthStatus(signal?: AbortSignal): Promise<HealthResponse> {
  const response = await apiClient.get<HealthResponse>('/health', { signal })
  const payload = response.data

  if (
    !payload ||
    typeof payload.status !== 'string' ||
    typeof payload.application !== 'string' ||
    typeof payload.version !== 'string'
  ) {
    throw new Error('Backend API returned an unexpected health response format.')
  }

  return payload
}
