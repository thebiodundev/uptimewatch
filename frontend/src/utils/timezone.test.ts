import { describe, expect, it } from 'vitest'
import { SUPPORTED_MAINTENANCE_TIMEZONES, formatWallClockInTimeZone } from './timezone'

describe('Maintenance timezone wall-clock formatting', () => {
  it('formats local wall-clock datetime-local values accurately across IANA timezones instead of UTC', () => {
    // 2026-06-15T13:00:00Z
    const summerUtc = new Date('2026-06-15T13:00:00.000Z')
    // 2026-01-15T13:00:00Z
    const winterUtc = new Date('2026-01-15T13:00:00.000Z')

    // Africa/Lagos (UTC+1 all year)
    expect(formatWallClockInTimeZone(summerUtc, 'Africa/Lagos')).toBe('2026-06-15T14:00')
    expect(formatWallClockInTimeZone(winterUtc, 'Africa/Lagos')).toBe('2026-01-15T14:00')

    // Europe/London (GMT UTC+0 in winter, BST UTC+1 in summer)
    expect(formatWallClockInTimeZone(winterUtc, 'Europe/London')).toBe('2026-01-15T13:00')
    expect(formatWallClockInTimeZone(summerUtc, 'Europe/London')).toBe('2026-06-15T14:00')

    // America/New_York (EST UTC-5 in winter, EDT UTC-4 in summer)
    expect(formatWallClockInTimeZone(winterUtc, 'America/New_York')).toBe(
      '2026-01-15T08:00',
    )
    expect(formatWallClockInTimeZone(summerUtc, 'America/New_York')).toBe(
      '2026-06-15T09:00',
    )

    // Asia/Dubai (GST UTC+4 all year)
    expect(formatWallClockInTimeZone(summerUtc, 'Asia/Dubai')).toBe('2026-06-15T17:00')
  })

  it('includes required production IANA timezones', () => {
    expect(SUPPORTED_MAINTENANCE_TIMEZONES).toContain('Africa/Lagos')
    expect(SUPPORTED_MAINTENANCE_TIMEZONES).toContain('Europe/London')
    expect(SUPPORTED_MAINTENANCE_TIMEZONES).toContain('America/New_York')
    expect(SUPPORTED_MAINTENANCE_TIMEZONES).toContain('Asia/Dubai')
  })
})
