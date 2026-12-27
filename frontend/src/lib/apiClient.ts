import axios, { isAxiosError } from 'axios'

export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL?.trim() || '/api/v1'

const sharedConfig = {
  timeout: 10000,
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
} as const

export const apiClient = axios.create({
  ...sharedConfig,
  baseURL: API_BASE_URL,
})

export const sanctumClient = axios.create({
  ...sharedConfig,
  baseURL: '/',
})

let unauthorizedHandler: (() => void) | null = null

export function registerUnauthorizedHandler(handler: (() => void) | null): void {
  unauthorizedHandler = handler
}

apiClient.interceptors.response.use(
  (response) => response,
  (error: unknown) => {
    if (isAxiosError(error) && error.response?.status === 401) {
      const requestUrl = error.config?.url ?? ''
      const isAuthCheckOrLogin =
        requestUrl.includes('/auth/login') || requestUrl.includes('/auth/me')

      if (!isAuthCheckOrLogin && unauthorizedHandler) {
        unauthorizedHandler()
      }
    }

    return Promise.reject(error)
  },
)
