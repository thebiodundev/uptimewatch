<?php

namespace App\Services\Security;

use App\Models\MfaRecoveryCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecoveryCodeService
{
    public const CODE_COUNT = 10;

    // Unambiguous uppercase alphabet (excludes 0, O, 1, I, L)
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Generate 10 new high-entropy recovery codes, replace any existing codes,
     * store ONLY SHA-256 hashes, and return the plaintext codes ONCE.
     *
     * @return array<int, string>
     */
    public function generateForUser(User $user): array
    {
        $plainCodes = [];
        $rows = [];
        $now = now()->utc();

        for ($i = 0; $i < self::CODE_COUNT; $i++) {
            $code = $this->generateSingleCode();
            $plainCodes[] = $code;
            $rows[] = [
                'user_id' => $user->id,
                'code_hash' => $this->hash($code),
                'used_at' => null,
                'created_at' => $now,
            ];
        }

        DB::transaction(static function () use ($user, $rows): void {
            MfaRecoveryCode::query()->where('user_id', $user->id)->delete();
            MfaRecoveryCode::query()->insert($rows);
        });

        return $plainCodes;
    }

    /**
     * Atomically validate and consume a single unused recovery code.
     * Uses constant-time hash comparison and row locking to prevent concurrent replay.
     */
    public function consume(User $user, string $submittedCode): bool
    {
        $normalized = $this->normalize($submittedCode);
        if (strlen($normalized) < 8) {
            return false;
        }

        $targetHash = hash('sha256', $normalized);

        return DB::transaction(static function () use ($user, $targetHash): bool {
            $unusedCodes = MfaRecoveryCode::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->lockForUpdate()
                ->get();

            $matched = null;
            foreach ($unusedCodes as $record) {
                if (hash_equals($record->code_hash, $targetHash)) {
                    $matched = $record;
                }
            }

            if ($matched === null) {
                return false;
            }

            $matched->update(['used_at' => now()->utc()]);

            return true;
        });
    }

    public function remainingCount(User $user): int
    {
        return MfaRecoveryCode::query()
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->count();
    }

    public function deleteAllForUser(User $user): void
    {
        MfaRecoveryCode::query()->where('user_id', $user->id)->delete();
    }

    public function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)) ?? '');
    }

    private function hash(string $code): string
    {
        return hash('sha256', $this->normalize($code));
    }

    private function generateSingleCode(): string
    {
        $alphabet = self::ALPHABET;
        $maxIndex = strlen($alphabet) - 1;
        $chars = '';

        for ($i = 0; $i < 10; $i++) {
            $chars .= $alphabet[random_int(0, $maxIndex)];
        }

        return substr($chars, 0, 5).'-'.substr($chars, 5, 5);
    }
}
