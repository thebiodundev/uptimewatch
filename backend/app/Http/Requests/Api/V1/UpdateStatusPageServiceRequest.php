<?php

namespace App\Http\Requests\Api\V1;

use App\Models\StatusPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStatusPageServiceRequest extends FormRequest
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
            'status_page_group_id' => [
                'sometimes',
                'integer',
                Rule::exists('status_page_groups', 'id')->where('status_page_id', $page?->id ?? 0),
            ],
            'display_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'is_visible' => ['sometimes', 'boolean'],
        ];
    }
}
