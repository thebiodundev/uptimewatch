<?php

namespace App\Http\Requests\Api\V1;

use App\Models\IncidentUpdate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIncidentUpdateRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(IncidentUpdate::STATUSES)],
            'message' => ['required', 'string', 'min:1', 'max:2000'],
            'is_public' => ['sometimes', 'boolean'],
            'resolve_incident' => ['sometimes', 'boolean'],
        ];
    }
}
