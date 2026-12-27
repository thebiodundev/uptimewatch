import type { MfaChallengeInfo } from './security'

export interface AdminUser {
  id: number
  name: string
  email: string
  created_at: string | null
}

export interface LoginPayload {
  email: string
  password: string
  remember: boolean
}

export interface LoginResponse {
  message: string
  mfa_required?: boolean
  challenge_token?: string
  expires_in_seconds?: number
  user?: AdminUser
}

export type LoginResult =
  | { mfaRequired: false; user: AdminUser }
  | { mfaRequired: true; challengeToken: string; expiresInSeconds: number }

export type LoginAdminOutcome =
  AdminUser | { mfaRequired: true; challengeToken: string; expiresInSeconds: number }

export interface AuthMeResponse {
  user: AdminUser
}

export interface LogoutResponse {
  message: string
}

export type AuthStatus = 'loading' | 'authenticated' | 'unauthenticated'

export interface AuthContextValue {
  user: AdminUser | null
  status: AuthStatus
  isAuthenticated: boolean
  sessionExpiredMessage: string | null
  pendingMfaChallenge: MfaChallengeInfo | null
  login: (payload: LoginPayload) => Promise<LoginResult>
  verifyMfaCode: (code: string) => Promise<AdminUser>
  verifyMfaRecovery: (
    recoveryCode: string,
  ) => Promise<{ user: AdminUser; remainingRecoveryCodes?: number }>
  cancelMfaChallenge: () => void
  logout: () => Promise<void>
  refreshSession: () => Promise<AdminUser | null>
  clearSessionExpiredMessage: () => void
}
