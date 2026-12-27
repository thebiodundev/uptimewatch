import type { ValidationErrors } from '../types'

export const MONITOR_DEFAULTS = {
  checkInterval: 5,
  minCheckInterval: 1,
  maxCheckInterval: 60,
  timeout: 15,
  minTimeout: 1,
  maxTimeout: 60,
  expectedStatusCodes: ['200-399'],
} as const

export const STATUS_CODE_PRESETS: ReadonlyArray<{ label: string; value: string }> = [
  { label: '200–399 (Default)', value: '200-399' },
  { label: '200–299 (2xx only)', value: '200-299' },
  { label: '200 (OK only)', value: '200' },
]

const BLOCKED_HOSTS = new Set([
  'localhost',
  'localhost.localdomain',
  'ip6-localhost',
  'ip6-loopback',
  'broadcasthost',
  'metadata',
  'metadata.google.internal',
  'metadata.goog',
  'host.docker.internal',
  'gateway.docker.internal',
])

const BLOCKED_SUFFIXES = [
  '.localhost',
  '.local',
  '.localdomain',
  '.internal',
  '.home.arpa',
  '.lan',
  '.home',
  '.corp',
  '.intranet',
  '.private',
]

function isPrivateOrReservedIpv4(host: string): boolean {
  const parts = host.split('.')
  if (parts.length !== 4 || parts.some((part) => !/^\d+$/.test(part))) {
    return false
  }

  const octets = parts.map((part) => Number(part))
  if (octets.some((octet) => octet < 0 || octet > 255)) {
    return true
  }

  const [a, b, c] = octets
  return (
    a === 0 ||
    a === 10 ||
    (a === 100 && b >= 64 && b <= 127) ||
    a === 127 ||
    (a === 169 && b === 254) ||
    (a === 172 && b >= 16 && b <= 31) ||
    (a === 192 && b === 0 && (c === 0 || c === 2)) ||
    (a === 192 && b === 168) ||
    (a === 198 && (b === 18 || b === 19)) ||
    (a === 198 && b === 51 && c === 100) ||
    (a === 203 && b === 0 && c === 113) ||
    a >= 224
  )
}

export function validateMonitorUrl(rawUrl: string): string | null {
  const trimmed = rawUrl.trim()
  if (trimmed.length === 0) {
    return 'Website URL is required.'
  }

  if (trimmed.length > 2048) {
    return 'Website URL must be 2048 characters or fewer.'
  }

  if (/[\s\\]/.test(trimmed)) {
    return 'Website URL cannot contain spaces or backslashes.'
  }

  let parsed: URL
  try {
    parsed = new URL(trimmed)
  } catch {
    return 'Enter a valid HTTP or HTTPS URL (for example, https://example.com).'
  }

  if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
    return 'Only HTTP and HTTPS URLs are allowed.'
  }

  if (parsed.username || parsed.password) {
    return 'URLs with embedded credentials are not allowed.'
  }

  if (parsed.port && parsed.port !== '80' && parsed.port !== '443') {
    return 'Only standard HTTP (80) and HTTPS (443) ports are allowed.'
  }

  const host = parsed.hostname
    .toLowerCase()
    .replace(/^\[|\]$/g, '')
    .replace(/\.+$/, '')
  if (!host) {
    return 'Enter a valid public hostname.'
  }

  if (BLOCKED_HOSTS.has(host) || BLOCKED_SUFFIXES.some((s) => host.endsWith(s))) {
    return 'Localhost and internal network hostnames are not allowed.'
  }

  if (host.includes(':')) {
    if (
      host === '::' ||
      host === '::1' ||
      host.startsWith('fe8') ||
      host.startsWith('fe9') ||
      host.startsWith('fea') ||
      host.startsWith('feb') ||
      host.startsWith('fc') ||
      host.startsWith('fd') ||
      host.startsWith('ff') ||
      host.includes('127.')
    ) {
      return 'Private, loopback, link-local, or reserved IP addresses are not allowed.'
    }
    return null
  }

  if (/^(0x[0-9a-f]+|\d+)$/i.test(host)) {
    return 'Numeric or obfuscated IP hostnames are not allowed.'
  }

  if (/^\d+\.\d+\.\d+\.\d+$/.test(host)) {
    if (isPrivateOrReservedIpv4(host)) {
      return 'Private, loopback, link-local, or reserved IP addresses are not allowed.'
    }
    return null
  }

  if (!host.includes('.')) {
    return 'Enter a valid public domain hostname.'
  }

  return null
}

