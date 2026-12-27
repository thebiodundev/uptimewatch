export type ValidationErrors = Record<string, string[]>

export interface HealthResponse {
  status: 'ok' | string
  application: string
  version: string
}

export interface ApiErrorResponse {
  message?: string
  errors?: ValidationErrors
}
