import {
  AlertCircle,
  AlertTriangle,
  ArrowDown,
  ArrowLeft,
  ArrowUp,
  CalendarClock,
  CheckCircle2,
  ExternalLink,
  Eye,
  EyeOff,
  ImagePlus,
  Layers,
  Palette,
  Plus,
  Save,
  Trash2,
  X,
} from 'lucide-react'
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router'
import {
  Badge,
  Button,
  Card,
  EmptyState,
  ErrorState,
  Skeleton,
  Spinner,
} from '../components/ui'
import {
  useHeartbeats,
  useIncidents,
  useMaintenanceWindows,
  useMonitors,
  useStatusPage,
  useStatusPageMutations,
} from '../hooks'
import type {
  AdminStatusPageGroup,
  AdminStatusPageService,
  IncidentRecord,
  IncidentUpdateStatus,
} from '../types'
import {
  SUPPORTED_MAINTENANCE_TIMEZONES,
  cn,
  formatApiError,
  formatDateTime,
  formatWallClockInTimeZone,
  getDefaultMaintenanceTimeZone,
} from '../utils'

type ManageTab = 'services' | 'branding' | 'incidents' | 'maintenance'

function defaultMaintenanceWallClock(hoursFromNow: number, timeZone: string): string {
  const target = new Date(Date.now() + hoursFromNow * 3_600_000)
  return formatWallClockInTimeZone(target, timeZone)
}

