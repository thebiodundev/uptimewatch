import { LogOut, User } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useAuth } from '../../hooks'
import { BrandLogo, Button, Spinner, ThemeToggle } from '../ui'

export function Header() {
  const { user, isAuthenticated, logout } = useAuth()
  const navigate = useNavigate()
  const [isLoggingOut, setIsLoggingOut] = useState(false)

  async function handleLogout() {
    if (isLoggingOut) {
      return
    }

    setIsLoggingOut(true)
    try {
      await logout()
      navigate('/login', { replace: true })
    } finally {
      setIsLoggingOut(false)
    }
  }

  return (
    <header className="sticky top-0 z-10 border-b border-border bg-surface/90 backdrop-blur-sm">
      <div className="mx-auto flex h-16 w-full max-w-5xl items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
        <Link
          to={isAuthenticated ? '/' : '/login'}
          className="inline-flex items-center rounded-lg focus-visible:outline-2"
          aria-label="UptimeWatch Home"
        >
          <BrandLogo size="md" />
        </Link>

        <div className="flex items-center gap-2 sm:gap-3">
          {isAuthenticated && user && (
            <>
              <div
                className="hidden items-center gap-2 rounded-lg border border-border bg-bg-subtle px-2.5 py-1.5 text-xs text-text-secondary md:inline-flex"
                title={user.email}
              >
                <User className="h-3.5 w-3.5 text-text-muted" aria-hidden="true" />
                <span className="max-w-44 truncate font-medium text-text-primary">
                  {user.name}
                </span>
              </div>

              <Button
                variant="secondary"
                size="sm"
                onClick={() => void handleLogout()}
                disabled={isLoggingOut}
                aria-label="Sign out"
              >
                {isLoggingOut ? (
                  <Spinner className="h-4 w-4 text-text-secondary" />
                ) : (
                  <LogOut className="h-4 w-4 text-text-secondary" aria-hidden="true" />
                )}
                <span>{isLoggingOut ? 'Signing out…' : 'Sign out'}</span>
              </Button>
            </>
          )}

          <ThemeToggle />
        </div>
      </div>
    </header>
  )
}
