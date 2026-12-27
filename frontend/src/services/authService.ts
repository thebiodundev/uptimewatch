import { isAxiosError } from 'axios'
import { apiClient, sanctumClient } from '../lib'
import type {
  AdminUser,
  AuthMeResponse,
  LoginAdminOutcome,
  LoginPayload,
  LoginResponse,
  LogoutResponse,
} from '../types'

function isValidAdminUser(value: unknown): value is AdminUser {
  if (!value || typeof value !== 'object') {
    return false
  }
  const candidate = value as Record<string, unknown>
  return (
    typeof candidate.id === 'number' &&
    typeof candidate.name === 'string' &&
    typeof candidate.email === 'string'
  )
}

export async function fetchCsrfCookie(): Promise<void> {
  await sanctumClient.get('/sanctum/csrf-cookie')
}

export async function fetchCurrentUser(signal?: AbortSignal): Promise<AdminUser | null> {
  try {
    const response = await apiClient.get<AuthMeResponse>('/auth/me', { signal })
    const user = response.data?.user
    if (!isValidAdminUser(user)) {
      return null
    }
    return user
  } catch (error: unknown) {
    if (isAxiosError(error) && error.response?.status === 401) {
      return null
    }
    throw error
  }
}

export async function loginAdmin(payload: LoginPayload): Promise<LoginAdminOutcome> {
  await fetchCsrfCookie()

  const response = await apiClient.post<LoginResponse>('/auth/login', {
    email: payload.email.trim(),
    password: payload.password,
    remember: payload.remember,
  })

  if (
    response.data?.mfa_required === true &&
    typeof response.data?.challenge_token === 'string'
  ) {
    return {
      mfaRequired: true,
      challengeToken: response.data.challenge_token,
      expiresInSeconds: response.data.expires_in_seconds ?? 300,
    }
  }

  const user = response.data?.user
  if (!isValidAdminUser(user)) {
    throw new Error('Authentication succeeded but returned an unexpected user payload.')
  }

  return user
}

export async function logoutAdmin(): Promise<void> {
  try {
    await apiClient.post<LogoutResponse>('/auth/logout')
  } catch (error: unknown) {
    if (isAxiosError(error) && error.response?.status === 419) {
      await fetchCsrfCookie()
      await apiClient.post<LogoutResponse>('/auth/logout')
      return
    }
    if (isAxiosError(error) && error.response?.status === 401) {
      return
    }
    throw error
  }
}
