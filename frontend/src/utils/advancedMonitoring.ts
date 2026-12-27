export function getAdvancedStatusBadgeClass(status: string): string {
  switch (status) {
    case 'valid':
    case 'active':
    case 'matched':
    case 'resolved':
      return 'border-status-ok-border bg-status-ok-bg text-status-ok'
    case 'expiring_soon':
    case 'changed':
    case 'warning':
      return 'border-status-pending-border bg-status-pending-bg text-status-pending'
    case 'expired':
    case 'invalid':
    case 'missing':
    case 'failed':
    case 'error':
    case 'critical':
    case 'open':
      return 'border-status-error-border bg-status-error-bg text-status-error'
    default:
      return 'border-border bg-bg-subtle text-text-muted'
  }
}

export function formatAdvancedStatusLabel(status: string): string {
  return status.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
}

export function formatShortDateTime(iso: string | null | undefined): string {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return '—'
  return date.toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}
