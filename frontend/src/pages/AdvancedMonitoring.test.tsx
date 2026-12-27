import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import * as advService from '../services/advancedMonitoringService'
import { AdvancedMonitoringOverviewPage } from './AdvancedMonitoringOverviewPage'
import { ContentMonitoringPage } from './ContentMonitoringPage'
import { DnsMonitoringPage } from './DnsMonitoringPage'
import { DomainMonitoringPage } from './DomainMonitoringPage'
import { PerformanceIntelligencePage } from './PerformanceIntelligencePage'
import { SslMonitoringPage } from './SslMonitoringPage'

vi.mock('../services/advancedMonitoringService', () => ({
  fetchAdvancedOverview: vi.fn(),
  updateAdvancedAlertPolicies: vi.fn(),
  fetchSslMonitors: vi.fn(),
  createSslMonitor: vi.fn(),
  updateSslMonitor: vi.fn(),
  deleteSslMonitor: vi.fn(),
  checkSslMonitorNow: vi.fn(),
  fetchSslHistory: vi.fn(),
  fetchDomainMonitors: vi.fn(),
  createDomainMonitor: vi.fn(),
  updateDomainMonitor: vi.fn(),
  deleteDomainMonitor: vi.fn(),
  refreshDomainMonitor: vi.fn(),
  fetchDomainHistory: vi.fn(),
  fetchDnsMonitors: vi.fn(),
  createDnsMonitor: vi.fn(),
  updateDnsMonitor: vi.fn(),
  deleteDnsMonitor: vi.fn(),
  checkDnsMonitorNow: vi.fn(),
  acknowledgeDnsMonitor: vi.fn(),
  fetchDnsHistory: vi.fn(),
  fetchPerformanceIntelligence: vi.fn(),
  updateMonitorLatencyThresholds: vi.fn(),
  fetchContentMonitors: vi.fn(),
  createContentMonitor: vi.fn(),
  updateContentMonitor: vi.fn(),
  deleteContentMonitor: vi.fn(),
  checkContentMonitorNow: vi.fn(),
  fetchContentHistory: vi.fn(),
}))

