import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  cancelMfaSetup,
  changeAdminPassword,
  confirmMfaSetup,
  disableMfa,
  fetchActiveSessions,
  fetchAuthActivity,
  fetchMfaStatus,
  fetchSecurityNotifications,
  regenerateRecoveryCodes,
  revokeAllSessions,
  revokeOtherSessions,
  revokeSession,
  startMfaSetup,
  updateSecurityNotifications,
} from '../services'
import type { ChangePasswordPayload, UpdateSecurityNotificationsPayload } from '../types'

export const securityRootQueryKey = ['security'] as const

export function useMfaStatus() {
  return useQuery({
    queryKey: ['security', 'mfa'],
    queryFn: ({ signal }) => fetchMfaStatus(signal),
    staleTime: 15_000,
  })
}

export function useActiveSessions() {
  return useQuery({
    queryKey: ['security', 'sessions'],
    queryFn: ({ signal }) => fetchActiveSessions(signal),
    staleTime: 15_000,
  })
}

export function useAuthActivity(
  params: { page?: number; perPage?: number; eventType?: string } = {},
) {
  return useQuery({
    queryKey: ['security', 'activity', params],
    queryFn: ({ signal }) => fetchAuthActivity(params, signal),
    staleTime: 10_000,
  })
}

export function useSecurityNotifications() {
  return useQuery({
    queryKey: ['security', 'notifications'],
    queryFn: ({ signal }) => fetchSecurityNotifications(signal),
    staleTime: 15_000,
  })
}

export function useSecurityMutations() {
  const queryClient = useQueryClient()

  const invalidateSecurity = async () => {
    await queryClient.invalidateQueries({ queryKey: securityRootQueryKey })
  }

  return {
    startMfaSetup: useMutation({
      mutationFn: () => startMfaSetup(),
      onSuccess: invalidateSecurity,
    }),
    cancelMfaSetup: useMutation({
      mutationFn: () => cancelMfaSetup(),
      onSuccess: invalidateSecurity,
    }),
    confirmMfaSetup: useMutation({
      mutationFn: (code: string) => confirmMfaSetup(code),
      onSuccess: invalidateSecurity,
    }),
    regenerateRecoveryCodes: useMutation({
      mutationFn: (code: string) => regenerateRecoveryCodes(code),
      onSuccess: invalidateSecurity,
    }),
    disableMfa: useMutation({
      mutationFn: (payload: {
        current_password: string
        code?: string
        recovery_code?: string
      }) => disableMfa(payload),
      onSuccess: invalidateSecurity,
    }),
    revokeSession: useMutation({
      mutationFn: (sessionId: string) => revokeSession(sessionId),
      onSuccess: invalidateSecurity,
    }),
    revokeOtherSessions: useMutation({
      mutationFn: () => revokeOtherSessions(),
      onSuccess: invalidateSecurity,
    }),
    revokeAllSessions: useMutation({
      mutationFn: () => revokeAllSessions(),
    }),
    changePassword: useMutation({
      mutationFn: (payload: ChangePasswordPayload) => changeAdminPassword(payload),
      onSuccess: invalidateSecurity,
    }),
    updateSecurityNotifications: useMutation({
      mutationFn: (payload: UpdateSecurityNotificationsPayload) =>
        updateSecurityNotifications(payload),
      onSuccess: invalidateSecurity,
    }),
  }
}
