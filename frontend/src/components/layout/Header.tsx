import { Link } from 'react-router'
import { BrandLogo, ThemeToggle } from '../ui'

export function Header() {
  return (
    <header className="sticky top-0 z-10 border-b border-border bg-surface/90 backdrop-blur-sm">
      <div className="mx-auto flex h-16 w-full max-w-5xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <Link
          to="/"
          className="inline-flex items-center rounded-lg focus-visible:outline-2"
          aria-label="UptimeWatch Home"
        >
          <BrandLogo size="md" />
        </Link>

        <div className="flex items-center gap-3">
          <ThemeToggle />
        </div>
      </div>
    </header>
  )
}
