import { useQueryClient } from '@tanstack/react-query'
import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { AuthContext, registerUnauthorizedHandler } from '../../lib'
import {
  fetchCurrentUser,
  loginAdmin,
  logoutAdmin,
  verifyMfaChallenge,
  verifyMfaRecoveryCode,
} from '../../services'
import type {
  AdminUser,
  AuthStatus,
  LoginPayload,
  LoginResult,
  MfaChallengeInfo,
} from '../../types'

interface AuthProviderProps {
  children: ReactNode
}

const SESSION_EXPIRED_NOTICE = 'Your session has expired. Please sign in again.'

export function AuthProvider({ children }: AuthProviderProps) {
  const queryClient = useQueryClient()
  const [user, setUser] = useState<AdminUser | null>(null)
  const [status, setStatus] = useState<AuthStatus>('loading')
  const [sessionExpiredMessage, setSessionExpiredMessage] = useState<string | null>(null)
  const [pendingMfaChallenge, setPendingMfaChallenge] = useState<MfaChallengeInfo | null>(
    null,
  )

  const refreshSession = useCallback(async (): Promise<AdminUser | null> => {
    try {
      const currentUser = await fetchCurrentUser()
      setUser(currentUser)
      setStatus(currentUser ? 'authenticated' : 'unauthenticated')
      return currentUser
    } catch {
      setUser(null)
      setStatus('unauthenticated')
      return null
    }
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    let active = true

    async function hydrateSession() {
      try {
        const currentUser = await fetchCurrentUser(controller.signal)
        if (!active) {
          return
        }
        setUser(currentUser)
        setStatus(currentUser ? 'authenticated' : 'unauthenticated')
      } catch {
        if (!active || controller.signal.aborted) {
          return
        }
        setUser(null)
        setStatus('unauthenticated')
      }
    }

    void hydrateSession()

    return () => {
      active = false
      controller.abort()
    }
  }, [])

  useEffect(() => {
    registerUnauthorizedHandler(() => {
      setUser((previousUser) => {
        if (previousUser !== null) {
          setSessionExpiredMessage(SESSION_EXPIRED_NOTICE)
        }
        return null
      })
      setPendingMfaChallenge(null)
      setStatus('unauthenticated')
    })

    return () => {
      registerUnauthorizedHandler(null)
    }
  }, [])

  const login = useCallback(
    async (payload: LoginPayload): Promise<LoginResult> => {
      const outcome = await loginAdmin(payload)
      if ('mfaRequired' in outcome && outcome.mfaRequired) {
        setPendingMfaChallenge({
          challengeToken: outcome.challengeToken,
          expiresInSeconds: outcome.expiresInSeconds,
        })
        setSessionExpiredMessage(null)
        return {
          mfaRequired: true,
          challengeToken: outcome.challengeToken,
          expiresInSeconds: outcome.expiresInSeconds,
        }
      }

      const authenticatedUser = outcome as AdminUser
      setPendingMfaChallenge(null)
      setUser(authenticatedUser)
      setStatus('authenticated')
      setSessionExpiredMessage(null)
      await queryClient.invalidateQueries()
      return { mfaRequired: false, user: authenticatedUser }
    },
    [queryClient],
  )

  const verifyMfaCode = useCallback(
    async (code: string): Promise<AdminUser> => {
      if (!pendingMfaChallenge) {
        throw new Error('No active MFA challenge. Please sign in again.')
      }

      const response = await verifyMfaChallenge(pendingMfaChallenge.challengeToken, code)
      setPendingMfaChallenge(null)
      setUser(response.user)
      setStatus('authenticated')
      setSessionExpiredMessage(null)
      await queryClient.invalidateQueries()
      return response.user
    },
    [pendingMfaChallenge, queryClient],
  )

  const verifyMfaRecovery = useCallback(
    async (
      recoveryCode: string,
    ): Promise<{ user: AdminUser; remainingRecoveryCodes?: number }> => {
      if (!pendingMfaChallenge) {
        throw new Error('No active MFA challenge. Please sign in again.')
      }

      const response = await verifyMfaRecoveryCode(
        pendingMfaChallenge.challengeToken,
        recoveryCode,
      )
      setPendingMfaChallenge(null)
      setUser(response.user)
      setStatus('authenticated')
      setSessionExpiredMessage(null)
      await queryClient.invalidateQueries()
      return {
        user: response.user,
        remainingRecoveryCodes: response.remaining_recovery_codes,
      }
    },
    [pendingMfaChallenge, queryClient],
  )

  const cancelMfaChallenge = useCallback(() => {
    setPendingMfaChallenge(null)
  }, [])

  const logout = useCallback(async (): Promise<void> => {
    try {
      await logoutAdmin()
    } finally {
      setPendingMfaChallenge(null)
      setUser(null)
      setStatus('unauthenticated')
      setSessionExpiredMessage(null)
      queryClient.clear()
    }
  }, [queryClient])

  const clearSessionExpiredMessage = useCallback(() => {
    setSessionExpiredMessage(null)
  }, [])

  const value = useMemo(
    () => ({
      user,
      status,
      isAuthenticated: status === 'authenticated' && user !== null,
      sessionExpiredMessage,
      pendingMfaChallenge,
      login,
      verifyMfaCode,
      verifyMfaRecovery,
      cancelMfaChallenge,
      logout,
      refreshSession,
      clearSessionExpiredMessage,
    }),
    [
      user,
      status,
      sessionExpiredMessage,
      pendingMfaChallenge,
      login,
      verifyMfaCode,
      verifyMfaRecovery,
      cancelMfaChallenge,
      logout,
      refreshSession,
      clearSessionExpiredMessage,
    ],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
