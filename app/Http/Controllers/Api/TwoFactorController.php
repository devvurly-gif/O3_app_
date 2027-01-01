<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** Activation et retrait, par chaque utilisateur, de sa double authentification. */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor)
    {
    }

    public function setup(Request $request): JsonResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']]);

        $user = $request->user();

        if ($user->two_factor_enabled) {
            return response()->json(['message' => 'La double authentification est déjà active.'], 422);
        }

        $secret = $this->twoFactor->start($user);
        $issuer = 'O3 App' . (tenant('id') ? ' (' . tenant('id') . ')' : '');

        return response()->json([
            'secret'      => $secret,
            'otpauth_url' => 'otpauth://totp/' . rawurlencode($issuer . ':' . $user->email)
                . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        $codes = $this->twoFactor->confirm($request->user(), $data['code']);

        if ($codes === null) {
            return response()->json(['message' => 'Code incorrect. Vérifiez l’heure de votre téléphone.'], 422);
        }

        // Les sessions ouvertes sans second facteur se ferment, sauf celle-ci.
        $token = $request->user()->currentAccessToken();
        $current = $token instanceof PersonalAccessToken ? $token->getKey() : null;
        $request->user()->tokens()->when($current, fn ($q) => $q->whereKeyNot($current))->delete();

        return response()->json(['recovery_codes' => $codes]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']]);

        $this->twoFactor->disable($request->user());

        return response()->json(null, 204);
    }
}
