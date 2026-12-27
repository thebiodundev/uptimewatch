import type { AdminUser } from './auth'
import type { PaginationMeta } from './monitoring'

export interface MfaChallengeInfo {
  challengeToken: string
  expiresInSeconds: number
}

export interface MfaVerifyResponse {
  message: string
  user: AdminUser
  remaining_recovery_codes?: number
}

export interface MfaStatusData {
  enabled: boolean
  confirmed_at: string | null
  has_pending_setup: boolean
  remaining_recovery_codes: number
}

export interface MfaSetupData {
  issuer: string
  account_name: string
  manual_key: string
  qr_svg_data_uri: string
}

export interface MfaConfirmResponse {
  message: string
  data: {
    enabled: boolean
    confirmed_at: string | null
    remaining_recovery_codes: number
    recovery_codes: string[]
  }
}

export interface RegenerateRecoveryCodesResponse {
  message: string
  data: {
    remaining_recovery_codes: number
    recovery_codes: string[]
  }
}

export interface ActiveSessionRecord {
  id: string
  is_current: boolean
  ip_address: string | null
  browser: string
  platform: string
  device_label: string
  last_activity_at: string
}

export interface AuthActivityRecord {
  id: number
  event_type: string
  event_label: string
  ip_address: string | null
  browser: string
  platform: string
  device_label: string
  metadata: Record<string, unknown> | null
  created_at: string | null
}

export interface AuthActivityListResponse {
  data: AuthActivityRecord[]
  meta: PaginationMeta
}

export interface SecurityNotificationsData {
  security_notify_new_device: boolean
  security_notify_failed_logins: boolean
  security_notify_mfa_changes: boolean
  security_notify_password_changed: boolean
  email_channel_active: boolean
  telegram_channel_active: boolean
}

export interface UpdateSecurityNotificationsPayload {
  security_notify_new_device: boolean
  security_notify_failed_logins: boolean
  security_notify_mfa_changes: boolean
  security_notify_password_changed: boolean
}

export interface ChangePasswordPayload {
  current_password: string
  password: string
  password_confirmation: string
}
