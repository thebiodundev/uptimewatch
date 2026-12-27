<?php

namespace App\Http\Requests\Api\V1;

use App\Models\NotificationSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdateNotificationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $prepared = [];

        if ($this->has('email_recipient') && is_string($this->input('email_recipient'))) {
            $trimmed = trim($this->input('email_recipient'));
            $prepared['email_recipient'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('telegram_chat_id') && is_string($this->input('telegram_chat_id'))) {
            $trimmed = trim($this->input('telegram_chat_id'));
            $prepared['telegram_chat_id'] = $trimmed === '' ? null : $trimmed;
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email_enabled' => ['required', 'boolean'],
            'email_recipient' => ['nullable', 'required_if:email_enabled,true', 'string', 'email', 'max:255'],
            'email_notify_down' => ['required', 'boolean'],
            'email_notify_recovered' => ['required', 'boolean'],
            'telegram_enabled' => ['required', 'boolean'],
            'telegram_chat_id' => [
                'nullable',
                'required_if:telegram_enabled,true',
                'string',
                'max:64',
                'regex:/^-?\d{5,20}$/',
            ],
            'telegram_notify_down' => ['required', 'boolean'],
            'telegram_notify_recovered' => ['required', 'boolean'],
            'notify_on_down' => ['sometimes', 'boolean'],
            'notify_on_recovery' => ['sometimes', 'boolean'],
            'max_retry_attempts' => [
                'sometimes',
                'integer',
                'min:'.NotificationSetting::MIN_RETRIES,
                'max:'.NotificationSetting::MAX_RETRIES,
            ],
            'retry_backoff_seconds' => [
                'sometimes',
                'integer',
                'min:'.NotificationSetting::MIN_BACKOFF_SECONDS,
                'max:'.NotificationSetting::MAX_BACKOFF_SECONDS,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email_recipient.required_if' => 'An email recipient address is required when email notifications are enabled.',
            'telegram_chat_id.required_if' => 'A Telegram chat ID is required when Telegram notifications are enabled.',
            'telegram_chat_id.regex' => 'Telegram chat ID must be a valid numeric chat or group identifier (e.g. 123456789 or -1001234567890).',
        ];
    }
}
