<?php

namespace App\Http\Controllers;

use Illuminate\Validation\Rules\Password;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private AuthService $auth)
    {
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
            'code'     => ['nullable', 'string', 'max:20'],
        ]);

        $result = $this->auth->login($request->email, $request->password, $request->input('code'));

        return response()->json($result);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user());

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->auth->getProfile($request->user()));
    }

    /** Reprise après une mise en veille de la caisse : aucun jeton n'est émis. */
    public function verifyPassword(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password']]);

        return response()->json(['ok' => true]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . $request->user()->id],
        ]);

        $request->user()->update($data);

        return response()->json($this->auth->getProfile($request->user()->fresh()));
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password'         => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();

        $user->update(['password' => $request->password]);

        // Changer son mot de passe est le geste de quelqu'un qui soupçonne une
        // compromission. Sans cette révocation, un jeton volé restait valide
        // jusqu'à son expiration — douze heures pendant lesquelles le
        // changement ne servait à rien.
        $current = $user->currentAccessToken();
        $user->tokens()->when($current, fn ($q) => $q->whereKeyNot($current->getKey()))->delete();

        return response()->json(['message' => 'Mot de passe modifié avec succès.']);
    }
}
