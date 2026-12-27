import { Navigate, Outlet, useLocation } from 'react-router'
import { SessionLoader } from '../components/ui'
import { useAuth } from '../hooks'

interface GuestLocationState {
  from?: {
    pathname?: string
  }
}

export function GuestRoute() {
  const { status, isAuthenticated } = useAuth()
  const location = useLocation()

  if (status === 'loading') {
    return <SessionLoader />
  }

  if (isAuthenticated) {
    const fromPath = (location.state as GuestLocationState | null)?.from?.pathname
    const destination =
      typeof fromPath === 'string' &&
      fromPath.startsWith('/') &&
      !fromPath.startsWith('//') &&
      fromPath !== '/login'
        ? fromPath
        : '/dashboard'

    return <Navigate to={destination} replace />
  }

  return <Outlet />
}
