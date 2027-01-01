<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Console\Command;

/** Dernier recours : un administrateur seul a perdu son téléphone et ses codes. */
class DisableTwoFactor extends Command
{
    protected $signature = 'users:disable-2fa {email} {--tenant= : Identifiant du tenant (sinon base centrale)}';
    protected $description = 'Retire la double authentification d\'un compte';

    public function handle(TwoFactorService $twoFactor): int
    {
        $run = function () use ($twoFactor): int {
            $user = User::where('email', $this->argument('email'))->first();

            if (! $user) {
                $this->error('Compte introuvable.');

                return self::FAILURE;
            }

            $twoFactor->disable($user);
            $user->tokens()->delete();
            $this->info('Double authentification retirée.');

            return self::SUCCESS;
        };

        if (! $this->option('tenant')) {
            return $run();
        }

        $tenant = Tenant::find($this->option('tenant'));

        if (! $tenant) {
            $this->error('Tenant introuvable.');

            return self::FAILURE;
        }

        return $tenant->run($run);
    }
}
