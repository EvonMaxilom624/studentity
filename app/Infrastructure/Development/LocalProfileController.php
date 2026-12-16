<?php

namespace App\Infrastructure\Development;

final class LocalProfileController extends ReviewerDraftController
{
    protected function form(): string
    {
        return LocalProfileForm::class;
    }

    protected function store(ReviewerDraftStore $store): ReviewerDraftStore
    {
        return new LocalProfileDraftStore;
    }
}
