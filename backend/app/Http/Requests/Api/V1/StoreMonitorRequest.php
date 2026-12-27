<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Monitor;
use App\Rules\ExpectedStatusCodesRule;
use App\Rules\SafeMonitorUrl;
use Illuminate\Foundation\Http\FormRequest;

class StoreMonitorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $prepared = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $prepared['name'] = trim($this->input('name'));
        }

        if ($this->has('url') && is_string($this->input('url'))) {
            $prepared['url'] = trim($this->input('url'));
        }

        if ($this->has('description') && is_string($this->input('description'))) {
            $trimmed = trim($this->input('description'));
            $prepared['description'] = $trimmed === '' ? null : $trimmed;
        }

        if (! $this->has('check_interval') || $this->input('check_interval') === null || $this->input('check_interval') === '') {
            $prepared['check_interval'] = Monitor::DEFAULT_CHECK_INTERVAL;
        }

        if (! $this->has('timeout') || $this->input('timeout') === null || $this->input('timeout') === '') {
            $prepared['timeout'] = Monitor::DEFAULT_TIMEOUT;
        }

        if (! $this->has('expected_status_codes') || $this->input('expected_status_codes') === null) {
            $prepared['expected_status_codes'] = Monitor::DEFAULT_EXPECTED_STATUS_CODES;
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'url' => ['required', 'string', 'max:2048', new SafeMonitorUrl],
            'description' => ['nullable', 'string', 'max:1000'],
            'check_interval' => [
                'required',
                'integer',
                'min:'.Monitor::MIN_CHECK_INTERVAL,
                'max:'.Monitor::MAX_CHECK_INTERVAL,
            ],
            'timeout' => [
                'required',
                'integer',
                'min:'.Monitor::MIN_TIMEOUT,
                'max:'.Monitor::MAX_TIMEOUT,
            ],
            'expected_status_codes' => ['required', 'array', new ExpectedStatusCodesRule],
            'sla_target_percent' => [
                'nullable',
                'numeric',
                'min:'.config('reports.min_sla_target', 50.0),
                'max:'.config('reports.max_sla_target', 99.999),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function monitorAttributes(): array
    {
        $validated = $this->validated();

        $codes = array_values(array_unique(array_map(
            static fn (string|int $entry): string => trim((string) $entry),
            $validated['expected_status_codes'],
        )));

        return [
            'name' => $validated['name'],
            'url' => $validated['url'],
            'description' => $validated['description'] ?? null,
            'check_interval' => (int) $validated['check_interval'],
            'timeout' => (int) $validated['timeout'],
            'expected_status_codes' => $codes,
            'sla_target_percent' => isset($validated['sla_target_percent']) && $validated['sla_target_percent'] !== null
                ? round((float) $validated['sla_target_percent'], 3)
                : null,
            'is_active' => true,
        ];
    }
}
