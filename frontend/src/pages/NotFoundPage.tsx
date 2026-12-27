import { ArrowLeft } from 'lucide-react'
import { Link } from 'react-router'
import { Card } from '../components/ui'
import { useAuth } from '../hooks'

export function NotFoundPage() {
  const { isAuthenticated } = useAuth()
  const targetPath = isAuthenticated ? '/dashboard' : '/login'
  const targetLabel = isAuthenticated ? 'Back to dashboard' : 'Back to sign in'

  return (
    <div className="flex flex-1 items-center justify-center">
      <Card className="w-full max-w-md text-center">
        <p className="font-mono text-xs font-semibold uppercase tracking-widest text-accent">
          404
        </p>
        <h1 className="mt-2 text-2xl font-bold tracking-tight text-text-primary">
          Page not found
        </h1>
        <p className="mt-2 text-sm text-text-secondary">
          The route you requested does not exist in this application.
        </p>
        <div className="mt-6">
          <Link
            to={targetPath}
            className="inline-flex h-10 items-center justify-center gap-2 rounded-xl border border-border bg-surface px-4 text-sm font-medium text-text-primary shadow-surface-sm transition-colors hover:bg-surface-hover"
          >
            <ArrowLeft className="h-4 w-4" aria-hidden="true" />
            <span>{targetLabel}</span>
          </Link>
        </div>
      </Card>
    </div>
  )
}
