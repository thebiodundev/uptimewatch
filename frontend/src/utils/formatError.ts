import { isAxiosError } from 'axios'
import type { ApiErrorResponse, ValidationErrors } from '../types'

export function extractValidationErrors(error: unknown): ValidationErrors {
  if (!isAxiosError<ApiErrorResponse>(error) || error.response?.status !== 422) {
    return {}
  }

  const errors = error.response.data?.errors
  if (!errors || typeof errors !== 'object') {
    return {}
  }

  const normalized: ValidationErrors = {}
  for (const [field, messages] of Object.entries(errors)) {
    if (Array.isArray(messages)) {
      const validMessages = messages.filter(
        (msg): msg is string => typeof msg === 'string' && msg.trim().length > 0,
      )
      if (validMessages.length > 0) {
        normalized[field] = validMessages
      }
    }
  }

  return normalized
}

export function formatApiError(error: unknown): string {
  if (isAxiosError<ApiErrorResponse>(error)) {
    if (error.response) {
      const serverMessage = error.response.data?.message
      if (typeof serverMessage === 'string' && serverMessage.trim().length > 0) {
        return serverMessage
      }
      if (error.response.status === 419) {
        return 'Security token expired. Please try again.'
      }
      if (error.response.status === 429) {
        return 'Too many attempts. Please wait a moment and try again.'
      }
      return `Backend API responded with HTTP ${error.response.status}.`
    }

    if (error.code === 'ECONNABORTED') {
      return 'Connection to the backend API timed out. Verify the Laravel server is running.'
    }

    return 'Unable to reach the backend API. Verify the Laravel server is running on port 8000.'
  }

  if (error instanceof Error && error.message.trim().length > 0) {
    return error.message
  }

  return 'An unexpected error occurred while communicating with the backend API.'
}
