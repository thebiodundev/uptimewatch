import { isAxiosError } from 'axios'
import type { ApiErrorResponse } from '../types'

export function formatApiError(error: unknown): string {
  if (isAxiosError<ApiErrorResponse>(error)) {
    if (error.response) {
      const serverMessage = error.response.data?.message
      if (typeof serverMessage === 'string' && serverMessage.trim().length > 0) {
        return serverMessage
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

  return 'An unexpected error occurred while checking the backend API.'
}
