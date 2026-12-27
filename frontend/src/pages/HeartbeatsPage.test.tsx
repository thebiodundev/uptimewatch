import { QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createQueryClient } from '../lib'
import * as heartbeatService from '../services/heartbeatService'
import type {
  HeartbeatListResponse,
  HeartbeatMonitor,
  HeartbeatSetupResponse,
} from '../types'
import { HeartbeatDetailPage } from './HeartbeatDetailPage'
import { HeartbeatsPage } from './HeartbeatsPage'

vi.mock('../services/heartbeatService', () => ({
  fetchHeartbeats: vi.fn(),
  fetchHeartbeat: vi.fn(),
  createHeartbeat: vi.fn(),
  updateHeartbeat: vi.fn(),
  pauseHeartbeat: vi.fn(),
  resumeHeartbeat: vi.fn(),
  regenerateHeartbeatToken: vi.fn(),
  deleteHeartbeat: vi.fn(),
  fetchHeartbeatEvents: vi.fn(),
  fetchHeartbeatIncidents: vi.fn(),
}))

const sampleHeartbeat: HeartbeatMonitor = {
  id: 10,
  public_id: 'hb_1234567890abcdef',
  name: 'Nightly DB Backup',
  description: 'Runs daily mysqldump to archive storage',
  token_prefix: 'uwhb_abc123',
  expected_interval_minutes: 60,
  grace_period_minutes: 5,
  is_active: true,
  current_status: 'up',
  display_status: 'healthy',
  last_heartbeat_at: '2026-12-27T11:30:00.000Z',
  next_expected_at: '2026-12-27T12:30:00.000Z',
  deadline_at: '2026-12-27T12:35:00.000Z',
  last_incident_at: null,
  events_count: 14,
  incidents_count: 0,
  open_incident: null,
  created_at: '2026-12-20T09:00:00.000Z',
  updated_at: '2026-12-27T11:30:00.000Z',
}

const sampleListResponse: HeartbeatListResponse = {
  data: [sampleHeartbeat],
  meta: {
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 1,
    from: 1,
    to: 1,
  },
  summary: {
    total: 1,
    healthy: 1,
    down: 0,
    pending: 0,
    paused: 0,
  },
}

const sampleSetupResponse: HeartbeatSetupResponse = {
  message: 'Heartbeat monitor created successfully.',
  data: {
    ...sampleHeartbeat,
    id: 11,
    name: 'Invoice Sync Job',
    current_status: 'pending',
    display_status: 'pending',
    last_heartbeat_at: null,
    next_expected_at: null,
  },
  setup: {
    token: 'uwhb_111122223333444455556666777788889999aaaabbbbcccc',
    endpoint_path:
      '/api/v1/heartbeat/uwhb_111122223333444455556666777788889999aaaabbbbcccc',
    endpoint_url:
      'http://127.0.0.1:8000/api/v1/heartbeat/uwhb_111122223333444455556666777788889999aaaabbbbcccc',
  },
}

