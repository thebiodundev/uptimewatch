export const SUPPORTED_MAINTENANCE_TIMEZONES: ReadonlyArray<string> = [
  'UTC',
  'Africa/Lagos',
  'Europe/London',
  'Europe/Paris',
  'Europe/Berlin',
  'America/New_York',
  'America/Chicago',
  'America/Denver',
  'America/Los_Angeles',
  'Asia/Dubai',
  'Asia/Singapore',
  'Asia/Tokyo',
  'Australia/Sydney',
]

/**
 * Formats a Date into a `datetime-local` wall-clock string (`YYYY-MM-DDTHH:MM`)
 * in the specified IANA timezone (never using UTC `.toISOString()`).
 */
export function formatWallClockInTimeZone(date: Date, timeZone: string): string {
  try {
    const formatter = new Intl.DateTimeFormat('en-CA', {
      timeZone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
    })

    const parts = formatter.formatToParts(date)
    const lookup = (type: Intl.DateTimeFormatPartTypes): string =>
      parts.find((part) => part.type === type)?.value ?? '00'

    const hour = lookup('hour') === '24' ? '00' : lookup('hour')
    return `${lookup('year')}-${lookup('month')}-${lookup('day')}T${hour}:${lookup('minute')}`
  } catch {
    // Fallback to UTC wall-clock only if runtime rejects an unrecognized IANA zone
    const year = date.getUTCFullYear()
    const month = String(date.getUTCMonth() + 1).padStart(2, '0')
    const day = String(date.getUTCDate()).padStart(2, '0')
    const hour = String(date.getUTCHours()).padStart(2, '0')
    const minute = String(date.getUTCMinutes()).padStart(2, '0')
    return `${year}-${month}-${day}T${hour}:${minute}`
  }
}

/**
 * Returns the administrator's detected browser IANA timezone when available in our selector list,
 * otherwise defaults to UTC.
 */
export function getDefaultMaintenanceTimeZone(): string {
  try {
    const detected = Intl.DateTimeFormat().resolvedOptions().timeZone
    if (detected && SUPPORTED_MAINTENANCE_TIMEZONES.includes(detected)) {
      return detected
    }
  } catch {
    // Ignore Intl errors in restricted environments
  }

  return 'UTC'
}
