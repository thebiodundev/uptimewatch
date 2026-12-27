import { apiClient } from '../lib'
import type {
  CsvExportType,
  ExportDownloadResult,
  MonitorReportDetailResponse,
  ReportFilterParams,
  ReportOverviewResponse,
  ReportRangePreset,
  UpdateGlobalSlaResponse,
} from '../types'

export const REPORT_RANGE_OPTIONS: ReadonlyArray<{
  value: ReportRangePreset
  label: string
}> = [
  { value: '24h', label: 'Last 24 hours' },
  { value: '7d', label: 'Last 7 days' },
  { value: '30d', label: 'Last 30 days' },
  { value: '90d', label: 'Last 90 days' },
  { value: 'this_month', label: 'This month' },
  { value: 'last_month', label: 'Last month' },
  { value: 'custom', label: 'Custom range' },
]

export const CSV_EXPORT_OPTIONS: ReadonlyArray<{
  value: CsvExportType
  label: string
}> = [
  { value: 'monitors', label: 'Monitor Performance' },
  { value: 'uptime', label: 'Uptime Summaries' },
  { value: 'checks', label: 'Monitoring Checks' },
  { value: 'incidents', label: 'Incident History' },
  { value: 'response_times', label: 'Response-Time Trends' },
]

function buildQueryParams(params: ReportFilterParams): Record<string, string | number> {
  const query: Record<string, string | number> = {
    range: params.range,
  }

  if (params.range === 'custom') {
    if (params.from) {
      query.from = params.from
    }
    if (params.to) {
      query.to = params.to
    }
  }

  if (params.monitorId != null) {
    query.monitor_id = params.monitorId
  }

  if (params.slaTarget != null && Number.isFinite(params.slaTarget)) {
    query.sla_target = params.slaTarget
  }

  if (params.checksPage != null) {
    query.checks_page = params.checksPage
  }

  if (params.incidentsPage != null) {
    query.incidents_page = params.incidentsPage
  }

  return query
}

function extractFilename(
  contentDisposition: string | undefined,
  fallback: string,
): string {
  if (!contentDisposition) {
    return fallback
  }

  const match = /filename="?([^";]+)"?/i.exec(contentDisposition)
  return match?.[1] ? match[1].trim() : fallback
}

function triggerBrowserDownload(blob: Blob, filename: string): void {
  const objectUrl = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = objectUrl
  link.download = filename
  link.style.display = 'none'
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
  window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000)
}

export async function fetchReportOverview(
  params: ReportFilterParams,
  signal?: AbortSignal,
): Promise<ReportOverviewResponse> {
  const response = await apiClient.get<ReportOverviewResponse>('/reports/overview', {
    params: buildQueryParams(params),
    signal,
  })
  return response.data
}

export async function fetchMonitorReportDetail(
  monitorId: number,
  params: ReportFilterParams,
  signal?: AbortSignal,
): Promise<MonitorReportDetailResponse> {
  const query = buildQueryParams(params)
  delete query.monitor_id

  const response = await apiClient.get<MonitorReportDetailResponse>(
    `/reports/monitors/${monitorId}`,
    {
      params: query,
      signal,
    },
  )
  return response.data
}

export async function updateGlobalSlaTarget(
  targetPercent: number,
): Promise<UpdateGlobalSlaResponse> {
  const response = await apiClient.put<UpdateGlobalSlaResponse>('/reports/sla', {
    global_sla_target_percent: targetPercent,
  })
  return response.data
}

export async function downloadReportPdf(
  params: ReportFilterParams,
): Promise<ExportDownloadResult> {
  const response = await apiClient.get<Blob>('/reports/export/pdf', {
    params: buildQueryParams(params),
    responseType: 'blob',
    timeout: 30000,
  })

  const filename = extractFilename(
    response.headers['content-disposition'],
    `uptimewatch-report-${params.range}.pdf`,
  )
  triggerBrowserDownload(response.data, filename)

  return {
    filename,
    size: response.data.size,
  }
}

export async function downloadReportCsv(
  type: CsvExportType,
  params: ReportFilterParams,
): Promise<ExportDownloadResult> {
  const response = await apiClient.get<Blob>('/reports/export/csv', {
    params: {
      ...buildQueryParams(params),
      type,
    },
    responseType: 'blob',
    timeout: 30000,
  })

  const filename = extractFilename(
    response.headers['content-disposition'],
    `uptimewatch-${type}-${params.range}.csv`,
  )
  triggerBrowserDownload(response.data, filename)

  return {
    filename,
    size: response.data.size,
  }
}
