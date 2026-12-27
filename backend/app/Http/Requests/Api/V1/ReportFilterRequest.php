<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Monitor;
use App\Services\Reports\ReportDateRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class ReportFilterRequest extends FormRequest
{
    private ?ReportDateRange $resolvedRange = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $minSla = (float) config('reports.min_sla_target', 50.0);
        $maxSla = (float) config('reports.max_sla_target', 99.999);

        return [
            'range' => ['nullable', 'string', Rule::in(ReportDateRange::PRESETS)],
            'from' => ['nullable', 'string', 'max:64'],
            'to' => ['nullable', 'string', 'max:64'],
            'monitor_id' => ['nullable', 'integer', 'exists:monitors,id'],
            'sla_target' => ['nullable', 'numeric', "min:{$minSla}", "max:{$maxSla}"],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'checks_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'incidents_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'type' => ['nullable', 'string', Rule::in(['checks', 'incidents', 'uptime', 'response_times', 'monitors'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $preset = $this->filled('range') ? (string) $this->input('range') : ReportDateRange::PRESET_30D;
            $from = $this->filled('from') ? (string) $this->input('from') : null;
            $to = $this->filled('to') ? (string) $this->input('to') : null;

            // If user provided custom from/to without explicit range, infer custom
            if (! $this->filled('range') && ($from !== null || $to !== null)) {
                $preset = ReportDateRange::PRESET_CUSTOM;
            }

            try {
                $this->resolvedRange = ReportDateRange::resolve($preset, $from, $to);
            } catch (InvalidArgumentException $exception) {
                $validator->errors()->add('range', $exception->getMessage());
            }
        });
    }

    public function dateRange(): ReportDateRange
    {
        if ($this->resolvedRange !== null) {
            return $this->resolvedRange;
        }

        $preset = $this->filled('range') ? (string) $this->input('range') : ReportDateRange::PRESET_30D;
        $from = $this->filled('from') ? (string) $this->input('from') : null;
        $to = $this->filled('to') ? (string) $this->input('to') : null;

        if (! $this->filled('range') && ($from !== null || $to !== null)) {
            $preset = ReportDateRange::PRESET_CUSTOM;
        }

        return $this->resolvedRange = ReportDateRange::resolve($preset, $from, $to);
    }

    public function selectedMonitor(): ?Monitor
    {
        if (! $this->filled('monitor_id')) {
            return null;
        }

        return Monitor::query()->find((int) $this->input('monitor_id'));
    }

    public function slaTargetOverride(): ?float
    {
        if (! $this->filled('sla_target')) {
            return null;
        }

        return round((float) $this->input('sla_target'), 3);
    }

    public function pageNumber(string $key = 'page'): int
    {
        return max(1, (int) $this->input($key, 1));
    }

    public function perPage(int $default = 15): int
    {
        return max(1, min(100, (int) $this->input('per_page', $default)));
    }
}
