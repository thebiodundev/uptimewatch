<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateIncidentPublicRequest extends FormRequest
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
            'is_public' => ['required', 'boolean'],
            'public_title' => ['nullable', 'string', 'max:255'],
            'public_description' => ['nullable', 'string', 'max:2000'],
            'public_resolution_message' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
