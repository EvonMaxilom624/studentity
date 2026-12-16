<?php

namespace App\Infrastructure\Development;

use Illuminate\Console\Command;

final class InitializeLocalProfiles extends Command
{
    protected $signature = 'development:local-profiles:init';

    protected $description = 'Add isolated local profile metadata only; no accounts, seeds or official approvals';

    public function handle(): int
    {
        try {
            LocalProfileSchema::initialize();
        } catch (\Throwable) {
            $this->error('Local profile initialization failed; no reset or repair performed.');

            return self::FAILURE;
        }
        $this->info('Local profile metadata verified. No profile records or role accounts created.');

        return self::SUCCESS;
    }
}
