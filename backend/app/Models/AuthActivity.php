<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'event_type',
    'ip_address',
    'user_agent',
    'device_hash',
    'metadata',
    'created_at',
])]
class AuthActivity extends Model
{
    public const UPDATED_AT = null;

    public const EVENT_LOGIN_SUCCEEDED = 'login_succeeded';

    public const EVENT_LOGIN_FAILED = 'login_failed';

    public const EVENT_MFA_CHALLENGE_ISSUED = 'mfa_challenge_issued';

    public const EVENT_MFA_VERIFIED = 'mfa_verified';

    public const EVENT_MFA_FAILED = 'mfa_failed';

    public const EVENT_RECOVERY_CODE_USED = 'recovery_code_used';

    public const EVENT_RECOVERY_CODES_REGENERATED = 'recovery_codes_regenerated';

    public const EVENT_LOGOUT = 'logout';

    public const EVENT_SESSION_REVOKED = 'session_revoked';

    public const EVENT_MFA_ENABLED = 'mfa_enabled';

    public const EVENT_MFA_DISABLED = 'mfa_disabled';

    public const EVENT_PASSWORD_CHANGED = 'password_changed';

    /**
     * @return array<int, string>
     */
    public static function allEventTypes(): array
    {
        return [
            self::EVENT_LOGIN_SUCCEEDED,
            self::EVENT_LOGIN_FAILED,
            self::EVENT_MFA_CHALLENGE_ISSUED,
            self::EVENT_MFA_VERIFIED,
            self::EVENT_MFA_FAILED,
            self::EVENT_RECOVERY_CODE_USED,
            self::EVENT_RECOVERY_CODES_REGENERATED,
            self::EVENT_LOGOUT,
            self::EVENT_SESSION_REVOKED,
            self::EVENT_MFA_ENABLED,
            self::EVENT_MFA_DISABLED,
            self::EVENT_PASSWORD_CHANGED,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
