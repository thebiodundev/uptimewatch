import { Navigate, Outlet, useLocation } from 'react-router'
import { SessionLoader } from '../components/ui'
import { useAuth } from '../hooks'

export function ProtectedRoute() {
  const { status, isAuthenticated } = useAuth()
  const location = useLocation()

  if (status === 'loading') {
    return <SessionLoader />
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" replace state={{ from: location }} />
  }

  return <Outlet />
}
