<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SendTestTelegramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('chat_id') && is_string($this->input('chat_id'))) {
            $trimmed = trim($this->input('chat_id'));
            $this->merge(['chat_id' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'chat_id' => ['nullable', 'string', 'max:64', 'regex:/^-?\d{5,20}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'chat_id.regex' => 'Telegram chat ID must be a valid numeric identifier.',
        ];
    }
}
