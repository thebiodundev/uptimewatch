import { apiClient } from '../lib'
import type {
  NotificationLogListParams,
  NotificationLogListResponse,
  NotificationSettingsResponse,
  TestNotificationResponse,
  UpdateNotificationSettingsPayload,
} from '../types'

export async function fetchNotificationSettings(
  signal?: AbortSignal,
): Promise<NotificationSettingsResponse> {
  const response = await apiClient.get<NotificationSettingsResponse>(
    '/notifications/settings',
    { signal },
  )
  return response.data
}

export async function updateNotificationSettings(
  payload: UpdateNotificationSettingsPayload,
): Promise<NotificationSettingsResponse> {
  const response = await apiClient.put<NotificationSettingsResponse>(
    '/notifications/settings',
    payload,
  )
  return response.data
}

export async function sendTestEmail(
  recipient?: string | null,
): Promise<TestNotificationResponse> {
  const response = await apiClient.post<TestNotificationResponse>(
    '/notifications/test/email',
    recipient ? { recipient } : {},
  )
  return response.data
}

export async function sendTestTelegram(
  chatId?: string | null,
): Promise<TestNotificationResponse> {
  const response = await apiClient.post<TestNotificationResponse>(
    '/notifications/test/telegram',
    chatId ? { chat_id: chatId } : {},
  )
  return response.data
}

export async function fetchNotificationLogs(
  params: NotificationLogListParams = {},
  signal?: AbortSignal,
): Promise<NotificationLogListResponse> {
  const response = await apiClient.get<NotificationLogListResponse>(
    '/notifications/logs',
    {
      params: {
        page: params.page ?? 1,
        per_page: params.perPage ?? 15,
        ...(params.search?.trim() ? { search: params.search.trim() } : {}),
        ...(params.channel && params.channel !== 'all'
          ? { channel: params.channel }
          : {}),
        ...(params.status && params.status !== 'all' ? { status: params.status } : {}),
        ...(params.eventType && params.eventType !== 'all'
          ? { event_type: params.eventType }
          : {}),
      },
      signal,
    },
  )

  return response.data
}
