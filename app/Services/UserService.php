<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Laravel\Sanctum\PersonalAccessToken;

class UserService
{
    public function __construct(private UserRepositoryInterface $users)
    {
    }

    public function list(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->users->all(orderBy: 'name');
    }

    public function create(array $data): User
    {
        /** @var User $user */
        $user = $this->users->create($data);
        return $user;
    }

    public function update(User $user, array $data): User
    {
        if (array_key_exists('password', $data) && ($data['password'] === null || $data['password'] === '')) {
            unset($data['password']);
        }

        $demoted = isset($data['role_id']) && (int) $data['role_id'] !== (int) $user->role_id;
        if ($demoted || (array_key_exists('is_active', $data) && ! $data['is_active'])) {
            $this->keepAnAdmin($user);
        }

        // Un compte coupé, rétrogradé ou dont le mot de passe change ne garde
        // aucune session ouverte (sauf celle de qui se modifie lui-même).
        $revoke = isset($data['password'])
            || $demoted
            || (array_key_exists('is_active', $data) && ! $data['is_active']);

        $this->users->update($user, $data);

        if ($revoke) {
            $token = auth()->id() === $user->id ? auth()->user()?->currentAccessToken() : null;
            $current = $token instanceof PersonalAccessToken ? $token->getKey() : null;
            $user->tokens()->when($current, fn ($q) => $q->whereKeyNot($current))->delete();
        }

        return $user->fresh();
    }

    /**
     * @throws \Exception
     */
    public function delete(User $user, int $currentUserId): void
    {
        if ($user->id === $currentUserId) {
            throw new \LogicException('Cannot delete your own account.');
        }

        $this->keepAnAdmin($user);

        $user->tokens()->delete();
        $this->users->delete($user);
    }

    /** Refuse de couper, rétrograder ou supprimer le seul administrateur actif. */
    private function keepAnAdmin(User $user): void
    {
        if (! $user->isAdmin() || ! $user->is_active) {
            return;
        }

        $others = User::whereKeyNot($user->id)
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('name', 'admin'))
            ->exists();

        if (! $others) {
            throw new \LogicException('Impossible : c\'est le dernier administrateur actif. Donnez d\'abord ce rôle à un autre compte.');
        }
    }
}
