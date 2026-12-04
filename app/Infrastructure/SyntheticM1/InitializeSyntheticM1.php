<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Console\Command;

final class InitializeSyntheticM1 extends Command
{
    protected $signature = 'studentity:synthetic-m1:init';

    protected $description = 'Initialize only the opt-in local synthetic M1 schema (no users or real approvals)';

    public function handle(): int
    {
        SyntheticSecuritySchema::check(app('db')->connection('mongodb')->getDatabase(), true);
        $this->info('Synthetic M1 schema ready. No account, notice approval or production service was provisioned.');

        return self::SUCCESS;
    }
}
