import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  fetchNotificationLogs,
  fetchNotificationSettings,
  sendTestEmail,
  sendTestTelegram,
  updateNotificationSettings,
} from '../services'
import type {
  NotificationLogListParams,
  UpdateNotificationSettingsPayload,
} from '../types'

export const notificationsRootQueryKey = ['notifications'] as const
export const notificationSettingsQueryKey = ['notifications', 'settings'] as const

export function notificationLogsQueryKey(params: NotificationLogListParams) {
  return ['notifications', 'logs', params] as const
}

export function useNotificationSettings() {
  return useQuery({
    queryKey: notificationSettingsQueryKey,
    queryFn: ({ signal }) => fetchNotificationSettings(signal),
    retry: false,
  })
}

export function useUpdateNotificationSettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (payload: UpdateNotificationSettingsPayload) =>
      updateNotificationSettings(payload),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: notificationsRootQueryKey })
      await queryClient.invalidateQueries({ queryKey: ['monitoring', 'dashboard'] })
    },
  })
}

export function useSendTestEmail() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (recipient?: string | null) => sendTestEmail(recipient),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: notificationsRootQueryKey })
      await queryClient.invalidateQueries({ queryKey: ['monitoring', 'dashboard'] })
    },
  })
}

export function useSendTestTelegram() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (chatId?: string | null) => sendTestTelegram(chatId),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: notificationsRootQueryKey })
      await queryClient.invalidateQueries({ queryKey: ['monitoring', 'dashboard'] })
    },
  })
}

export function useNotificationLogs(params: NotificationLogListParams) {
  return useQuery({
    queryKey: notificationLogsQueryKey(params),
    queryFn: ({ signal }) => fetchNotificationLogs(params, signal),
    retry: false,
    refetchInterval: (query) => {
      const hasPending = query.state.data?.data.some((log) => log.status === 'pending')
      return hasPending ? 3_000 : 30_000
    },
    refetchIntervalInBackground: false,
  })
}
