<?php

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ProvisionLocalRoleAccounts extends Command
{
    protected $signature = 'studentity:local-accounts {--role= : system_admin, coordinator or student; default all three} {--initialize-only : Create pending accounts with unrevealed random passwords; no normal sign-in allowed}';

    protected $description = 'Provision developer-controlled local role tests; never hosted or institutional accounts';

    public function handle(LocalRoleAccountService $service): int
    {
        if (! LocalRoleAccounts::enabled()) {
            $this->error('Explicit local test-account runtime required.');

            return self::FAILURE;
        }
        $roles = $this->option('role') ? [$this->option('role')] : array_keys(LocalRoleAccounts::ROLES);
        if (array_diff($roles, array_keys(LocalRoleAccounts::ROLES))) {
            $this->error('Unsupported role.');

            return self::FAILURE;
        }
        if (! $this->option('initialize-only') && ! $this->input->isInteractive()) {
            $this->error('Use an interactive terminal for temporary passwords; no plaintext arguments or logs.');

            return self::FAILURE;
        }
        try {
            SyntheticSecuritySchema::check(app('db')->connection('mongodb')->getDatabase());
            LocalRoleAccounts::schema(app('db')->connection('mongodb')->getDatabase(), true);
            foreach ($roles as $role) {
                $existing = app(SyntheticStaffAccess::class)->authority()->selectCollection('local_test_accounts_v1')->findOne(['scope' => LocalRoleAccounts::scope(), 'role' => $role]);
                if ($existing && $existing['state'] === 'completed') {
                    $this->info(LocalRoleAccounts::alias($role).' already configured; credentials and roles unchanged.');

                    continue;
                }
                if ($this->option('initialize-only')) {
                    if ($existing) {
                        $this->info(LocalRoleAccounts::alias($role).' is pending; unchanged.');

                        continue;
                    }
                    $service->provision($role);
                } else {
                    $temporary = $this->secret('Enter a password-manager-generated TEMPORARY password for '.LocalRoleAccounts::alias($role).' (16-72 bytes)');
                    $confirmation = $this->secret('Confirm temporary password');
                    if (! is_string($temporary) || ! is_string($confirmation) || ! hash_equals($temporary, $confirmation)) {
                        $this->error('Temporary password confirmation differs.');

                        return self::FAILURE;
                    }
                    $service->prepare($role, $temporary);
                    unset($temporary, $confirmation);
                }
                $this->info(LocalRoleAccounts::alias($role).' created/prepared; first-password setup required within 24 hours.');
            }
        } catch (HttpExceptionInterface $error) {
            $this->error('Account conflict or invalid setup; no existing role was reactivated. Status '.$error->getStatusCode());

            return self::FAILURE;
        } catch (\Throwable) {
            $this->error('Local setup unavailable. Review metadata/authority; no reset or repair performed.');

            return self::FAILURE;
        }
        $this->info('Local tests only. Open /synthetic/m1 to replace the temporary password, then sign in. Staff must enroll TOTP. No university authority.');

        return self::SUCCESS;
    }
}