export function parseExpectedStatusCodes(input: string): {
  codes: string[]
  error: string | null
} {
  const entries = input
    .split(',')
    .map((item) => item.trim())
    .filter((item) => item.length > 0)

  if (entries.length === 0) {
    return {
      codes: [],
      error: 'Enter at least one HTTP status code or range (e.g. 200-399).',
    }
  }

  if (entries.length > 20) {
    return {
      codes: [],
      error: 'At most 20 expected status code entries are allowed.',
    }
  }

  const normalized: string[] = []

  for (const entry of entries) {
    const singleMatch = /^(\d{3})$/.exec(entry)
    if (singleMatch) {
      const code = Number(singleMatch[1])
      if (code < 100 || code > 599) {
        return {
          codes: [],
          error: `HTTP status code ${entry} must be between 100 and 599.`,
        }
      }
      normalized.push(entry)
      continue
    }

    const rangeMatch = /^(\d{3})-(\d{3})$/.exec(entry)
    if (rangeMatch) {
      const start = Number(rangeMatch[1])
      const end = Number(rangeMatch[2])
      if (start < 100 || end > 599 || start > end) {
        return {
          codes: [],
          error: `Status code range ${entry} must stay within 100–599.`,
        }
      }
      normalized.push(entry)
      continue
    }

    return {
      codes: [],
      error: `Invalid status code "${entry}". Use a 3-digit code (200) or range (200-399).`,
    }
  }

  return {
    codes: Array.from(new Set(normalized)),
    error: null,
  }
}

export function validateMonitorForm(values: {
  name: string
  url: string
  description: string
  checkInterval: string
  timeout: string
  expectedStatusCodesInput: string
}): {
  errors: ValidationErrors
  parsedCodes: string[]
} {
  const errors: ValidationErrors = {}

  const trimmedName = values.name.trim()
  if (trimmedName.length === 0) {
    errors.name = ['Website name is required.']
  } else if (trimmedName.length > 120) {
    errors.name = ['Website name must be 120 characters or fewer.']
  }

  const urlError = validateMonitorUrl(values.url)
  if (urlError) {
    errors.url = [urlError]
  }

  if (values.description.trim().length > 1000) {
    errors.description = ['Description must be 1000 characters or fewer.']
  }

  const interval = Number(values.checkInterval)
  if (
    !Number.isInteger(interval) ||
    interval < MONITOR_DEFAULTS.minCheckInterval ||
    interval > MONITOR_DEFAULTS.maxCheckInterval
  ) {
    errors.check_interval = [
      `Check interval must be between ${MONITOR_DEFAULTS.minCheckInterval} and ${MONITOR_DEFAULTS.maxCheckInterval} minutes.`,
    ]
  }

  const timeout = Number(values.timeout)
  if (
    !Number.isInteger(timeout) ||
    timeout < MONITOR_DEFAULTS.minTimeout ||
    timeout > MONITOR_DEFAULTS.maxTimeout
  ) {
    errors.timeout = [
      `Request timeout must be between ${MONITOR_DEFAULTS.minTimeout} and ${MONITOR_DEFAULTS.maxTimeout} seconds.`,
    ]
  }

  const parsed = parseExpectedStatusCodes(values.expectedStatusCodesInput)
  if (parsed.error) {
    errors.expected_status_codes = [parsed.error]
  }

  return { errors, parsedCodes: parsed.codes }
}

export function formatExpectedStatusCodes(codes: string[]): string {
  if (!codes || codes.length === 0) {
    return '200–399'
  }
  return codes.map((code) => code.replace('-', '–')).join(', ')
}

export function formatMonitorDate(isoDate: string | null): string {
  if (!isoDate) {
    return '—'
  }

  const date = new Date(isoDate)
  if (Number.isNaN(date.getTime())) {
    return '—'
  }

  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  }).format(date)
}

export function formatDateTime(isoDate: string | null | undefined): string {
  if (!isoDate) {
    return '—'
  }

  const date = new Date(isoDate)
  if (Number.isNaN(date.getTime())) {
    return isoDate
  }

  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  }).format(date)
}

export function formatRelativeTimestamp(isoDate: string | null | undefined): string {
  if (!isoDate) {
    return 'Not checked yet'
  }

  const date = new Date(isoDate)
  if (Number.isNaN(date.getTime())) {
    return isoDate
  }

  const diffSeconds = Math.floor((Date.now() - date.getTime()) / 1000)

  if (diffSeconds < 0) {
    return formatDateTime(isoDate)
  }
  if (diffSeconds < 45) {
    return 'Just now'
  }
  if (diffSeconds < 3600) {
    const mins = Math.floor(diffSeconds / 60)
    return `${mins}m ago`
  }
  if (diffSeconds < 86400) {
    const hours = Math.floor(diffSeconds / 3600)
    return `${hours}h ago`
  }

  return formatDateTime(isoDate)
}

export function formatDurationSeconds(seconds: number): string {
  if (!Number.isFinite(seconds) || seconds < 0) {
    return '0s'
  }

  const total = Math.floor(seconds)
  if (total < 60) {
    return `${total}s`
  }

  const days = Math.floor(total / 86400)
  const hours = Math.floor((total % 86400) / 3600)
  const minutes = Math.floor((total % 3600) / 60)
  const secs = total % 60

  if (days > 0) {
    return hours > 0 ? `${days}d ${hours}h` : `${days}d`
  }
  if (hours > 0) {
    return minutes > 0 ? `${hours}h ${minutes}m` : `${hours}h`
  }
  return secs > 0 ? `${minutes}m ${secs}s` : `${minutes}m`
}
