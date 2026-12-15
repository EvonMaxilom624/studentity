<?php

namespace App\Infrastructure\SyntheticDemo;

use App\Infrastructure\SyntheticM1\EncryptedSessionLabSchema;
use App\Infrastructure\SyntheticM1\SyntheticSecuritySchema;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Console\Command;
use MongoDB\Database;

final class InitializeDemo extends Command
{
    protected $signature = 'studentity:student-demo:init';

    protected $description = 'Initialize fictional student-demo notices, choices and private draft schema; no accounts or real approvals';

    public function handle(): int
    {
        SyntheticSecuritySchema::check(app(SyntheticStaffAccess::class)->db(), true);
        app(DemoSetup::class)->initialize();
        EncryptedSessionLabSchema::ensure(
            new Database(app(SyntheticStaffAccess::class)->db()->getManager(), config('synthetic_m1.sessions')), true);
        $this->info('Student demo ready. Fictional notices/choices only; existing data retained.');

        return self::SUCCESS;
    }
}
