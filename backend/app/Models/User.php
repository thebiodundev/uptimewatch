<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'password',
    'mfa_secret',
    'mfa_pending_secret',
    'mfa_confirmed_at',
    'mfa_last_used_window',
])]
#[Hidden([
    'password',
    'remember_token',
    'mfa_secret',
    'mfa_pending_secret',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'mfa_pending_secret' => 'encrypted',
            'mfa_confirmed_at' => 'datetime',
            'mfa_last_used_window' => 'integer',
        ];
    }

    public function hasMfaEnabled(): bool
    {
        return $this->mfa_confirmed_at !== null
            && is_string($this->mfa_secret)
            && $this->mfa_secret !== '';
    }

    /**
     * @return HasMany<MfaRecoveryCode, $this>
     */
    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(MfaRecoveryCode::class);
    }

    /**
     * @return HasMany<MfaChallenge, $this>
     */
    public function mfaChallenges(): HasMany
    {
        return $this->hasMany(MfaChallenge::class);
    }

    /**
     * @return HasMany<AuthActivity, $this>
     */
    public function authActivities(): HasMany
    {
        return $this->hasMany(AuthActivity::class);
    }
}
