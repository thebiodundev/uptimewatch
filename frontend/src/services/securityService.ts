import { apiClient } from '../lib'
import type {
  ActiveSessionRecord,
  AuthActivityListResponse,
  ChangePasswordPayload,
  MfaConfirmResponse,
  MfaSetupData,
  MfaStatusData,
  MfaVerifyResponse,
  RegenerateRecoveryCodesResponse,
  SecurityNotificationsData,
  UpdateSecurityNotificationsPayload,
} from '../types'

export async function verifyMfaChallenge(
  challengeToken: string,
  code: string,
): Promise<MfaVerifyResponse> {
  const response = await apiClient.post<MfaVerifyResponse>('/auth/mfa/verify', {
    challenge_token: challengeToken,
    code: code.replace(/\s+/g, ''),
  })
  return response.data
}

export async function verifyMfaRecoveryCode(
  challengeToken: string,
  recoveryCode: string,
): Promise<MfaVerifyResponse> {
  const response = await apiClient.post<MfaVerifyResponse>('/auth/mfa/recovery', {
    challenge_token: challengeToken,
    recovery_code: recoveryCode.trim(),
  })
  return response.data
}

export async function fetchMfaStatus(
  signal?: AbortSignal,
): Promise<{ data: MfaStatusData }> {
  const response = await apiClient.get<{ data: MfaStatusData }>('/security/mfa', {
    signal,
  })
  return response.data
}

export async function startMfaSetup(): Promise<{
  message: string
  data: MfaSetupData
}> {
  const response = await apiClient.post<{ message: string; data: MfaSetupData }>(
    '/security/mfa/setup',
  )
  return response.data
}

export async function cancelMfaSetup(): Promise<{ message: string }> {
  const response = await apiClient.delete<{ message: string }>('/security/mfa/setup')
  return response.data
}

export async function confirmMfaSetup(code: string): Promise<MfaConfirmResponse> {
  const response = await apiClient.post<MfaConfirmResponse>('/security/mfa/confirm', {
    code: code.replace(/\s+/g, ''),
  })
  return response.data
}

export async function regenerateRecoveryCodes(
  code: string,
): Promise<RegenerateRecoveryCodesResponse> {
  const response = await apiClient.post<RegenerateRecoveryCodesResponse>(
    '/security/mfa/recovery-codes/regenerate',
    { code: code.replace(/\s+/g, '') },
  )
  return response.data
}

export async function disableMfa(payload: {
  current_password: string
  code?: string
  recovery_code?: string
}): Promise<{ message: string; data: MfaStatusData }> {
  const response = await apiClient.post<{ message: string; data: MfaStatusData }>(
    '/security/mfa/disable',
    payload,
  )
  return response.data
}

export async function fetchActiveSessions(
  signal?: AbortSignal,
): Promise<{ data: ActiveSessionRecord[] }> {
  const response = await apiClient.get<{ data: ActiveSessionRecord[] }>(
    '/security/sessions',
    { signal },
  )
  return response.data
}

export async function revokeSession(sessionId: string): Promise<{ message: string }> {
  const response = await apiClient.delete<{ message: string }>(
    `/security/sessions/${encodeURIComponent(sessionId)}`,
  )
  return response.data
}

export async function revokeOtherSessions(): Promise<{
  message: string
  revoked_count: number
}> {
  const response = await apiClient.post<{ message: string; revoked_count: number }>(
    '/security/sessions/revoke-others',
  )
  return response.data
}

export async function revokeAllSessions(): Promise<{
  message: string
  revoked_count: number
}> {
  const response = await apiClient.post<{ message: string; revoked_count: number }>(
    '/security/sessions/revoke-all',
  )
  return response.data
}

export async function fetchAuthActivity(
  params: { page?: number; perPage?: number; eventType?: string } = {},
  signal?: AbortSignal,
): Promise<AuthActivityListResponse> {
  const response = await apiClient.get<AuthActivityListResponse>('/security/activity', {
    params: {
      page: params.page ?? 1,
      per_page: params.perPage ?? 12,
      ...(params.eventType && params.eventType !== 'all'
        ? { event_type: params.eventType }
        : {}),
    },
    signal,
  })
  return response.data
}

export async function changeAdminPassword(
  payload: ChangePasswordPayload,
): Promise<{ message: string; revoked_other_sessions: number }> {
  const response = await apiClient.put<{
    message: string
    revoked_other_sessions: number
  }>('/security/password', payload)
  return response.data
}

export async function fetchSecurityNotifications(
  signal?: AbortSignal,
): Promise<{ data: SecurityNotificationsData }> {
  const response = await apiClient.get<{ data: SecurityNotificationsData }>(
    '/security/notifications',
    { signal },
  )
  return response.data
}

export async function updateSecurityNotifications(
  payload: UpdateSecurityNotificationsPayload,
): Promise<{ message: string; data: SecurityNotificationsData }> {
  const response = await apiClient.put<{
    message: string
    data: SecurityNotificationsData
  }>('/security/notifications', payload)
  return response.data
}