function renderWithRouter(initialEntry = '/heartbeats') {
  const client = createQueryClient()
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[initialEntry]}>
        <Routes>
          <Route path="/heartbeats" element={<HeartbeatsPage />} />
          <Route path="/heartbeats/:id" element={<HeartbeatDetailPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('HeartbeatsPage & HeartbeatDetailPage', () => {
  afterEach(() => {
    cleanup()
  })

  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(heartbeatService.fetchHeartbeats).mockResolvedValue(sampleListResponse)
    vi.mocked(heartbeatService.createHeartbeat).mockResolvedValue(sampleSetupResponse)
    vi.mocked(heartbeatService.pauseHeartbeat).mockResolvedValue({
      message: 'Heartbeat monitor paused successfully.',
      data: { ...sampleHeartbeat, is_active: false, display_status: 'paused' },
    })
    vi.mocked(heartbeatService.regenerateHeartbeatToken).mockResolvedValue({
      message: 'Heartbeat token regenerated.',
      data: sampleHeartbeat,
      setup: {
        token: 'uwhb_ddddccccbbbbaaaa99998888777766665555444433332222',
        endpoint_path:
          '/api/v1/heartbeat/uwhb_ddddccccbbbbaaaa99998888777766665555444433332222',
        endpoint_url:
          'http://127.0.0.1:8000/api/v1/heartbeat/uwhb_ddddccccbbbbaaaa99998888777766665555444433332222',
      },
    })
    vi.mocked(heartbeatService.deleteHeartbeat).mockResolvedValue({
      message: 'Heartbeat monitor deleted successfully.',
    })
    vi.mocked(heartbeatService.fetchHeartbeat).mockResolvedValue({
      data: sampleHeartbeat,
    })
    vi.mocked(heartbeatService.fetchHeartbeatEvents).mockResolvedValue({
      data: [
        {
          id: 501,
          heartbeat_monitor_id: 10,
          received_at: '2026-12-27T11:30:00.000Z',
          user_agent: 'curl/8.7.1',
          metadata: { status: 'ok', job: 'backup' },
          created_at: '2026-12-27T11:30:00.000Z',
        },
      ],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 20,
        total: 1,
        from: 1,
        to: 1,
      },
    })
    vi.mocked(heartbeatService.fetchHeartbeatIncidents).mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 0,
        from: null,
        to: null,
      },
    })
  })

  it('renders heartbeat summary cards and monitor rows', async () => {
    renderWithRouter('/heartbeats')

    expect(await screen.findByText('Nightly DB Backup')).toBeInTheDocument()
    expect(screen.getByText('Total Heartbeats')).toBeInTheDocument()
    expect(screen.getByText('Every 1 hr')).toBeInTheDocument()
    expect(screen.getByText('+5 min grace')).toBeInTheDocument()
  })

  it('creates a heartbeat monitor, shows one-time token + integration snippets, and clears secret on close', async () => {
    const user = userEvent.setup()
    renderWithRouter('/heartbeats')

    await screen.findByText('Nightly DB Backup')

    await user.click(screen.getByRole('button', { name: /create heartbeat/i }))
    await user.type(screen.getByLabelText(/monitor name/i), 'Invoice Sync Job')
    await user.click(screen.getByRole('button', { name: /create & generate token/i }))

    expect(
      await screen.findByText(/this secret token will only be shown once/i),
    ).toBeInTheDocument()
    expect(screen.getByText(sampleSetupResponse.setup.endpoint_url)).toBeInTheDocument()

    // Verify all 5 integration snippet tabs switch cleanly
    await user.click(screen.getByRole('tab', { name: 'PHP' }))
    expect(screen.getByText(/curl_init/i)).toBeInTheDocument()

    await user.click(screen.getByRole('tab', { name: 'Laravel' }))
    expect(screen.getByText(/Schedule::command/i)).toBeInTheDocument()

    await user.click(screen.getByRole('tab', { name: 'Node.js' }))
    expect(screen.getByText(/await sendHeartbeat\(\)/i)).toBeInTheDocument()

    await user.click(screen.getByRole('tab', { name: 'Python' }))
    expect(screen.getByText(/urllib\.request/i)).toBeInTheDocument()

    // Dismissing modal clears the one-time token completely from the DOM
    await user.click(screen.getByRole('button', { name: /i have saved this token/i }))
    await waitFor(() => {
      expect(screen.queryByText(sampleSetupResponse.setup.token)).not.toBeInTheDocument()
    })
  })

  it('supports pausing, regenerating token with confirmation, and deleting a heartbeat', async () => {
    const user = userEvent.setup()
    renderWithRouter('/heartbeats')

    await screen.findByText('Nightly DB Backup')

    await user.click(screen.getByRole('button', { name: /pause nightly db backup/i }))
    await waitFor(() => {
      expect(heartbeatService.pauseHeartbeat).toHaveBeenCalledWith(10)
    })

    // Regenerate token confirmation
    await user.click(
      screen.getByRole('button', { name: /regenerate token for nightly db backup/i }),
    )
    expect(screen.getByText(/immediately revoke/i)).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: /revoke & regenerate/i }))

    expect(
      await screen.findByText('uwhb_ddddccccbbbbaaaa99998888777766665555444433332222'),
    ).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: /i have saved this token/i }))

    // Delete confirmation
    await user.click(screen.getByRole('button', { name: /delete nightly db backup/i }))
    await user.click(screen.getByRole('button', { name: /delete monitor/i }))
    await waitFor(() => {
      expect(heartbeatService.deleteHeartbeat).toHaveBeenCalledWith(10)
    })
  })

  it('renders empty state and error retry state cleanly', async () => {
    vi.mocked(heartbeatService.fetchHeartbeats).mockResolvedValueOnce({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 0,
        from: null,
        to: null,
      },
      summary: { total: 0, healthy: 0, down: 0, pending: 0, paused: 0 },
    })

    renderWithRouter('/heartbeats')
    expect(await screen.findByText(/no heartbeat monitors yet/i)).toBeInTheDocument()

    vi.mocked(heartbeatService.fetchHeartbeats).mockRejectedValue(
      new Error('Service unavailable'),
    )
    const user = userEvent.setup()
    await user.click(screen.getByRole('button', { name: /refresh/i }))
    expect(
      await screen.findByText(
        /unable to load heartbeat monitors/i,
        {},
        { timeout: 3000 },
      ),
    ).toBeInTheDocument()
  })

  it('renders heartbeat detail page with history timeline and masked token prefix only', async () => {
    renderWithRouter('/heartbeats/10')

    expect(await screen.findByText('Nightly DB Backup')).toBeInTheDocument()
    expect(screen.getByText(/Token: uwhb_abc123••••••••/i)).toBeInTheDocument()
    expect(await screen.findByText('curl/8.7.1')).toBeInTheDocument()
    expect(screen.getByText('job: backup')).toBeInTheDocument()
  })
})
