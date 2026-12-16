<?php

namespace Tests\Feature;

use App\Infrastructure\Development\ReviewerDraftStore;
use App\Models\DevelopmentAccount;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\DevelopmentBrowser;
use Tests\TestCase;

final class DevelopmentProfileWorkflowTest extends TestCase
{
    use DevelopmentBrowser { tearDown as protected cleanupDevelopmentFixture; }

    private function draft(int $revision = 0): array
    {
        return ['workspaceContext' => app('auth')->guard('development')->check() ? $this->callBrowser('GET', '/api/v1/development/workspace')->json('workspaceContext') : '',
            'revision' => $revision, 'formVersion' => 'reviewer-draft-v1', 'requestId' => (string) Str::uuid(),
            'profile' => ['name' => 'Reviewer fixture', 'city' => '', 'about' => ''],
            'questionnaire' => ['preference' => 'practice', 'goal' => 'Review my own workflow', 'note' => '']];
    }

    public function test_saved_drafts_round_trip_encrypted_and_retain_history(): void
    {
        $this->login();
        $this->callBrowser('GET', '/api/v1/development/workspace')->assertOk()->assertJsonPath('revision', 0)->assertJsonPath('profile.name', '')->assertJsonPath('state', 'draft');
        $data = $this->draft() + ['_token' => $this->token()];
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data)->assertOk()->assertJsonPath('revision', 1);
        app('auth')->forgetGuards();
        $this->callBrowser('GET', '/api/v1/development/workspace')->assertOk()->assertJsonPath('profile.name', 'Reviewer fixture')->assertJsonPath('questionnaire.goal', 'Review my own workflow');
        $row = $this->database->selectCollection('development_profile_revisions')->findOne(['account_id' => $this->accountId, 'revision' => 1]);
        self::assertNotNull($row);
        self::assertStringNotContainsString('Reviewer fixture', $row['ciphertext']->getData());
        self::assertSame('profile.draft.saved', $row['action']);
        $next = $this->draft(1) + ['_token' => $this->token()];
        $next['profile']['name'] = 'Updated reviewer fixture';
        $this->callBrowser('PUT', '/api/v1/development/workspace', $next)->assertOk()->assertJsonPath('revision', 2);
        self::assertSame(2, $this->database->selectCollection('development_profile_revisions')->countDocuments(['account_id' => $this->accountId]));
        $this->callBrowser('GET', '/api/v1/development/workspace/history')->assertOk()->assertJsonPath('revisions.0.revision', 2)->assertJsonMissingPath('revisions.0.ciphertext');
        $this->callBrowser('GET', '/api/v1/development/workspace/revisions/1')->assertOk()->assertJsonPath('profile.name', 'Reviewer fixture');
    }

    public function test_retry_is_idempotent_and_conflicting_or_stale_writes_are_rejected(): void
    {
        $this->login();
        $data = $this->draft() + ['_token' => $this->token()];
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data)->assertOk()->assertJsonPath('revision', 1);
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data)->assertOk()->assertJsonPath('revision', 1);
        $changed = $data;
        $changed['profile']['name'] = 'Different content';
        $this->callBrowser('PUT', '/api/v1/development/workspace', $changed)->assertConflict();
        $changed['requestId'] = (string) Str::uuid();
        $this->callBrowser('PUT', '/api/v1/development/workspace', $changed)->assertConflict();
        self::assertSame(1, $this->database->selectCollection('development_profile_revisions')->countDocuments(['account_id' => $this->accountId]));
    }

    public function test_identity_injection_unknown_fields_and_invalid_answers_are_rejected(): void
    {
        $this->login();
        $data = $this->draft() + ['_token' => $this->token()];
        foreach (['accountId', 'role', 'verified', 'systemId', 'submitted'] as $key) {
            $this->callBrowser('PUT', '/api/v1/development/workspace', $data + [$key => 'forged'])->assertUnprocessable();
        }
        $data['profile']['studentId'] = 'forged';
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data)->assertUnprocessable();
        unset($data['profile']['studentId']);
        $data['questionnaire']['preference'] = 'invalid';
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data)->assertUnprocessable();
        $data = $this->draft() + ['_token' => $this->token()];
        $data['profile']['about'] = str_repeat('x', 501);
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data)->assertUnprocessable();
        $data = $this->draft() + ['_token' => $this->token()];
        $data['formVersion'] = 'official-student-form';
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data)->assertUnprocessable();
        $this->postJson('/api/v1/development/workspace/submit')->assertNotFound();
        self::assertSame(0, $this->database->selectCollection('development_profile_revisions')->countDocuments(['account_id' => $this->accountId]));
    }

    public function test_anonymous_csrf_foreign_access_and_revoked_sessions_are_denied(): void
    {
        $this->callBrowser('GET', '/api/v1/development/workspace')->assertUnauthorized();
        $this->login();
        $this->callBrowser('PUT', '/api/v1/development/workspace', $this->draft())->assertStatus(419);
        $this->callBrowser('GET', '/api/v1/development/workspace?accountId='.(string) Str::uuid())->assertUnprocessable();
        $this->callBrowser('GET', '/api/v1/development/workspace/revisions/123')->assertNotFound();
        $this->database->selectCollection('development_accounts')->updateOne(['_id' => $this->accountId], ['$inc' => ['session_epoch' => 1]]);
        $this->callBrowser('PUT', '/api/v1/development/workspace', $this->draft() + ['_token' => $this->token()])->assertUnauthorized();
    }

    public function test_two_real_processes_cannot_create_duplicate_initial_revisions(): void
    {
        $dir = storage_path('framework/testing/reviewer-draft-'.$this->accountId);
        if (! is_dir(dirname($dir))) {
            mkdir(dirname($dir), 0770, true);
        }
        self::assertTrue(mkdir($dir, 0770));
        $workers = [];
        $ids = [];
        try {
            for ($i = 0; $i < 2; $i++) {
                $id = (string) Str::uuid();
                $ids[] = $id;
                $process = proc_open([PHP_BINARY, base_path('tests/Support/development-draft-worker.php')], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                self::assertIsResource($process);
                fwrite($pipes[0], json_encode(['accountId' => $this->accountId, 'requestId' => $id]));
                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);
                $workers[] = [$process, $pipes];
            }
            $deadline = microtime(true) + 15;
            while (! is_file($dir.'/'.$ids[0].'.ready') || ! is_file($dir.'/'.$ids[1].'.ready')) {
                if (microtime(true) > $deadline) {
                    self::fail('Local concurrency workers did not reach the barrier.');
                }usleep(10000);
                clearstatcache();
            }
            file_put_contents($dir.'/go', 'go');
            $codes = [];
            foreach ($workers as [$process,$pipes]) {
                $deadline = microtime(true) + 20;
                $output = '';
                do {
                    $output .= stream_get_contents($pipes[1]);
                    $state = proc_get_status($process);
                    if (microtime(true) > $deadline) {
                        self::fail('Concurrency worker exceeded its bound.');
                    }if ($state['running']) {
                        usleep(10000);
                    }
                } while ($state['running']);
                $output .= stream_get_contents($pipes[1]);
                $codes[] = trim($output);
            }
            sort($codes);
            self::assertSame(['200', '409'], $codes);
            self::assertSame(1, $this->database->selectCollection('development_profile_revisions')->countDocuments(['account_id' => $this->accountId]));
        } finally {
            foreach ($workers as [$process,$pipes]) {
                if (proc_get_status($process)['running']) {
                    proc_terminate($process);
                }foreach ([1, 2] as $n) {
                    fclose($pipes[$n]);
                }proc_close($process);
            }
            foreach ($ids as $id) {
                if (is_file($dir.'/'.$id.'.ready')) {
                    unlink($dir.'/'.$id.'.ready');
                }
            }
            if (is_file($dir.'/go')) {
                unlink($dir.'/go');
            }rmdir($dir);
        }
    }

    public function test_other_reviewers_history_is_not_visible_and_revocation_fence_rejects_direct_save(): void
    {
        $other = (string) Str::uuid();
        try {
            DevelopmentAccount::forceCreate(['_id' => $other, 'email' => $other.'@reviewer.invalid', 'password' => Hash::make('Fixture-password-not-used!'), 'role' => 'reviewer', 'enabled' => true]);
            $data = $this->draft();
            app(ReviewerDraftStore::class)->save($other, 0, $data);
            $this->login();
            $this->callBrowser('GET', '/api/v1/development/workspace')->assertOk()->assertJsonPath('revision', 0);
            $this->callBrowser('GET', '/api/v1/development/workspace/revisions/1')->assertNotFound();
            $this->callBrowser('GET', '/api/v1/development/workspace/history')->assertOk()->assertJsonCount(0, 'revisions');
            $this->database->selectCollection('development_accounts')->updateOne(['_id' => $this->accountId], ['$inc' => ['session_epoch' => 1]]);
            try {
                app(ReviewerDraftStore::class)->save($this->accountId, 0, $data);
                self::fail('Revoked session saved a draft.');
            } catch (HttpExceptionInterface $e) {
                self::assertSame(401, $e->getStatusCode());
            }
        } finally {
            $this->database->selectCollection('development_profile_revisions')->deleteMany(['account_id' => $other]);
            $this->database->selectCollection('development_accounts')->deleteOne(['_id' => $other]);
        }
    }

    public function test_tampered_or_misbound_ciphertext_fails_closed_without_leaking_answers(): void
    {
        $this->login();
        $data = $this->draft() + ['_token' => $this->token()];
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data)->assertOk();
        $collection = $this->database->selectCollection('development_profile_revisions');
        $row = $collection->findOne(['account_id' => $this->accountId, 'revision' => 1]);
        $collection->updateOne(['_id' => $row['_id']], ['$set' => ['ciphertext' => new Binary('invalid encrypted content')]]);
        $response = $this->callBrowser('GET', '/api/v1/development/workspace')->assertStatus(503);
        self::assertStringNotContainsString('Reviewer fixture', $response->getContent());
        $collection->updateOne(['_id' => $row['_id']], ['$set' => ['ciphertext' => $row['ciphertext'], 'definition_hash' => str_repeat('0', 64)]]);
        $this->callBrowser('GET', '/api/v1/development/workspace')->assertStatus(503);
    }

    public function test_stale_tab_cannot_save_private_answers_after_an_account_switch(): void
    {
        $this->login();
        $stale = $this->draft();
        $other = (string) Str::uuid();
        try {
            DevelopmentAccount::forceCreate(['_id' => $other, 'email' => $other.'@reviewer.invalid', 'password' => Hash::make('Authorized-reviewer-test-password!'), 'role' => 'reviewer', 'enabled' => true]);
            $this->callBrowser('POST', '/api/v1/development/login', ['email' => $other.'@reviewer.invalid', 'password' => 'Authorized-reviewer-test-password!', '_token' => $this->token()])->assertOk();
            $this->callBrowser('PUT', '/api/v1/development/workspace', $stale + ['_token' => $this->token()])->assertConflict();
            self::assertSame(0, $this->database->selectCollection('development_profile_revisions')->countDocuments(['account_id' => $other]));
            $stale['workspaceContext'] = 'tampered-context';
            $this->callBrowser('PUT', '/api/v1/development/workspace', $stale + ['_token' => $this->token()])->assertConflict();
        } finally {
            $this->database->selectCollection('development_profile_revisions')->deleteMany(['account_id' => $other]);
            $this->database->selectCollection('development_accounts')->deleteOne(['_id' => $other]);
        }
    }

    public function test_optional_note_only_sections_are_saved_without_inventing_required_fields(): void
    {
        $this->login();
        $data = $this->draft();
        $data['profile'] = ['name' => '', 'city' => '', 'about' => 'Reviewer workflow check'];
        $data['questionnaire'] = ['preference' => '', 'goal' => '', 'note' => 'Reviewer persistence check'];
        $this->callBrowser('PUT', '/api/v1/development/workspace', $data + ['_token' => $this->token()])->assertOk()
            ->assertJsonPath('requirements.1.state', 'saved')->assertJsonPath('requirements.2.state', 'saved')
            ->assertJsonPath('requirements.0.state', 'unavailable')->assertJsonPath('requirements.3.state', 'unavailable');
        $this->callBrowser('GET', '/api/v1/development/workspace')->assertOk()->assertJsonPath('requirements.1.state', 'saved')->assertJsonPath('requirements.2.state', 'saved');
    }

    protected function tearDown(): void
    {
        try {
            if ($this->database && isset($this->accountId)) {
                $this->database->selectCollection('development_profile_revisions')->deleteMany(['account_id' => $this->accountId]);
            }
        } finally {
            $this->cleanupDevelopmentFixture();
        }
    }
}
