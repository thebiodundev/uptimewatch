<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class DisableMfaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'required_without:recovery_code', 'string', 'regex:/^\d{6}$/'],
            'recovery_code' => ['nullable', 'required_without:code', 'string', 'min:8', 'max:32'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $clean = preg_replace('/\s+/', '', $this->input('code'));
            $this->merge([
                'code' => $clean !== '' ? $clean : null,
            ]);
        }
        if (is_string($this->input('recovery_code')) && trim($this->input('recovery_code')) === '') {
            $this->merge(['recovery_code' => null]);
        }
    }
}
