<?php

namespace Tests\Feature;

use Tests\Support\DevelopmentBrowser;
use Tests\TestCase;

final class DevelopmentFormPreviewTest extends TestCase
{
    use DevelopmentBrowser;

    public function test_preview_requires_current_authorized_reviewer_and_never_exposes_source_paths(): void
    {
        $this->callBrowser('GET', '/api/v1/development/form-preview')->assertUnauthorized();
        $this->login();
        $response = $this->callBrowser('GET', '/api/v1/development/form-preview?scenario=both')
            ->assertOk()->assertJsonPath('studentCollectionAllowed', false)->assertJsonPath('officialSubmissionAllowed', false)
            ->assertJsonCount(19, 'questions')->assertJsonPath('proposedRequiredCount', 17);
        self::assertStringNotContainsString('C:', $response->getContent());
        self::assertStringNotContainsString('ciphertext', $response->getContent());
        $this->database->selectCollection('development_accounts')->updateOne(['_id' => $this->accountId], ['$set' => ['enabled' => false]]);
        $this->callBrowser('GET', '/api/v1/development/form-preview')->assertUnauthorized();
    }

    public function test_preview_rejects_answers_and_unknown_scenarios_without_draft_writes(): void
    {
        $this->login();
        $before = $this->database->selectCollection('development_profile_revisions')->countDocuments([]);
        foreach (['scenario=unknown', 'scenario[]=both', 'scenario=both&full_name=blocked', 'activate=true'] as $query) {
            $this->callBrowser('GET', '/api/v1/development/form-preview?'.$query)->assertUnprocessable();
        }
        $this->callBrowser('GET', '/api/v1/development/form-preview', ['answers' => ['full_name' => 'blocked']])->assertUnprocessable();
        $this->callBrowser('POST', '/api/v1/development/form-preview', ['_token' => $this->token()])->assertStatus(405);
        $this->callBrowser('GET', '/api/v1/development/form-preview?scenario=senior_high')->assertOk();
        self::assertSame($before, $this->database->selectCollection('development_profile_revisions')->countDocuments([]));
    }
}
