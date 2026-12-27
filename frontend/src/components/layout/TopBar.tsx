import { ChevronRight, Menu } from 'lucide-react'
import { Fragment } from 'react'
import { Link, useLocation } from 'react-router'
import { getNavigationMeta } from '../../lib'
import { ThemeToggle } from '../ui'
import { AdminProfileMenu } from './AdminProfileMenu'

interface TopBarProps {
  onOpenMobileMenu: () => void
}

export function TopBar({ onOpenMobileMenu }: TopBarProps) {
  const { pathname } = useLocation()
  const { title, breadcrumbs } = getNavigationMeta(pathname)

  return (
    <header className="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-3 border-b border-border bg-surface/90 px-4 backdrop-blur-sm sm:px-6 lg:px-8">
      <div className="flex min-w-0 items-center gap-3">
        <button
          type="button"
          onClick={onOpenMobileMenu}
          aria-label="Open navigation menu"
          className="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-border bg-surface text-text-secondary shadow-surface-sm transition-colors hover:bg-surface-hover hover:text-text-primary lg:hidden"
        >
          <Menu className="h-4 w-4" aria-hidden="true" />
        </button>

        <div className="min-w-0">
          <nav
            aria-label="Breadcrumb"
            className="hidden items-center gap-1 text-xs text-text-muted sm:flex"
          >
            {breadcrumbs.map((crumb, index) => {
              const isLast = index === breadcrumbs.length - 1
              return (
                <Fragment key={`${crumb.label}-${index}`}>
                  {index > 0 && (
                    <ChevronRight className="h-3 w-3 shrink-0" aria-hidden="true" />
                  )}
                  {crumb.to && !isLast ? (
                    <Link
                      to={crumb.to}
                      className="truncate transition-colors hover:text-text-primary"
                    >
                      {crumb.label}
                    </Link>
                  ) : (
                    <span
                      className={isLast ? 'truncate text-text-secondary' : 'truncate'}
                    >
                      {crumb.label}
                    </span>
                  )}
                </Fragment>
              )
            })}
          </nav>
          <p className="truncate text-sm font-semibold tracking-tight text-text-primary sm:text-base">
            {title}
          </p>
        </div>
      </div>

      <div className="flex shrink-0 items-center gap-2 sm:gap-2.5">
        <ThemeToggle />
        <AdminProfileMenu />
      </div>
    </header>
  )
}
