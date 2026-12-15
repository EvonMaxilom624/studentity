<?php

namespace App\Infrastructure\Development;

use Illuminate\Console\Command;

final class InitializeDevelopment extends Command
{
    protected $signature = 'development:initialize';

    protected $description = 'Initialize isolated development metadata without seeding records or altering existing metadata';

    public function handle(): int
    {
        try {
            DevelopmentSchema::initialize(app('db')->connection('development')->getDatabase());
        } catch (\Throwable) {
            $this->error('Development initialization failed. Check connection and review existing metadata; no reset is performed.');

            return self::FAILURE;
        }
        $this->info('Development metadata verified. No student records created.');

        return self::SUCCESS;
    }
}
