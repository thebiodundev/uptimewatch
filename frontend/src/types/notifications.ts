import type { PaginationMeta } from './monitoring'

export type NotificationChannel = 'email' | 'telegram'
export type NotificationEventType = 'monitor_down' | 'monitor_recovered' | 'test'
export type NotificationDeliveryStatus = 'pending' | 'sent' | 'failed'

export interface NotificationServerConfig {
  mail_mailer: string
  mail_from_address: string
  mail_from_name: string
  smtp_configured: boolean
  telegram_bot_configured: boolean
  telegram_default_chat_id: string | null
}

export interface NotificationSettings {
  email_enabled: boolean
  email_recipient: string | null
  email_notify_down: boolean
  email_notify_recovered: boolean
  telegram_enabled: boolean
  telegram_chat_id: string | null
  telegram_notify_down: boolean
  telegram_notify_recovered: boolean
  notify_on_down: boolean
  notify_on_recovery: boolean
  max_retry_attempts: number
  retry_backoff_seconds: number
  updated_at: string | null
  server_config: NotificationServerConfig
}

export interface UpdateNotificationSettingsPayload {
  email_enabled: boolean
  email_recipient: string | null
  email_notify_down: boolean
  email_notify_recovered: boolean
  telegram_enabled: boolean
  telegram_chat_id: string | null
  telegram_notify_down: boolean
  telegram_notify_recovered: boolean
  max_retry_attempts: number
  retry_backoff_seconds: number
}

export interface NotificationSettingsResponse {
  message?: string
  data: NotificationSettings
}

export interface NotificationLogRecord {
  id: number
  monitor_id: number | null
  incident_id: number | null
  monitor?: {
    id: number
    name: string
    url: string
  } | null
  channel: NotificationChannel
  event_type: NotificationEventType
  recipient: string
  subject: string | null
  message: string
  status: NotificationDeliveryStatus
  provider_response: string | null
  error_message: string | null
  attempts: number
  sent_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface NotificationLogListMeta extends PaginationMeta {
  sent_count: number
  failed_count: number
  pending_count: number
}

export interface NotificationLogListResponse {
  data: NotificationLogRecord[]
  meta: NotificationLogListMeta
}

export interface NotificationLogListParams {
  page?: number
  perPage?: number
  search?: string
  channel?: 'all' | NotificationChannel
  status?: 'all' | NotificationDeliveryStatus
  eventType?: 'all' | NotificationEventType
}

export interface TestNotificationResponse {
  message: string
  data: NotificationLogRecord
}

export interface DashboardNotificationsSummary {
  emailEnabled: boolean
  telegramEnabled: boolean
  sentCount: number
  failedCount: number
  pendingCount: number
}
