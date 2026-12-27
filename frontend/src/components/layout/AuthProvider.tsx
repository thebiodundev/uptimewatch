import { useQueryClient } from '@tanstack/react-query'
import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { AuthContext, registerUnauthorizedHandler } from '../../lib'
import { fetchCurrentUser, loginAdmin, logoutAdmin } from '../../services'
import type { AdminUser, AuthStatus, LoginPayload } from '../../types'

interface AuthProviderProps {
  children: ReactNode
}

const SESSION_EXPIRED_NOTICE = 'Your session has expired. Please sign in again.'

export function AuthProvider({ children }: AuthProviderProps) {
  const queryClient = useQueryClient()
  const [user, setUser] = useState<AdminUser | null>(null)
  const [status, setStatus] = useState<AuthStatus>('loading')
  const [sessionExpiredMessage, setSessionExpiredMessage] = useState<string | null>(null)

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
      setStatus('unauthenticated')
    })

    return () => {
      registerUnauthorizedHandler(null)
    }
  }, [])

  const login = useCallback(
    async (payload: LoginPayload): Promise<AdminUser> => {
      const authenticatedUser = await loginAdmin(payload)
      setUser(authenticatedUser)
      setStatus('authenticated')
      setSessionExpiredMessage(null)
      await queryClient.invalidateQueries()
      return authenticatedUser
    },
    [queryClient],
  )

  const logout = useCallback(async (): Promise<void> => {
    try {
      await logoutAdmin()
    } finally {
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
      login,
      logout,
      refreshSession,
      clearSessionExpiredMessage,
    }),
    [
      user,
      status,
      sessionExpiredMessage,
      login,
      logout,
      refreshSession,
      clearSessionExpiredMessage,
    ],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
