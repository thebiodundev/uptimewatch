<?php

namespace App\Http\Requests\Api\V1;

use App\Models\StatusPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStatusPageServiceRequest extends FormRequest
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
            'monitor_id' => [
                'nullable',
                'required_without:heartbeat_monitor_id',
                'prohibits:heartbeat_monitor_id',
                'integer',
                Rule::exists('monitors', 'id')->whereNull('deleted_at'),
                Rule::unique('status_page_services', 'monitor_id')
                    ->where('status_page_id', $page?->id ?? 0),
            ],
            'heartbeat_monitor_id' => [
                'nullable',
                'required_without:monitor_id',
                'prohibits:monitor_id',
                'integer',
                Rule::exists('heartbeat_monitors', 'id')->whereNull('deleted_at'),
                Rule::unique('status_page_services', 'heartbeat_monitor_id')
                    ->where('status_page_id', $page?->id ?? 0),
            ],
            'display_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'is_visible' => ['sometimes', 'boolean'],
        ];
    }
}
