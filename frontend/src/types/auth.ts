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
  user: AdminUser
}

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
  login: (payload: LoginPayload) => Promise<AdminUser>
  logout: () => Promise<void>
  refreshSession: () => Promise<AdminUser | null>
  clearSessionExpiredMessage: () => void
}
