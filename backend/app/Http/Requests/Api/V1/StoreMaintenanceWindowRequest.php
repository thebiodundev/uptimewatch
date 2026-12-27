<?php

namespace App\Http\Requests\Api\V1;

use App\Models\MaintenanceWindow;
use App\Models\StatusPage;
use App\Services\StatusPages\MaintenanceTimezoneService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class StoreMaintenanceWindowRequest extends FormRequest
{
    private ?CarbonImmutable $resolvedStartUtc = null;

    private ?CarbonImmutable $resolvedEndUtc = null;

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

            $tzService = app(MaintenanceTimezoneService::class);
            $tz = (string) $this->input('timezone', 'UTC');

            $start = null;
            $end = null;

            try {
                $start = $tzService->parseLocalToUtc((string) $this->input('scheduled_start_at'), $tz)['utc'];
            } catch (InvalidArgumentException $exception) {
                $validator->errors()->add('scheduled_start_at', $exception->getMessage());
            }

            try {
                $end = $tzService->parseLocalToUtc((string) $this->input('scheduled_end_at'), $tz)['utc'];
            } catch (InvalidArgumentException $exception) {
                $validator->errors()->add('scheduled_end_at', $exception->getMessage());
            }

            if ($start !== null && $end !== null) {
                if ($end->lessThanOrEqualTo($start)) {
                    $validator->errors()->add('scheduled_end_at', 'The planned end time must be after the planned start time.');
                } else {
                    $this->resolvedStartUtc = $start;
                    $this->resolvedEndUtc = $end;
                }
            }
        });
    }

    public function startUtc(): CarbonImmutable
    {
        if ($this->resolvedStartUtc !== null) {
            return $this->resolvedStartUtc;
        }

        $tzService = app(MaintenanceTimezoneService::class);
        $tz = (string) $this->input('timezone', 'UTC');

        return $this->resolvedStartUtc = $tzService->parseLocalToUtc((string) $this->input('scheduled_start_at'), $tz)['utc'];
    }

    public function endUtc(): CarbonImmutable
    {
        if ($this->resolvedEndUtc !== null) {
            return $this->resolvedEndUtc;
        }

        $tzService = app(MaintenanceTimezoneService::class);
        $tz = (string) $this->input('timezone', 'UTC');

        return $this->resolvedEndUtc = $tzService->parseLocalToUtc((string) $this->input('scheduled_end_at'), $tz)['utc'];
    }
}