export function StatusPageManagePage() {
  const { id } = useParams<{ id: string }>()
  const pageId = id && /^\d+$/.test(id) ? Number(id) : null
  const [activeTab, setActiveTab] = useState<ManageTab>('services')
  const [feedback, setFeedback] = useState<{
    tone: 'ok' | 'error'
    message: string
  } | null>(null)

  const pageQuery = useStatusPage(pageId)
  const monitorsQuery = useMonitors({ page: 1, perPage: 50, status: 'all' })
  const heartbeatsQuery = useHeartbeats({ page: 1, perPage: 50, status: 'all' })
  const maintenanceQuery = useMaintenanceWindows(pageId)
  const incidentsQuery = useIncidents({ page: 1, perPage: 30 })
  const mutations = useStatusPageMutations()

  const statusPage = pageQuery.data?.data
  const groups = statusPage?.groups ?? []
  const allServices = groups.flatMap((group) => group.services)
  const assignedMonitorIds = new Set(
    allServices.map((svc) => svc.monitor_id).filter((v): v is number => v !== null),
  )
  const assignedHeartbeatIds = new Set(
    allServices
      .map((svc) => svc.heartbeat_monitor_id ?? null)
      .filter((v): v is number => v !== null),
  )
  const availableMonitors = (monitorsQuery.data?.data ?? []).filter(
    (m) => !assignedMonitorIds.has(m.id),
  )
  const availableHeartbeats = (heartbeatsQuery.data?.data ?? []).filter(
    (hb) => !assignedHeartbeatIds.has(hb.id),
  )
  const hasAssignableTargets =
    availableMonitors.length > 0 || availableHeartbeats.length > 0

  // Branding form state
  const [name, setName] = useState('')
  const [slug, setSlug] = useState('')
  const [orgName, setOrgName] = useState('')
  const [description, setDescription] = useState('')
  const [primaryColor, setPrimaryColor] = useState('#10B981')
  const [accentColor, setAccentColor] = useState('#059669')
  const [seoTitle, setSeoTitle] = useState('')
  const [seoDescription, setSeoDescription] = useState('')
  const [isPublic, setIsPublic] = useState(true)
  const logoInputRef = useRef<HTMLInputElement | null>(null)

  useEffect(() => {
    if (!statusPage) {
      return
    }
    setName(statusPage.name)
    setSlug(statusPage.slug)
    setOrgName(statusPage.organization_name ?? '')
    setDescription(statusPage.description ?? '')
    setPrimaryColor(statusPage.brand_primary_color || '#10B981')
    setAccentColor(statusPage.brand_accent_color || '#059669')
    setSeoTitle(statusPage.seo_title ?? '')
    setSeoDescription(statusPage.seo_description ?? '')
    setIsPublic(statusPage.is_public)
  }, [statusPage])

  // New group form state
  const [newGroupName, setNewGroupName] = useState('')
  const [newGroupDesc, setNewGroupDesc] = useState('')

  // Assign monitor form state (per group)
  const [assignMonitorId, setAssignMonitorId] = useState<string>('')
  const [assignDisplayName, setAssignDisplayName] = useState('')
  const [assignGroupId, setAssignGroupId] = useState<string>('')

  // Public Incident creation form state
  const [incMonitorId, setIncMonitorId] = useState('')
  const [incTitle, setIncTitle] = useState('')
  const [incDesc, setIncDesc] = useState('')
  const [updateDrafts, setUpdateDrafts] = useState<
    Record<number, { status: IncidentUpdateStatus; message: string }>
  >({})
  const [publicEdits, setPublicEdits] = useState<
    Record<
      number,
      {
        is_public: boolean
        public_title: string
        public_description: string
        public_resolution_message: string
      }
    >
  >({})

  // Maintenance form state (initialized in administrator's local IANA wall-clock time;
  // changing the timezone dropdown preserves the user's intended wall-clock digits)
  const [editingMaintId, setEditingMaintId] = useState<number | null>(null)
  const [maintTimezone, setMaintTimezone] = useState(() =>
    getDefaultMaintenanceTimeZone(),
  )
  const [maintTitle, setMaintTitle] = useState('')
  const [maintDesc, setMaintDesc] = useState('')
  const [maintStart, setMaintStart] = useState(() =>
    defaultMaintenanceWallClock(1, getDefaultMaintenanceTimeZone()),
  )
  const [maintEnd, setMaintEnd] = useState(() =>
    defaultMaintenanceWallClock(3, getDefaultMaintenanceTimeZone()),
  )
  const [maintServiceIds, setMaintServiceIds] = useState<number[]>([])

  if (pageId === null) {
    return (
      <ErrorState
        title="Invalid status page"
        message="The requested status page ID is not valid."
      />
    )
  }

  if (pageQuery.isError) {
    return (
      <ErrorState
        title="Unable to load status page"
        message={formatApiError(pageQuery.error)}
        onRetry={() => void pageQuery.refetch()}
        isRetrying={pageQuery.isFetching}
      />
    )
  }

  if (pageQuery.isPending || !statusPage) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-8 w-56" />
        <Skeleton className="h-64 w-full rounded-2xl" />
      </div>
    )
  }

  async function handleTogglePublish() {
    if (!statusPage) return
    setFeedback(null)
    try {
      const res = statusPage.is_published
        ? await mutations.unpublishPage.mutateAsync(statusPage.id)
        : await mutations.publishPage.mutateAsync(statusPage.id)
      setFeedback({ tone: 'ok', message: res.message || 'Publication state updated.' })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleSaveBranding(event: FormEvent) {
    event.preventDefault()
    if (!statusPage) return
    setFeedback(null)
    try {
      const res = await mutations.updatePage.mutateAsync({
        id: statusPage.id,
        payload: {
          name: name.trim(),
          slug: slug.trim().toLowerCase(),
          organization_name: orgName.trim() || null,
          description: description.trim() || null,
          brand_primary_color: primaryColor.toUpperCase(),
          brand_accent_color: accentColor.toUpperCase(),
          seo_title: seoTitle.trim() || null,
          seo_description: seoDescription.trim() || null,
          is_public: isPublic,
          is_published: statusPage.is_published,
        },
      })
      setFeedback({ tone: 'ok', message: res.message || 'Branding saved.' })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleLogoSelected(file: File | null) {
    if (!file || !statusPage) return
    setFeedback(null)
    try {
      const res = await mutations.uploadLogo.mutateAsync({ id: statusPage.id, file })
      setFeedback({ tone: 'ok', message: res.message || 'Logo uploaded.' })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleCreateGroup(event: FormEvent) {
    event.preventDefault()
    if (!statusPage || !newGroupName.trim()) return
    setFeedback(null)
    try {
      const res = await mutations.createGroup.mutateAsync({
        statusPageId: statusPage.id,
        payload: {
          name: newGroupName.trim(),
          description: newGroupDesc.trim() || null,
        },
      })
      setNewGroupName('')
      setNewGroupDesc('')
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleMoveGroup(group: AdminStatusPageGroup, direction: -1 | 1) {
    if (!statusPage) return
    const nextOrder = Math.max(0, group.display_order + direction)
    try {
      await mutations.updateGroup.mutateAsync({
        statusPageId: statusPage.id,
        groupId: group.id,
        payload: {
          name: group.name,
          description: group.description,
          display_order: nextOrder,
          is_visible: group.is_visible,
        },
      })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleAssignMonitor(event: FormEvent) {
    event.preventDefault()
    if (!statusPage) return
    const targetGroupId = Number(assignGroupId || groups[0]?.id)
    const defaultSelection = availableMonitors[0]
      ? `monitor:${availableMonitors[0].id}`
      : availableHeartbeats[0]
        ? `heartbeat:${availableHeartbeats[0].id}`
        : ''
    const selection = assignMonitorId || defaultSelection
    if (!targetGroupId || !selection) return

    const [kind, rawId] = selection.split(':')
    const numericId = Number(rawId)
    if (!numericId) return

    setFeedback(null)
    try {
      const res = await mutations.assignService.mutateAsync({
        statusPageId: statusPage.id,
        groupId: targetGroupId,
        payload: {
          ...(kind === 'heartbeat'
            ? { heartbeat_monitor_id: numericId }
            : { monitor_id: numericId }),
          display_name: assignDisplayName.trim() || null,
          is_visible: true,
        },
      })
      setAssignMonitorId('')
      setAssignDisplayName('')
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleToggleServiceVisibility(service: AdminStatusPageService) {
    if (!statusPage) return
    setFeedback(null)
    try {
      const res = await mutations.updateService.mutateAsync({
        statusPageId: statusPage.id,
        serviceId: service.id,
        payload: { is_visible: !service.is_visible },
      })
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleCreatePublicIncident(event: FormEvent) {
    event.preventDefault()
    const monitorId = Number(incMonitorId || allServices[0]?.monitor_id)
    if (!monitorId || !incTitle.trim()) return

    setFeedback(null)
    try {
      const res = await mutations.createIncident.mutateAsync({
        monitor_id: monitorId,
        public_title: incTitle.trim(),
        public_description: incDesc.trim() || null,
        is_public: true,
        initial_update_status: 'investigating',
      })
      setIncTitle('')
      setIncDesc('')
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  function getPublicEditState(incident: IncidentRecord) {
    return (
      publicEdits[incident.id] ?? {
        is_public: Boolean(incident.is_public),
        public_title: incident.public_title ?? incident.title,
        public_description: incident.public_description ?? '',
        public_resolution_message: incident.public_resolution_message ?? '',
      }
    )
  }

  async function handleSaveIncidentPublic(incident: IncidentRecord) {
    const state = getPublicEditState(incident)
    setFeedback(null)
    try {
      const res = await mutations.updateIncidentPublic.mutateAsync({
        incidentId: incident.id,
        payload: {
          is_public: state.is_public,
          public_title: state.public_title.trim() || null,
          public_description: state.public_description.trim() || null,
          public_resolution_message: state.public_resolution_message.trim() || null,
        },
      })
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handlePostIncidentUpdate(incident: IncidentRecord) {
    const draft = updateDrafts[incident.id] ?? { status: 'update', message: '' }
    if (!draft.message.trim()) return
    setFeedback(null)
    try {
      const res = await mutations.postIncidentUpdate.mutateAsync({
        incidentId: incident.id,
        payload: {
          status: draft.status,
          message: draft.message.trim(),
          is_public: true,
          resolve_incident: draft.status === 'resolved',
        },
      })
      setUpdateDrafts((prev) => ({
        ...prev,
        [incident.id]: { status: 'update', message: '' },
      }))
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  async function handleSaveMaintenance(event: FormEvent) {
    event.preventDefault()
    if (!statusPage || !maintTitle.trim()) return
    setFeedback(null)
    try {
      const payload = {
        title: maintTitle.trim(),
        description: maintDesc.trim() || null,
        scheduled_start_at: maintStart,
        scheduled_end_at: maintEnd,
        timezone: maintTimezone,
        is_public: true,
        service_ids: maintServiceIds,
      }

      const res =
        editingMaintId !== null
          ? await mutations.updateMaintenance.mutateAsync({
              statusPageId: statusPage.id,
              maintenanceId: editingMaintId,
              payload,
            })
          : await mutations.createMaintenance.mutateAsync({
              statusPageId: statusPage.id,
              payload,
            })

      setEditingMaintId(null)
      setMaintTitle('')
      setMaintDesc('')
      setMaintServiceIds([])
      setFeedback({ tone: 'ok', message: res.message })
    } catch (err: unknown) {
      setFeedback({ tone: 'error', message: formatApiError(err) })
    }
  }

  // Filter incidents to website or heartbeat monitors assigned to this status page
  const pageIncidents = (incidentsQuery.data?.data ?? []).filter(
    (inc) =>
      (inc.monitor_id !== null && assignedMonitorIds.has(inc.monitor_id)) ||
      (inc.heartbeat_monitor_id != null &&
        assignedHeartbeatIds.has(inc.heartbeat_monitor_id)),
  )

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <Link
            to="/status-pages"
            className="inline-flex items-center gap-1.5 text-xs font-medium text-text-secondary hover:text-text-primary"
          >
            <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Back to Status Pages</span>
          </Link>

          <div className="mt-2 flex flex-wrap items-center gap-2.5">
            <h1 className="text-2xl font-bold tracking-tight text-text-primary">
              {statusPage.name}
            </h1>
            <Badge tone={statusPage.is_published ? 'ok' : 'neutral'} showDot>
              {statusPage.is_published ? 'Published' : 'Draft'}
            </Badge>
          </div>
          <p className="mt-0.5 font-mono text-xs text-text-muted">
            {statusPage.public_path}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Link
            to={`/status-pages/${statusPage.id}/preview`}
            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 text-xs font-medium text-text-primary hover:bg-surface-hover"
          >
            <Eye className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Preview</span>
          </Link>

          {statusPage.is_published && statusPage.is_public && (
            <a
              href={statusPage.public_path}
              target="_blank"
              rel="noreferrer"
              className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 text-xs font-medium text-text-primary hover:bg-surface-hover"
            >
              <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Open Public Page</span>
            </a>
          )}

          <Button
            variant={statusPage.is_published ? 'secondary' : 'primary'}
            size="sm"
            onClick={() => void handleTogglePublish()}
            disabled={
              mutations.publishPage.isPending || mutations.unpublishPage.isPending
            }
          >
            <span>{statusPage.is_published ? 'Unpublish' : 'Publish Page'}</span>
          </Button>
        </div>
      </div>

      {feedback && (
        <div
          role={feedback.tone === 'error' ? 'alert' : 'status'}
          className={cn(
            'flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
            feedback.tone === 'ok'
              ? 'border-status-ok-border bg-status-ok-bg text-status-ok'
              : 'border-status-error-border bg-status-error-bg text-status-error',
          )}
        >
          <div className="flex items-start gap-2.5">
            {feedback.tone === 'ok' ? (
              <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            ) : (
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            )}
            <span>{feedback.message}</span>
          </div>
          <button
            type="button"
            onClick={() => setFeedback(null)}
            aria-label="Dismiss message"
            className="shrink-0 cursor-pointer rounded-md p-0.5 opacity-75 hover:opacity-100"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
      )}

      {/* Section Tabs */}
      <div
        role="tablist"
        aria-label="Status page configuration sections"
        className="flex flex-wrap gap-1.5 rounded-xl border border-border bg-surface p-1.5"
      >
        {(
          [
            { id: 'services', label: 'Services & Groups', icon: Layers },
            { id: 'branding', label: 'Branding & Settings', icon: Palette },
            { id: 'incidents', label: 'Public Incidents', icon: AlertTriangle },
            { id: 'maintenance', label: 'Maintenance', icon: CalendarClock },
          ] as const
        ).map((tab) => {
          const Icon = tab.icon
          const active = activeTab === tab.id
          return (
            <button
              key={tab.id}
              type="button"
              role="tab"
              aria-selected={active}
              onClick={() => setActiveTab(tab.id)}
              className={cn(
                'inline-flex cursor-pointer items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-medium transition-colors',
                active
                  ? 'bg-accent text-accent-contrast shadow-sm'
                  : 'text-text-secondary hover:bg-surface-hover hover:text-text-primary',
              )}
            >
              <Icon className="h-3.5 w-3.5" aria-hidden="true" />
              <span>{tab.label}</span>
            </button>
          )
        })}
      </div>

      {/* TAB 1: SERVICES & GROUPS */}
      {activeTab === 'services' && (
        <div className="space-y-5">
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <Card className="p-5">
              <h2 className="text-sm font-semibold text-text-primary">
                Add Service Group
              </h2>
              <form
                onSubmit={(event) => void handleCreateGroup(event)}
                className="mt-3 space-y-3"
              >
                <input
                  type="text"
                  required
                  value={newGroupName}
                  onChange={(event) => setNewGroupName(event.target.value)}
                  placeholder="e.g. Core API, Web Applications"
                  aria-label="Service group name"
                  className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
                />
                <input
                  type="text"
                  value={newGroupDesc}
                  onChange={(event) => setNewGroupDesc(event.target.value)}
                  placeholder="Optional description shown on public page"
                  aria-label="Service group description"
                  className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
                />
                <Button
                  type="submit"
                  variant="primary"
                  size="sm"
                  disabled={mutations.createGroup.isPending || !newGroupName.trim()}
                >
                  <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Add Group</span>
                </Button>
              </form>
            </Card>

            <Card className="p-5">
              <h2 className="text-sm font-semibold text-text-primary">
                Assign Monitor or Heartbeat to Group
              </h2>
              {groups.length === 0 ? (
                <p className="mt-2 text-xs text-text-muted">
                  Create a service group first before assigning monitors or heartbeats.
                </p>
              ) : !hasAssignableTargets ? (
                <p className="mt-2 text-xs text-text-muted">
                  All existing monitors and heartbeats are already assigned (or create new
                  ones on the{' '}
                  <Link to="/monitors" className="text-accent underline">
                    Monitors
                  </Link>{' '}
                  or{' '}
                  <Link to="/heartbeats" className="text-accent underline">
                    Heartbeats
                  </Link>{' '}
                  pages).
                </p>
              ) : (
                <form
                  onSubmit={(event) => void handleAssignMonitor(event)}
                  className="mt-3 space-y-3"
                >
                  <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <select
                      aria-label="Select service group"
                      value={assignGroupId || String(groups[0]?.id ?? '')}
                      onChange={(event) => setAssignGroupId(event.target.value)}
                      className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs text-text-primary"
                    >
                      {groups.map((g) => (
                        <option key={g.id} value={g.id}>
                          {g.name}
                        </option>
                      ))}
                    </select>

                    <select
                      aria-label="Select monitor to assign"
                      value={
                        assignMonitorId ||
                        (availableMonitors[0]
                          ? `monitor:${availableMonitors[0].id}`
                          : availableHeartbeats[0]
                            ? `heartbeat:${availableHeartbeats[0].id}`
                            : '')
                      }
                      onChange={(event) => setAssignMonitorId(event.target.value)}
                      className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs text-text-primary"
                    >
                      {availableMonitors.length > 0 && (
                        <optgroup label="Website Monitors">
                          {availableMonitors.map((m) => (
                            <option key={`monitor-${m.id}`} value={`monitor:${m.id}`}>
                              {m.name}
                            </option>
                          ))}
                        </optgroup>
                      )}
                      {availableHeartbeats.length > 0 && (
                        <optgroup label="External Heartbeats">
                          {availableHeartbeats.map((hb) => (
                            <option
                              key={`heartbeat-${hb.id}`}
                              value={`heartbeat:${hb.id}`}
                            >
                              {hb.name} (Heartbeat)
                            </option>
                          ))}
                        </optgroup>
                      )}
                    </select>
                  </div>

                  <input
                    type="text"
                    value={assignDisplayName}
                    onChange={(event) => setAssignDisplayName(event.target.value)}
                    placeholder="Optional public display name (defaults to monitor name)"
                    aria-label="Public display name"
                    className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary focus:border-accent focus:bg-surface"
                  />

                  <Button
                    type="submit"
                    variant="secondary"
                    size="sm"
                    disabled={mutations.assignService.isPending}
                  >
                    <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Assign Monitor</span>
                  </Button>
                </form>
              )}
            </Card>
          </div>

          {groups.length === 0 ? (
            <Card className="p-6">
              <EmptyState
                compact
                icon={Layers}
                title="No service groups yet"
                description="Add at least one service group and assign monitors to expose them on this status page."
              />
            </Card>
          ) : (
            <div className="space-y-4">
              {groups.map((group) => (
                <Card key={group.id} padded={false} className="overflow-hidden">
                  <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-bg-subtle/60 px-5 py-3.5">
                    <div>
                      <h3 className="text-sm font-semibold text-text-primary">
                        {group.name}
                      </h3>
                      {group.description && (
                        <p className="text-xs text-text-muted">{group.description}</p>
                      )}
                    </div>
                    <div className="flex items-center gap-1">
                      <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Move ${group.name} up`}
                        onClick={() => void handleMoveGroup(group, -1)}
                      >
                        <ArrowUp className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                      <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Move ${group.name} down`}
                        onClick={() => void handleMoveGroup(group, 1)}
                      >
                        <ArrowDown className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                      <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Delete group ${group.name}`}
                        onClick={() =>
                          void mutations.deleteGroup.mutateAsync({
                            statusPageId: statusPage.id,
                            groupId: group.id,
                          })
                        }
                        className="text-status-error hover:bg-status-error-bg"
                      >
                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                    </div>
                  </div>

                  {group.services.length === 0 ? (
                    <p className="px-5 py-4 text-xs text-text-muted">
                      No monitors assigned to this group yet.
                    </p>
                  ) : (
                    <ul className="divide-y divide-border">
                      {group.services.map((svc) => (
                        <li
                          key={svc.id}
                          className="flex flex-wrap items-center justify-between gap-3 px-5 py-3"
                        >
                          <div className="min-w-0">
                            <div className="flex items-center gap-2">
                              <span className="text-sm font-medium text-text-primary">
                                {svc.public_name}
                              </span>
                              <Badge tone={svc.is_visible ? 'ok' : 'neutral'}>
                                {svc.is_visible ? 'Public' : 'Hidden'}
                              </Badge>
                            </div>
                            {svc.monitor && (
                              <p className="text-xs text-text-muted">
                                Monitor: {svc.monitor.name} (private URL never exposed
                                publicly)
                              </p>
                            )}
                            {svc.heartbeat_monitor && (
                              <p className="text-xs text-text-muted">
                                External Heartbeat: {svc.heartbeat_monitor.name} (secret
                                token never exposed publicly)
                              </p>
                            )}
                          </div>

                          <div className="flex items-center gap-1.5">
                            <Button
                              variant="secondary"
                              size="sm"
                              onClick={() => void handleToggleServiceVisibility(svc)}
                            >
                              {svc.is_visible ? (
                                <EyeOff className="h-3.5 w-3.5" aria-hidden="true" />
                              ) : (
                                <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                              )}
                              <span>{svc.is_visible ? 'Hide' : 'Show'}</span>
                            </Button>

                            <Button
                              variant="ghost"
                              size="sm"
                              aria-label={`Remove ${svc.public_name}`}
                              onClick={() =>
                                void mutations.removeService.mutateAsync({
                                  statusPageId: statusPage.id,
                                  serviceId: svc.id,
                                })
                              }
                              className="text-status-error hover:bg-status-error-bg"
                            >
                              <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            </Button>
                          </div>
                        </li>
                      ))}
                    </ul>
                  )}
                </Card>
              ))}
            </div>
          )}
        </div>
      )}

      {/* TAB 2: BRANDING & SETTINGS */}
      {activeTab === 'branding' && (
        <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
          <Card className="p-5 lg:col-span-2">
            <h2 className="text-sm font-semibold text-text-primary">
              Page Identity, Colors &amp; SEO
            </h2>
            <form
              onSubmit={(event) => void handleSaveBranding(event)}
              className="mt-4 space-y-4"
            >
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label
                    htmlFor="edit-sp-name"
                    className="mb-1 block text-xs font-medium text-text-primary"
                  >
                    Page name
                  </label>
                  <input
                    id="edit-sp-name"
                    type="text"
                    required
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary"
                  />
                </div>
                <div>
                  <label
                    htmlFor="edit-sp-slug"
                    className="mb-1 block text-xs font-medium text-text-primary"
                  >
                    Slug
                  </label>
                  <input
                    id="edit-sp-slug"
                    type="text"
                    required
                    value={slug}
                    onChange={(event) => setSlug(event.target.value.toLowerCase())}
                    className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 font-mono text-sm text-text-primary"
                  />
                </div>
              </div>

              <div>
                <label
                  htmlFor="edit-sp-org"
                  className="mb-1 block text-xs font-medium text-text-primary"
                >
                  Organization name
                </label>
                <input
                  id="edit-sp-org"
                  type="text"
                  value={orgName}
                  onChange={(event) => setOrgName(event.target.value)}
                  className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary"
                />
              </div>

              <div>
                <label
                  htmlFor="edit-sp-desc"
                  className="mb-1 block text-xs font-medium text-text-primary"
                >
                  Description
                </label>
                <textarea
                  id="edit-sp-desc"
                  rows={2}
                  value={description}
                  onChange={(event) => setDescription(event.target.value)}
                  className="w-full rounded-lg border border-border bg-bg-subtle px-3 py-2 text-sm text-text-primary"
                />
              </div>

              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label
                    htmlFor="edit-sp-primary"
                    className="mb-1 block text-xs font-medium text-text-primary"
                  >
                    Primary hex color
                  </label>
                  <div className="flex gap-2">
                    <input
                      type="color"
                      value={
                        /^#[0-9A-Fa-f]{6}$/.test(primaryColor) ? primaryColor : '#10B981'
                      }
                      onChange={(event) =>
                        setPrimaryColor(event.target.value.toUpperCase())
                      }
                      className="h-9 w-11 cursor-pointer rounded-lg border border-border bg-bg-subtle p-1"
                    />
                    <input
                      id="edit-sp-primary"
                      type="text"
                      value={primaryColor}
                      onChange={(event) => setPrimaryColor(event.target.value)}
                      className="h-9 flex-1 rounded-lg border border-border bg-bg-subtle px-3 font-mono text-xs text-text-primary"
                    />
                  </div>
                </div>

                <div>
                  <label
                    htmlFor="edit-sp-accent"
                    className="mb-1 block text-xs font-medium text-text-primary"
                  >
                    Accent hex color
                  </label>
                  <div className="flex gap-2">
                    <input
                      type="color"
                      value={
                        /^#[0-9A-Fa-f]{6}$/.test(accentColor) ? accentColor : '#059669'
                      }
                      onChange={(event) =>
                        setAccentColor(event.target.value.toUpperCase())
                      }
                      className="h-9 w-11 cursor-pointer rounded-lg border border-border bg-bg-subtle p-1"
                    />
                    <input
                      id="edit-sp-accent"
                      type="text"
                      value={accentColor}
                      onChange={(event) => setAccentColor(event.target.value)}
                      className="h-9 flex-1 rounded-lg border border-border bg-bg-subtle px-3 font-mono text-xs text-text-primary"
                    />
                  </div>
                </div>
              </div>

              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label
                    htmlFor="edit-sp-seo-title"
                    className="mb-1 block text-xs font-medium text-text-primary"
                  >
                    SEO title
                  </label>
                  <input
                    id="edit-sp-seo-title"
                    type="text"
                    value={seoTitle}
                    onChange={(event) => setSeoTitle(event.target.value)}
                    className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary"
                  />
                </div>
                <div>
                  <label
                    htmlFor="edit-sp-seo-desc"
                    className="mb-1 block text-xs font-medium text-text-primary"
                  >
                    SEO description
                  </label>
                  <input
                    id="edit-sp-seo-desc"
                    type="text"
                    value={seoDescription}
                    onChange={(event) => setSeoDescription(event.target.value)}
                    className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary"
                  />
                </div>
              </div>

              <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-text-primary">
                <input
                  type="checkbox"
                  checked={isPublic}
                  onChange={(event) => setIsPublic(event.target.checked)}
                  className="h-4 w-4 rounded border-border accent-accent"
                />
                <span>Publicly visible when published (uncheck to keep private)</span>
              </label>

              <div>
                <Button
                  type="submit"
                  variant="primary"
                  size="sm"
                  disabled={mutations.updatePage.isPending}
                >
                  {mutations.updatePage.isPending ? (
                    <Spinner className="h-3.5 w-3.5" />
                  ) : (
                    <Save className="h-3.5 w-3.5" aria-hidden="true" />
                  )}
                  <span>Save Branding &amp; Settings</span>
                </Button>
              </div>
            </form>
          </Card>

          <Card className="space-y-4 p-5">
            <h2 className="text-sm font-semibold text-text-primary">Organization Logo</h2>
            <p className="text-xs text-text-muted">
              PNG, JPEG, or WebP only (32×32 to 2048×2048 px, max 2 MB). SVG uploads are
              blocked for security.
            </p>

            {statusPage.logo_url ? (
              <div className="flex flex-col items-start gap-3">
                <img
                  src={statusPage.logo_url}
                  alt={statusPage.name}
                  className="h-16 w-16 rounded-xl border border-border bg-white object-contain p-2"
                />
                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => void mutations.deleteLogo.mutateAsync(statusPage.id)}
                  disabled={mutations.deleteLogo.isPending}
                >
                  <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Remove Logo</span>
                </Button>
              </div>
            ) : (
              <p className="rounded-xl border border-dashed border-border p-4 text-center text-xs text-text-muted">
                No logo uploaded yet
              </p>
            )}

            <input
              ref={logoInputRef}
              type="file"
              accept="image/png,image/jpeg,image/webp"
              className="hidden"
              onChange={(event) =>
                void handleLogoSelected(event.target.files?.[0] ?? null)
              }
            />
            <Button
              variant="secondary"
              size="sm"
              onClick={() => logoInputRef.current?.click()}
              disabled={mutations.uploadLogo.isPending}
            >
              <ImagePlus className="h-3.5 w-3.5" aria-hidden="true" />
              <span>{mutations.uploadLogo.isPending ? 'Uploading…' : 'Upload Logo'}</span>
            </Button>
          </Card>
        </div>
      )}

      {/* TAB 3: PUBLIC INCIDENTS */}
      {activeTab === 'incidents' && (
        <div className="space-y-5">
          <Card className="p-5">
            <h2 className="text-sm font-semibold text-text-primary">
              Create Public Incident Announcement
            </h2>
            {allServices.length === 0 ? (
              <p className="mt-2 text-xs text-text-muted">
                Assign at least one monitor under Services &amp; Groups first.
              </p>
            ) : (
              <form
                onSubmit={(event) => void handleCreatePublicIncident(event)}
                className="mt-3 space-y-3"
              >
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <select
                    aria-label="Affected service monitor"
                    value={
                      incMonitorId ||
                      String(
                        allServices.find((svc) => svc.monitor_id !== null)?.monitor_id ??
                          '',
                      )
                    }
                    onChange={(event) => setIncMonitorId(event.target.value)}
                    className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs text-text-primary"
                  >
                    {allServices
                      .filter((svc) => svc.monitor_id !== null)
                      .map((svc) => (
                        <option key={svc.id} value={svc.monitor_id ?? ''}>
                          {svc.public_name}
                        </option>
                      ))}
                  </select>

                  <input
                    type="text"
                    required
                    value={incTitle}
                    onChange={(event) => setIncTitle(event.target.value)}
                    placeholder="Public incident title (e.g. Elevated API error rates)"
                    aria-label="Public incident title"
                    className="h-9 rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary"
                  />
                </div>

                <textarea
                  rows={2}
                  value={incDesc}
                  onChange={(event) => setIncDesc(event.target.value)}
                  placeholder="Customer-safe description of impact (never include internal errors or URLs)"
                  aria-label="Public incident description"
                  className="w-full rounded-lg border border-border bg-bg-subtle px-3 py-2 text-sm text-text-primary"
                />

                <Button
                  type="submit"
                  variant="primary"
                  size="sm"
                  disabled={mutations.createIncident.isPending || !incTitle.trim()}
                >
                  <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Create Public Incident</span>
                </Button>
              </form>
            )}
          </Card>

          {pageIncidents.length === 0 ? (
            <Card className="p-6">
              <EmptyState
                compact
                icon={AlertTriangle}
                title="No incidents for assigned monitors"
                description="Automatic outage incidents and manually posted public incidents will appear here."
              />
            </Card>
          ) : (
            <div className="space-y-4">
              {pageIncidents.map((incident) => {
                const editState = getPublicEditState(incident)
                const draft = updateDrafts[incident.id] ?? {
                  status: 'update' as IncidentUpdateStatus,
                  message: '',
                }
                return (
                  <Card key={incident.id} className="space-y-4 p-5">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                      <div>
                        <div className="flex flex-wrap items-center gap-2">
                          <Badge
                            tone={incident.status === 'open' ? 'error' : 'ok'}
                            showDot
                          >
                            {incident.status === 'open' ? 'Open' : 'Resolved'}
                          </Badge>
                          <Badge tone={incident.is_public ? 'ok' : 'neutral'}>
                            {incident.is_public ? 'Public' : 'Internal only'}
                          </Badge>
                          <span className="text-xs text-text-muted">
                            {incident.monitor?.name}
                          </span>
                        </div>
                        <p className="mt-1 text-sm font-semibold text-text-primary">
                          {incident.public_title || incident.title}
                        </p>
                        <p className="text-xs text-text-muted">
                          Started {formatDateTime(incident.started_at)}
                        </p>
                      </div>

                      {incident.status === 'open' && (
                        <Button
                          variant="secondary"
                          size="sm"
                          onClick={() =>
                            void mutations.resolveIncident.mutateAsync({
                              incidentId: incident.id,
                              resolutionMessage:
                                editState.public_resolution_message ||
                                'Service has been restored and is operating normally.',
                            })
                          }
                        >
                          <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                          <span>Resolve Incident</span>
                        </Button>
                      )}
                    </div>

                    <div className="grid grid-cols-1 gap-3 border-t border-border pt-3 sm:grid-cols-2">
                      <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-text-primary sm:col-span-2">
                        <input
                          type="checkbox"
                          checked={editState.is_public}
                          onChange={(event) =>
                            setPublicEdits((prev) => ({
                              ...prev,
                              [incident.id]: {
                                ...editState,
                                is_public: event.target.checked,
                              },
                            }))
                          }
                          className="h-4 w-4 rounded border-border accent-accent"
                        />
                        <span>Display this incident on the public status page</span>
                      </label>

                      <input
                        type="text"
                        value={editState.public_title}
                        onChange={(event) =>
                          setPublicEdits((prev) => ({
                            ...prev,
                            [incident.id]: {
                              ...editState,
                              public_title: event.target.value,
                            },
                          }))
                        }
                        placeholder="Public title"
                        className="h-9 rounded-lg border border-border bg-bg-subtle px-3 text-xs text-text-primary"
                      />

                      <input
                        type="text"
                        value={editState.public_resolution_message}
                        onChange={(event) =>
                          setPublicEdits((prev) => ({
                            ...prev,
                            [incident.id]: {
                              ...editState,
                              public_resolution_message: event.target.value,
                            },
                          }))
                        }
                        placeholder="Public resolution message"
                        className="h-9 rounded-lg border border-border bg-bg-subtle px-3 text-xs text-text-primary"
                      />

                      <textarea
                        rows={2}
                        value={editState.public_description}
                        onChange={(event) =>
                          setPublicEdits((prev) => ({
                            ...prev,
                            [incident.id]: {
                              ...editState,
                              public_description: event.target.value,
                            },
                          }))
                        }
                        placeholder="Public incident description"
                        className="rounded-lg border border-border bg-bg-subtle px-3 py-2 text-xs text-text-primary sm:col-span-2"
                      />

                      <div>
                        <Button
                          variant="secondary"
                          size="sm"
                          onClick={() => void handleSaveIncidentPublic(incident)}
                        >
                          <Save className="h-3.5 w-3.5" aria-hidden="true" />
                          <span>Save Visibility</span>
                        </Button>
                      </div>
                    </div>

                    {/* Post Public Update */}
                    <div className="space-y-2 border-t border-border pt-3">
                      <p className="text-xs font-semibold text-text-primary">
                        Post Public Update
                      </p>
                      <div className="flex flex-col gap-2 sm:flex-row">
                        <select
                          aria-label={`Update status for incident ${incident.id}`}
                          value={draft.status}
                          onChange={(event) =>
                            setUpdateDrafts((prev) => ({
                              ...prev,
                              [incident.id]: {
                                ...draft,
                                status: event.target.value as IncidentUpdateStatus,
                              },
                            }))
                          }
                          className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs text-text-primary"
                        >
                          <option value="investigating">Investigating</option>
                          <option value="identified">Identified</option>
                          <option value="monitoring">Monitoring</option>
                          <option value="update">Update</option>
                          <option value="resolved">Resolved</option>
                        </select>
                        <input
                          type="text"
                          value={draft.message}
                          onChange={(event) =>
                            setUpdateDrafts((prev) => ({
                              ...prev,
                              [incident.id]: { ...draft, message: event.target.value },
                            }))
                          }
                          placeholder="Write a customer-facing progress update…"
                          aria-label={`Update message for incident ${incident.id}`}
                          className="h-9 flex-1 rounded-lg border border-border bg-bg-subtle px-3 text-xs text-text-primary"
                        />
                        <Button
                          variant="secondary"
                          size="sm"
                          disabled={!draft.message.trim()}
                          onClick={() => void handlePostIncidentUpdate(incident)}
                        >
                          Post Update
                        </Button>
                      </div>
                    </div>
                  </Card>
                )
              })}
            </div>
          )}
        </div>
      )}

      {/* TAB 4: SCHEDULED MAINTENANCE */}
      {activeTab === 'maintenance' && (
        <div className="space-y-5">
          <Card className="p-5">
            <div className="flex items-center justify-between gap-2">
              <h2 className="text-sm font-semibold text-text-primary">
                {editingMaintId !== null
                  ? 'Edit Maintenance Window'
                  : 'Schedule Maintenance Window'}
              </h2>
              {editingMaintId !== null && (
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => {
                    setEditingMaintId(null)
                    setMaintTitle('')
                    setMaintDesc('')
                    setMaintServiceIds([])
                  }}
                >
                  Cancel edit
                </Button>
              )}
            </div>
            <form
              onSubmit={(event) => void handleSaveMaintenance(event)}
              className="mt-3 space-y-3"
            >
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <input
                  type="text"
                  required
                  value={maintTitle}
                  onChange={(event) => setMaintTitle(event.target.value)}
                  placeholder="Title (e.g. Database Engine Upgrade)"
                  aria-label="Maintenance title"
                  className="h-9 rounded-lg border border-border bg-bg-subtle px-3 text-sm text-text-primary"
                />
                <select
                  aria-label="Maintenance timezone"
                  value={maintTimezone}
                  onChange={(event) => setMaintTimezone(event.target.value)}
                  className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs text-text-primary"
                >
                  {SUPPORTED_MAINTENANCE_TIMEZONES.map((tz) => (
                    <option key={tz} value={tz}>
                      {tz}
                    </option>
                  ))}
                </select>
              </div>

              <textarea
                rows={2}
                value={maintDesc}
                onChange={(event) => setMaintDesc(event.target.value)}
                placeholder="Describe expected customer impact during this window"
                aria-label="Maintenance description"
                className="w-full rounded-lg border border-border bg-bg-subtle px-3 py-2 text-sm text-text-primary"
              />

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label
                    htmlFor="maint-start"
                    className="mb-1 block text-xs text-text-muted"
                  >
                    Planned start ({maintTimezone})
                  </label>
                  <input
                    id="maint-start"
                    type="datetime-local"
                    required
                    value={maintStart}
                    onChange={(event) => setMaintStart(event.target.value)}
                    className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-xs text-text-primary"
                  />
                </div>
                <div>
                  <label
                    htmlFor="maint-end"
                    className="mb-1 block text-xs text-text-muted"
                  >
                    Planned end ({maintTimezone})
                  </label>
                  <input
                    id="maint-end"
                    type="datetime-local"
                    required
                    value={maintEnd}
                    onChange={(event) => setMaintEnd(event.target.value)}
                    className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-xs text-text-primary"
                  />
                </div>
              </div>

              {allServices.length > 0 && (
                <div className="space-y-1.5">
                  <p className="text-xs font-medium text-text-secondary">
                    Affected services (leave unchecked to apply to the entire page)
                  </p>
                  <div className="flex flex-wrap gap-2">
                    {allServices.map((svc) => {
                      const checked = maintServiceIds.includes(svc.id)
                      return (
                        <label
                          key={svc.id}
                          className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-border bg-bg-subtle px-2.5 py-1 text-xs text-text-primary"
                        >
                          <input
                            type="checkbox"
                            checked={checked}
                            onChange={(event) =>
                              setMaintServiceIds((prev) =>
                                event.target.checked
                                  ? [...prev, svc.id]
                                  : prev.filter((item) => item !== svc.id),
                              )
                            }
                            className="h-3.5 w-3.5 accent-accent"
                          />
                          <span>{svc.public_name}</span>
                        </label>
                      )
                    })}
                  </div>
                </div>
              )}

              <Button
                type="submit"
                variant="primary"
                size="sm"
                disabled={
                  mutations.createMaintenance.isPending ||
                  mutations.updateMaintenance.isPending ||
                  !maintTitle.trim()
                }
              >
                <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                <span>
                  {editingMaintId !== null
                    ? 'Update Maintenance'
                    : 'Schedule Maintenance'}
                </span>
              </Button>
            </form>
          </Card>

          {(maintenanceQuery.data?.data ?? []).length === 0 ? (
            <Card className="p-6">
              <EmptyState
                compact
                icon={CalendarClock}
                title="No maintenance windows scheduled"
                description="Announce upcoming infrastructure upgrades so visitors know ahead of time."
              />
            </Card>
          ) : (
            <div className="space-y-3">
              {(maintenanceQuery.data?.data ?? []).map((window) => (
                <Card key={window.id} className="space-y-2 p-4">
                  <div className="flex flex-wrap items-start justify-between gap-2">
                    <div>
                      <div className="flex flex-wrap items-center gap-2">
                        <Badge
                          tone={
                            window.effective_status === 'in_progress'
                              ? 'pending'
                              : window.effective_status === 'completed'
                                ? 'ok'
                                : 'neutral'
                          }
                          showDot
                        >
                          {window.effective_status.replace('_', ' ')}
                        </Badge>
                        <h3 className="text-sm font-semibold text-text-primary">
                          {window.title}
                        </h3>
                      </div>
                      <p className="mt-1 text-xs text-text-muted">
                        {window.scheduled_start_display} → {window.scheduled_end_display}
                      </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5">
                      {window.status !== 'completed' && window.status !== 'cancelled' && (
                        <>
                          <Button
                            variant="secondary"
                            size="sm"
                            onClick={() => {
                              setEditingMaintId(window.id)
                              setMaintTitle(window.title)
                              setMaintDesc(window.description ?? '')
                              setMaintTimezone(window.timezone)
                              setMaintStart(window.scheduled_start_local)
                              setMaintEnd(window.scheduled_end_local)
                              setMaintServiceIds(window.service_ids)
                            }}
                          >
                            Edit
                          </Button>
                          <Button
                            variant="secondary"
                            size="sm"
                            onClick={() =>
                              void mutations.completeMaintenance.mutateAsync({
                                statusPageId: statusPage.id,
                                maintenanceId: window.id,
                              })
                            }
                          >
                            Complete
                          </Button>
                          <Button
                            variant="secondary"
                            size="sm"
                            onClick={() =>
                              void mutations.cancelMaintenance.mutateAsync({
                                statusPageId: statusPage.id,
                                maintenanceId: window.id,
                              })
                            }
                          >
                            Cancel
                          </Button>
                        </>
                      )}
                      <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Delete maintenance ${window.title}`}
                        onClick={() =>
                          void mutations.deleteMaintenance.mutateAsync({
                            statusPageId: statusPage.id,
                            maintenanceId: window.id,
                          })
                        }
                        className="text-status-error hover:bg-status-error-bg"
                      >
                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                      </Button>
                    </div>
                  </div>
                  {window.description && (
                    <p className="text-xs text-text-secondary">{window.description}</p>
                  )}
                </Card>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  )
}