function renderWithProviders(
  ui: React.ReactElement,
  initialRoute = '/advanced-monitoring',
) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[initialRoute]}>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('Stage 12 Advanced Monitoring Pages', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  afterEach(() => {
    cleanup()
  })

  it('renders Advanced Monitoring Overview and saves alert policies', async () => {
    vi.mocked(advService.fetchAdvancedOverview).mockResolvedValue({
      summary: {
        ssl_total: 2,
        ssl_valid: 1,
        ssl_expiring_soon: 1,
        ssl_expired: 0,
        ssl_errors: 0,
        domain_total: 1,
        domain_active: 1,
        domain_expiring_soon: 0,
        domain_expired: 0,
        domain_unknown: 0,
        dns_total: 1,
        dns_matched: 0,
        dns_changes_detected: 1,
        slow_websites: 1,
        content_total: 1,
        content_matched: 1,
        content_failures: 0,
        open_incidents: 1,
      },
      alert_policies: {
        adv_notify_ssl_expiry: true,
        adv_notify_ssl_errors: true,
        adv_notify_domain_expiry: true,
        adv_notify_dns_changes: true,
        adv_notify_slow_response: true,
        adv_notify_content_failures: true,
      },
      recent_incidents: [
        {
          id: 1,
          category: 'ssl',
          subject_type: 'ssl_monitor',
          subject_id: 1,
          subject_name: 'Edge HTTPS',
          severity: 'warning',
          title: 'SSL certificate for example.com expires in 6 day(s)',
          description: 'Certificate expires soon.',
          status: 'open',
          suppressed_by_maintenance: false,
          started_at: '2026-06-01T10:00:00Z',
          resolved_at: null,
        },
      ],
    })
    vi.mocked(advService.updateAdvancedAlertPolicies).mockResolvedValue({
      message: 'Advanced alert policies saved.',
      data: {
        adv_notify_ssl_expiry: true,
        adv_notify_ssl_errors: true,
        adv_notify_domain_expiry: true,
        adv_notify_dns_changes: true,
        adv_notify_slow_response: true,
        adv_notify_content_failures: true,
      },
    })

    renderWithProviders(<AdvancedMonitoringOverviewPage />)

    expect(
      await screen.findByText('SSL certificate for example.com expires in 6 day(s)'),
    ).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Save Alert Policies' }))

    await waitFor(() => {
      expect(advService.updateAdvancedAlertPolicies).toHaveBeenCalledTimes(1)
    })
  })

  it('renders SSL monitoring list and allows adding a new SSL monitor', async () => {
    vi.mocked(advService.fetchSslMonitors).mockResolvedValue({
      data: [
        {
          id: 10,
          monitor_id: null,
          name: 'Main TLS',
          hostname: 'example.com',
          port: 443,
          check_interval_minutes: 360,
          alert_thresholds: [30, 14, 7, 3, 1],
          is_active: true,
          is_public_exposed: false,
          current_status: 'valid',
          issuer: "Let's Encrypt",
          subject: 'example.com',
          san_list: ['example.com', 'www.example.com'],
          valid_from_at: '2026-05-01T00:00:00Z',
          expires_at: '2026-08-01T00:00:00Z',
          days_remaining: 61,
          last_checked_at: '2026-06-01T12:00:00Z',
          next_check_at: null,
          last_error: null,
          created_at: '2026-05-01T00:00:00Z',
        },
      ],
      meta: { current_page: 1, last_page: 1, per_page: 15, total: 1, from: 1, to: 1 },
    })
    vi.mocked(advService.createSslMonitor).mockResolvedValue({
      message: 'SSL monitor created successfully.',
      data: {
        id: 11,
        monitor_id: null,
        name: 'API TLS',
        hostname: 'api.example.com',
        port: 443,
        check_interval_minutes: 360,
        alert_thresholds: [30, 14, 7, 3, 1],
        is_active: true,
        is_public_exposed: false,
        current_status: 'pending',
        issuer: null,
        subject: null,
        san_list: [],
        valid_from_at: null,
        expires_at: null,
        days_remaining: null,
        last_checked_at: null,
        next_check_at: null,
        last_error: null,
        created_at: '2026-06-01T12:00:00Z',
      },
    })

    renderWithProviders(<SslMonitoringPage />, '/advanced-monitoring/ssl')

    expect(await screen.findByText('Main TLS')).toBeInTheDocument()
    expect(screen.getByText('61d left')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: /Add SSL Monitor/i }))
    fireEvent.change(screen.getByPlaceholderText('Production HTTPS Certificate'), {
      target: { value: 'API TLS' },
    })
    fireEvent.change(screen.getByPlaceholderText('example.com'), {
      target: { value: 'api.example.com' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Create SSL Monitor' }))

    await waitFor(() => {
      expect(advService.createSslMonitor).toHaveBeenCalledWith(
        expect.objectContaining({ name: 'API TLS', hostname: 'api.example.com' }),
      )
    })
  })

  it('renders Domain Expiry monitoring and distinguishes unknown vs manual expiry', async () => {
    vi.mocked(advService.fetchDomainMonitors).mockResolvedValue({
      data: [
        {
          id: 20,
          name: 'Regional Domain',
          domain: 'example.ng',
          check_interval_minutes: 720,
          alert_thresholds: [30, 14, 7, 3, 1],
          is_active: true,
          is_public_exposed: false,
          current_status: 'unknown',
          registrar: null,
          domain_status: [],
          rdap_expires_at: null,
          manual_expires_at: null,
          effective_expires_at: null,
          days_remaining: null,
          expiry_source: 'unknown',
          last_checked_at: '2026-06-01T12:00:00Z',
          next_check_at: null,
          last_error: 'RDAP registry did not return an expiration date.',
          created_at: '2026-06-01T12:00:00Z',
        },
      ],
      meta: { current_page: 1, last_page: 1, per_page: 15, total: 1, from: 1, to: 1 },
    })

    renderWithProviders(<DomainMonitoringPage />, '/advanced-monitoring/domains')

    expect(await screen.findByText('Regional Domain')).toBeInTheDocument()
    expect(screen.getByText('No expiry date available')).toBeInTheDocument()
  })

  it('renders DNS monitoring and supports acknowledging detected DNS changes', async () => {
    vi.mocked(advService.fetchDnsMonitors).mockResolvedValue({
      data: [
        {
          id: 30,
          name: 'Apex A Record',
          domain: 'example.com',
          record_type: 'A',
          expected_values: ['93.184.216.34'],
          actual_values: ['93.184.216.99'],
          check_interval_minutes: 30,
          is_active: true,
          is_public_exposed: false,
          current_status: 'changed',
          has_unacknowledged_change: true,
          last_changed_at: '2026-06-01T11:00:00Z',
          last_checked_at: '2026-06-01T12:00:00Z',
          next_check_at: null,
          last_error: null,
          created_at: '2026-06-01T10:00:00Z',
        },
      ],
      meta: { current_page: 1, last_page: 1, per_page: 15, total: 1, from: 1, to: 1 },
    })
    vi.mocked(advService.acknowledgeDnsMonitor).mockResolvedValue({
      message: 'DNS change acknowledged and saved as the new expected baseline.',
      data: {
        id: 30,
        name: 'Apex A Record',
        domain: 'example.com',
        record_type: 'A',
        expected_values: ['93.184.216.99'],
        actual_values: ['93.184.216.99'],
        check_interval_minutes: 30,
        is_active: true,
        is_public_exposed: false,
        current_status: 'matched',
        has_unacknowledged_change: false,
        last_changed_at: '2026-06-01T11:00:00Z',
        last_checked_at: '2026-06-01T12:00:00Z',
        next_check_at: null,
        last_error: null,
        created_at: '2026-06-01T10:00:00Z',
      },
    })

    renderWithProviders(<DnsMonitoringPage />, '/advanced-monitoring/dns')

    expect(await screen.findByText('Apex A Record')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: /Acknowledge/i }))

    await waitFor(() => {
      expect(advService.acknowledgeDnsMonitor).toHaveBeenCalledWith(30)
    })
  })

  it('renders Performance Intelligence percentiles and updates latency threshold', async () => {
    vi.mocked(advService.fetchPerformanceIntelligence).mockResolvedValue({
      range: '24h',
      from: '2026-05-31T12:00:00Z',
      to: '2026-06-01T12:00:00Z',
      summary: {
        samples: 12,
        avg_ms: 420.5,
        min_ms: 110,
        max_ms: 1950,
        p50_ms: 350,
        p95_ms: 1650,
        p99_ms: 1950,
        previous_avg_ms: 300,
        delta_ms: 120.5,
        delta_percent: 40.2,
        slow_monitors_count: 1,
        spike_monitors_count: 1,
      },
      series: [],
      monitors: [
        {
          monitor_id: 8,
          name: 'alphaweb',
          url: 'https://alphaweb.ng',
          is_active: true,
          current_status: 'up',
          latency_threshold_ms: 2000,
          latency_consecutive_threshold: 3,
          consecutive_slow_checks: 3,
          is_performance_degraded: true,
          is_slow: true,
          has_spike: true,
          last_response_time_ms: 2400,
          samples: 12,
          avg_ms: 420.5,
          min_ms: 110,
          max_ms: 1950,
          p50_ms: 350,
          p95_ms: 1650,
          p99_ms: 1950,
          previous_avg_ms: 300,
          delta_percent: 40.2,
        },
      ],
    })
    vi.mocked(advService.updateMonitorLatencyThresholds).mockResolvedValue({
      message: 'Response-time thresholds updated.',
    })

    renderWithProviders(
      <PerformanceIntelligencePage />,
      '/advanced-monitoring/performance',
    )

    expect(await screen.findByText('alphaweb')).toBeInTheDocument()
    expect(screen.getByText('Sustained Slow')).toBeInTheDocument()
    expect(screen.getByText('Spike')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: /Threshold/i }))
    fireEvent.click(screen.getByRole('button', { name: 'Save Threshold' }))

    await waitFor(() => {
      expect(advService.updateMonitorLatencyThresholds).toHaveBeenCalledWith(8, {
        latency_threshold_ms: 2000,
        latency_consecutive_threshold: 3,
      })
    })
  })

  it('renders Website Content Monitoring rules list', async () => {
    vi.mocked(advService.fetchContentMonitors).mockResolvedValue({
      data: [
        {
          id: 40,
          monitor_id: null,
          name: 'Homepage Keyword',
          url: 'https://example.com',
          rule_type: 'keyword_present',
          expected_value: 'All systems operational',
          max_response_bytes: 262144,
          check_interval_minutes: 15,
          timeout_seconds: 15,
          is_active: true,
          is_public_exposed: false,
          current_status: 'matched',
          last_content_hash: 'abc123',
          last_page_title: 'Example Home',
          last_http_status: 200,
          last_response_time_ms: 185,
          consecutive_failures: 0,
          last_checked_at: '2026-06-01T12:00:00Z',
          next_check_at: null,
          last_error: null,
          created_at: '2026-06-01T10:00:00Z',
        },
      ],
      meta: { current_page: 1, last_page: 1, per_page: 15, total: 1, from: 1, to: 1 },
    })

    renderWithProviders(<ContentMonitoringPage />, '/advanced-monitoring/content')

    expect(await screen.findByText('Homepage Keyword')).toBeInTheDocument()
    expect(screen.getByText('Title: Example Home')).toBeInTheDocument()
  })
})
