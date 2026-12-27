<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSecurityNotificationsRequest extends FormRequest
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
            'security_notify_new_device' => ['required', 'boolean'],
            'security_notify_failed_logins' => ['required', 'boolean'],
            'security_notify_mfa_changes' => ['required', 'boolean'],
            'security_notify_password_changed' => ['required', 'boolean'],
        ];
    }
}
