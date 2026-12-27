<?php

namespace App\Http\Requests\Api\V1;

use App\Models\HeartbeatMonitor;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHeartbeatMonitorRequest extends FormRequest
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
        return [
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'expected_interval_minutes' => [
                'sometimes',
                'required',
                'integer',
                'min:'.HeartbeatMonitor::MIN_INTERVAL_MINUTES,
                'max:'.HeartbeatMonitor::MAX_INTERVAL_MINUTES,
            ],
            'grace_period_minutes' => [
                'sometimes',
                'required',
                'integer',
                'min:'.HeartbeatMonitor::MIN_GRACE_MINUTES,
                'max:'.HeartbeatMonitor::MAX_GRACE_MINUTES,
            ],
        ];
    }
}
