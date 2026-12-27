<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SendTestEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('recipient') && is_string($this->input('recipient'))) {
            $trimmed = trim($this->input('recipient'));
            $this->merge(['recipient' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'recipient' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }
}
