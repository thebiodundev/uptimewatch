<?php

namespace App\Http\Requests\Api\V1;

use App\Models\IncidentUpdate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePublicIncidentRequest extends FormRequest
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
            'monitor_id' => ['required', 'integer', Rule::exists('monitors', 'id')->whereNull('deleted_at')],
            'public_title' => ['required', 'string', 'min:1', 'max:255'],
            'public_description' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['sometimes', 'boolean'],
            'initial_update_status' => ['sometimes', 'string', Rule::in(IncidentUpdate::STATUSES)],
        ];
    }
}
