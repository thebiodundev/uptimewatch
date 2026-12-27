<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportFilterRequest;
use App\Http\Requests\Api\V1\UpdateGlobalSlaRequest;
use App\Models\Monitor;
use App\Models\Setting;
use App\Services\Reports\ReportAnalyticsService;
use App\Services\Reports\ReportCacheVersion;
use App\Services\Reports\ReportCsvExporter;
use App\Services\Reports\ReportPdfGenerator;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportAnalyticsService $analytics,
        private readonly ReportPdfGenerator $pdfGenerator,
        private readonly ReportCsvExporter $csvExporter,
    ) {}

    public function overview(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->analytics->overview(
                $request->dateRange(),
                $request->selectedMonitor(),
                $request->slaTargetOverride(),
            ),
        ]);
    }

    public function uptime(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->analytics->uptimeReport(
                $request->dateRange(),
                $request->selectedMonitor(),
                $request->pageNumber(),
                $request->perPage(15),
            ),
        ]);
    }

    public function responseTimes(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->analytics->responseTimesReport(
                $request->dateRange(),
                $request->selectedMonitor(),
            ),
        ]);
    }

    public function incidents(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->analytics->incidentsReport(
                $request->dateRange(),
                $request->selectedMonitor(),
                $request->pageNumber(),
                $request->perPage(15),
            ),
        ]);
    }

    public function monitorDetail(ReportFilterRequest $request, Monitor $monitor): JsonResponse
    {
        return response()->json([
            'data' => $this->analytics->monitorDetailReport(
                $monitor,
                $request->dateRange(),
                $request->slaTargetOverride(),
                $request->pageNumber('checks_page'),
                $request->perPage(15),
                $request->pageNumber('incidents_page'),
                10,
            ),
        ]);
    }

    public function sla(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->analytics->slaReport(
                $request->dateRange(),
                $request->selectedMonitor(),
                $request->slaTargetOverride(),
            ),
        ]);
    }

    public function updateGlobalSla(UpdateGlobalSlaRequest $request): JsonResponse
    {
        $target = Setting::setGlobalSlaTarget((float) $request->validated('global_sla_target_percent'));
        ReportCacheVersion::bump();

        return response()->json([
            'message' => 'Global SLA target updated successfully.',
            'data' => [
                'global_sla_target_percent' => $target,
            ],
        ]);
    }

    public function availabilityTrends(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->analytics->availabilityTrends(
                $request->dateRange(),
                $request->selectedMonitor(),
            ),
        ]);
    }

    public function exportPdf(ReportFilterRequest $request): Response
    {
        return $this->pdfGenerator->download(
            $request->dateRange(),
            $request->selectedMonitor(),
            $request->slaTargetOverride(),
        );
    }

    public function exportCsv(ReportFilterRequest $request): StreamedResponse
    {
        $type = $request->filled('type')
            ? (string) $request->input('type')
            : ReportCsvExporter::TYPE_MONITORS;

        return $this->csvExporter->stream(
            $type,
            $request->dateRange(),
            $request->selectedMonitor(),
            $request->slaTargetOverride(),
        );
    }
}
