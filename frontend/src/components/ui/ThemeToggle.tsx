import { Moon, Sun } from 'lucide-react'
import { useTheme } from '../../hooks'
import { Button } from './Button'

export function ThemeToggle() {
  const { theme, toggleTheme } = useTheme()
  const isDark = theme === 'dark'
  const nextLabel = isDark ? 'Switch to light mode' : 'Switch to dark mode'

  return (
    <Button
      variant="secondary"
      size="sm"
      onClick={toggleTheme}
      aria-label={nextLabel}
      title={nextLabel}
      aria-pressed={isDark}
    >
      {isDark ? (
        <Sun className="h-4 w-4 text-text-secondary" aria-hidden="true" />
      ) : (
        <Moon className="h-4 w-4 text-text-secondary" aria-hidden="true" />
      )}
      <span className="hidden sm:inline">{isDark ? 'Light' : 'Dark'}</span>
    </Button>
  )
}
