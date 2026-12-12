<?php

namespace App\Infrastructure\SyntheticDemo;

use App\Infrastructure\SyntheticM1\SyntheticSecuritySchema;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Console\Command;

final class InitializeDemo extends Command
{
    protected $signature = 'studentity:student-demo:init';

    protected $description = 'Initialize fictional student-demo notices, choices and private draft schema; no accounts or real approvals';

    public function handle(): int
    {
        SyntheticSecuritySchema::check(app(SyntheticStaffAccess::class)->db(), true);
        app(DemoSetup::class)->initialize();
        $this->info('Student demo ready. Fictional notices/choices only; existing data retained.');

        return self::SUCCESS;
    }
}
