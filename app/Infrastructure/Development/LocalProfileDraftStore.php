<?php

namespace App\Infrastructure\Development;

use MongoDB\Database;

final class LocalProfileDraftStore extends ReviewerDraftStore
{
    protected const COLLECTION = 'profile_revisions';

    protected function form(): string
    {
        return LocalProfileForm::class;
    }

    protected function db(): Database
    {
        $db = LocalProfileSchema::database();
        LocalProfileSchema::assertReady($db);

        return $db;
    }
}
