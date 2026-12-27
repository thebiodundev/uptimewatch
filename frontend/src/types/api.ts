export interface HealthResponse {
  status: 'ok' | string
  application: string
  version: string
}

export interface ApiErrorResponse {
  message?: string
}
