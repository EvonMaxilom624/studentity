<?php

namespace App\Infrastructure\Development;

use App\Models\DevelopmentAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class CreateDevelopmentAccount extends Command
{
    protected $signature = 'development:account {email?} {--role=reviewer} {--bootstrap : Use explicitly supplied bootstrap email/password hash, never overwrite an account}';

    protected $description = 'Provision an explicitly authorized developer/reviewer; no university roles';

    public function handle(): int
    {
        DevelopmentSchema::assertReady(app('db')->connection('development')->getDatabase());
        $bootstrap = $this->option('bootstrap');
        $email = strtolower(trim((string) ($bootstrap ? config('development.bootstrap_email') : $this->argument('email'))));
        $role = $bootstrap ? 'reviewer' : $this->option('role');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! in_array($role, ['developer', 'reviewer'], true)) {
            $this->error('Valid authorized email and development role required.');

            return self::FAILURE;
        }
        if (DevelopmentAccount::where('email', $email)->exists()) {
            $this->info('Account already exists; credentials and revocation unchanged.');

            return self::SUCCESS;
        }
        if ($bootstrap) {
            $hash = config('development.bootstrap_password_hash');
            if (! is_string($hash) || password_get_info($hash)['algoName'] !== 'bcrypt' || (password_get_info($hash)['options']['cost'] ?? 0) < 12) {
                $this->error('An explicitly supplied bcrypt password hash with cost at least 12 is required.');

                return self::FAILURE;
            }
        } else {
            if (! $this->input->isInteractive()) {
                $this->error('Use an interactive terminal; never pass a plaintext password as an argument.');

                return self::FAILURE;
            }
            $password = $this->secret('Authorized account password (at least 16 characters)');
            if (! is_string($password) || strlen($password) < 16 || strlen($password) > 72 || $password !== $this->secret('Confirm password')) {
                $this->error('Password length or confirmation invalid.');

                return self::FAILURE;
            }
            $hash = Hash::make($password, ['rounds' => 12]);
        }
        DevelopmentAccount::forceCreate(['_id' => (string) Str::uuid(), 'email' => $email, 'password' => $hash, 'role' => $role, 'enabled' => true]);
        $this->info('Authorized development account created; no institutional privileges assigned.');

        return self::SUCCESS;
    }
}
