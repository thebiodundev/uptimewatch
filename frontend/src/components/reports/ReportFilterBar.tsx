import { Download, FileSpreadsheet, FileText } from 'lucide-react'
import { CSV_EXPORT_OPTIONS, REPORT_RANGE_OPTIONS } from '../../services'
import type { CsvExportType, Monitor, ReportRangePreset } from '../../types'
import { Button, Card, Spinner } from '../ui'

interface ReportFilterBarProps {
  range: ReportRangePreset
  onRangeChange: (range: ReportRangePreset) => void
  fromDate: string
  toDate: string
  onFromDateChange: (value: string) => void
  onToDateChange: (value: string) => void
  dateError: string | null
  monitors?: Monitor[]
  selectedMonitorId?: number | null
  onMonitorChange?: (monitorId: number | null) => void
  hideMonitorSelector?: boolean
  csvType: CsvExportType
  onCsvTypeChange: (type: CsvExportType) => void
  onExportPdf: () => void
  onExportCsv: () => void
  isExportingPdf: boolean
  isExportingCsv: boolean
}

export function ReportFilterBar({
  range,
  onRangeChange,
  fromDate,
  toDate,
  onFromDateChange,
  onToDateChange,
  dateError,
  monitors = [],
  selectedMonitorId = null,
  onMonitorChange,
  hideMonitorSelector = false,
  csvType,
  onCsvTypeChange,
  onExportPdf,
  onExportCsv,
  isExportingPdf,
  isExportingCsv,
}: ReportFilterBarProps) {
  return (
    <Card className="space-y-4 p-4 sm:p-5">
      <div className="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between">
        <div className="flex flex-wrap items-end gap-3">
          <div className="min-w-[165px]">
            <label
              htmlFor="report-range"
              className="mb-1 block text-xs font-medium text-text-secondary"
            >
              Date range
            </label>
            <select
              id="report-range"
              aria-label="Report date range"
              value={range}
              onChange={(event) => onRangeChange(event.target.value as ReportRangePreset)}
              className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-xs font-medium text-text-primary focus:border-accent focus:bg-surface"
            >
              {REPORT_RANGE_OPTIONS.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </div>

          {range === 'custom' && (
            <>
              <div>
                <label
                  htmlFor="report-from-date"
                  className="mb-1 block text-xs font-medium text-text-secondary"
                >
                  From date
                </label>
                <input
                  id="report-from-date"
                  type="date"
                  value={fromDate}
                  onChange={(event) => onFromDateChange(event.target.value)}
                  className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs text-text-primary focus:border-accent focus:bg-surface"
                />
              </div>

              <div>
                <label
                  htmlFor="report-to-date"
                  className="mb-1 block text-xs font-medium text-text-secondary"
                >
                  To date
                </label>
                <input
                  id="report-to-date"
                  type="date"
                  value={toDate}
                  onChange={(event) => onToDateChange(event.target.value)}
                  className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs text-text-primary focus:border-accent focus:bg-surface"
                />
              </div>
            </>
          )}

          {!hideMonitorSelector && onMonitorChange && (
            <div className="min-w-[190px]">
              <label
                htmlFor="report-monitor-filter"
                className="mb-1 block text-xs font-medium text-text-secondary"
              >
                Monitor scope
              </label>
              <select
                id="report-monitor-filter"
                aria-label="Filter report by monitor"
                value={selectedMonitorId !== null ? String(selectedMonitorId) : 'all'}
                onChange={(event) =>
                  onMonitorChange(
                    event.target.value === 'all' ? null : Number(event.target.value),
                  )
                }
                className="h-9 w-full rounded-lg border border-border bg-bg-subtle px-3 text-xs font-medium text-text-primary focus:border-accent focus:bg-surface"
              >
                <option value="all">All monitors (Global report)</option>
                {monitors.map((monitor) => (
                  <option key={monitor.id} value={monitor.id}>
                    {monitor.name}
                    {!monitor.is_active ? ' (Paused)' : ''}
                  </option>
                ))}
              </select>
            </div>
          )}
        </div>

        <div className="flex flex-wrap items-end gap-2">
          <div>
            <label
              htmlFor="report-csv-type"
              className="mb-1 block text-xs font-medium text-text-secondary"
            >
              CSV dataset
            </label>
            <select
              id="report-csv-type"
              aria-label="Select CSV report type"
              value={csvType}
              onChange={(event) => onCsvTypeChange(event.target.value as CsvExportType)}
              className="h-9 rounded-lg border border-border bg-bg-subtle px-2.5 text-xs font-medium text-text-primary focus:border-accent focus:bg-surface"
            >
              {CSV_EXPORT_OPTIONS.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </div>

          <Button
            variant="secondary"
            size="sm"
            onClick={onExportCsv}
            disabled={isExportingCsv || Boolean(dateError)}
          >
            {isExportingCsv ? (
              <Spinner className="h-3.5 w-3.5" />
            ) : (
              <FileSpreadsheet className="h-3.5 w-3.5" aria-hidden="true" />
            )}
            <span>{isExportingCsv ? 'Exporting…' : 'Export CSV'}</span>
          </Button>

          <Button
            variant="primary"
            size="sm"
            onClick={onExportPdf}
            disabled={isExportingPdf || Boolean(dateError)}
          >
            {isExportingPdf ? (
              <Spinner className="h-3.5 w-3.5" />
            ) : (
              <FileText className="h-3.5 w-3.5" aria-hidden="true" />
            )}
            <span>{isExportingPdf ? 'Generating…' : 'Export PDF'}</span>
            {!isExportingPdf && (
              <Download className="h-3 w-3 opacity-80" aria-hidden="true" />
            )}
          </Button>
        </div>
      </div>

      {dateError && (
        <p role="alert" className="text-xs text-status-error">
          {dateError}
        </p>
      )}
    </Card>
  )
}
