export {
  API_BASE_URL,
  apiClient,
  registerUnauthorizedHandler,
  sanctumClient,
} from './apiClient'
export { AuthContext } from './authContext'
export {
  DASHBOARD_NAV_ITEMS,
  getNavigationMeta,
  type BreadcrumbItem,
  type DashboardNavItem,
} from './navigation'
export { createQueryClient, queryClient } from './queryClient'
export {
  THEME_STORAGE_KEY,
  applyThemeToDocument,
  getStoredTheme,
  getSystemTheme,
  isThemeMode,
  resolveInitialTheme,
  saveThemePreference,
} from './theme'
export { ThemeContext } from './themeContext'
