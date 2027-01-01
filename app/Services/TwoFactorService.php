<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Double authentification par application (TOTP, RFC 6238) et codes de secours.
 */
class TwoFactorService
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIOD = 30;
    private const MAX_ATTEMPTS = 5;

    /** Nouveau secret, pas encore actif tant qu'un code n'a pas été confirmé. */
    public function start(User $user): string
    {
        $secret = '';
        for ($i = 0; $i < 32; $i++) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }

        $user->forceFill([
            'two_factor_secret'         => $secret,
            'two_factor_confirmed_at'   => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step'      => null,
        ])->save();

        return $secret;
    }

    /** @return array<int, string>|null les codes de secours, montrés une seule fois ; null si le code est faux */
    public function confirm(User $user, string $code): ?array
    {
        if (! $user->two_factor_secret || ! $this->verifyTotp($user, $code)) {
            return null;
        }

        $codes = array_map(fn () => strtoupper(Str::random(5) . '-' . Str::random(5)), range(1, 8));

        $user->forceFill([
            'two_factor_confirmed_at'   => now(),
            'two_factor_recovery_codes' => array_map(fn (string $c) => hash('sha256', $c), $codes),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret'         => null,
            'two_factor_confirmed_at'   => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step'      => null,
        ])->save();
    }

    /**
     * Vérifie un code de connexion (application ou secours), avec un plafond
     * d'essais par compte : le plafond par adresse IP ne suffit pas.
     *
     * @throws ValidationException
     */
    public function challenge(User $user, string $code): void
    {
        $key = 'two-factor:' . (function_exists('tenant') ? tenant('id') : '') . ':' . $user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['code' => ['Trop d’essais. Réessayez dans quelques minutes.']]);
        }

        if (! $this->verifyTotp($user, $code) && ! $this->useRecoveryCode($user, $code)) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['code' => ['Code incorrect.']]);
        }

        RateLimiter::clear($key);
    }

    /** Code à six chiffres d'un secret pour une tranche de 30 secondes donnée. */
    public function codeAt(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split(substr($bits, 0, strlen($bits) - strlen($bits) % 8), 8) as $byte) {
            $key .= chr((int) bindec($byte));
        }

        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function currentStep(): int
    {
        return intdiv(now()->getTimestamp(), self::PERIOD);
    }

    private function verifyTotp(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        $now = $this->currentStep();

        // Une tranche avant et après, pour les horloges un peu décalées ; un code déjà servi ne repasse pas.
        for ($step = $now - 1; $step <= $now + 1; $step++) {
            if ($step > (int) $user->two_factor_last_step
                && hash_equals($this->codeAt($user->two_factor_secret, $step), (string) $code)) {
                $user->forceFill(['two_factor_last_step' => $step])->save();

                return true;
            }
        }

        return false;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];
        $hash = hash('sha256', strtoupper(trim($code)));

        if (! in_array($hash, $codes, true)) {
            return false;
        }

        $user->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$hash]))])->save();

        return true;
    }
}
