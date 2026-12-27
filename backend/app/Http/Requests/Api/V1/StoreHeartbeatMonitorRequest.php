<?php

namespace App\Http\Requests\Api\V1;

use App\Models\HeartbeatMonitor;
use Illuminate\Foundation\Http\FormRequest;

class StoreHeartbeatMonitorRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'expected_interval_minutes' => [
                'required',
                'integer',
                'min:'.HeartbeatMonitor::MIN_INTERVAL_MINUTES,
                'max:'.HeartbeatMonitor::MAX_INTERVAL_MINUTES,
            ],
            'grace_period_minutes' => [
                'required',
                'integer',
                'min:'.HeartbeatMonitor::MIN_GRACE_MINUTES,
                'max:'.HeartbeatMonitor::MAX_GRACE_MINUTES,
            ],
        ];
    }
}
