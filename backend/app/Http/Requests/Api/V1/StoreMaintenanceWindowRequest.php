<?php

namespace App\Http\Requests\Api\V1;

use App\Models\MaintenanceWindow;
use App\Models\StatusPage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMaintenanceWindowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var ?StatusPage $page */
        $page = $this->route('statusPage');

        return [
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scheduled_start_at' => ['required', 'string', 'max:64'],
            'scheduled_end_at' => ['required', 'string', 'max:64'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'status' => ['sometimes', 'string', Rule::in(MaintenanceWindow::STATUSES)],
            'is_public' => ['sometimes', 'boolean'],
            'service_ids' => ['sometimes', 'array'],
            'service_ids.*' => [
                'integer',
                Rule::exists('status_page_services', 'id')->where('status_page_id', $page?->id ?? 0),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $tz = (string) $this->input('timezone', 'UTC');
            try {
                $start = $this->parseToUtc((string) $this->input('scheduled_start_at'), $tz);
                $end = $this->parseToUtc((string) $this->input('scheduled_end_at'), $tz);

                if ($end->lessThanOrEqualTo($start)) {
                    $validator->errors()->add('scheduled_end_at', 'The planned end time must be after the planned start time.');
                }
            } catch (\Throwable) {
                $validator->errors()->add('scheduled_start_at', 'Provide valid start and end timestamps.');
            }
        });
    }

    public function parseToUtc(string $value, string $timezone): CarbonImmutable
    {
        // If input carries explicit timezone offset or trailing Z, preserve it; otherwise interpret in $timezone
        if (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', trim($value)) === 1) {
            return CarbonImmutable::parse($value)->utc();
        }

        return CarbonImmutable::parse($value, $timezone)->utc();
    }
}
