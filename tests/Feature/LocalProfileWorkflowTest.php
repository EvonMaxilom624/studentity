<?php

namespace Tests\Feature;

use App\Infrastructure\Development\LocalProfileDraftStore;
use App\Infrastructure\Development\LocalProfileForm;
use App\Infrastructure\Development\LocalProfileSchema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\DevelopmentBrowser;
use Tests\TestCase;

final class LocalProfileWorkflowTest extends TestCase
{
    use DevelopmentBrowser { setUp as setupDevelopmentFixture;
        tearDown as cleanupDevelopmentFixture; }

    protected function setUp(): void
    {
        $this->setupDevelopmentFixture();
        config(['development.local_profiles_enabled' => true]);
        LocalProfileSchema::initialize();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->accountId)) {
                LocalProfileSchema::database()->selectCollection('profile_revisions')->deleteMany(['account_id' => $this->accountId]);
            }
        } finally {
            $this->cleanupDevelopmentFixture();
        }
    }

    private function payload(int $revision = 0): array
    {
        $workspace = $this->callBrowser('GET', '/api/v1/development/local-profile')->assertOk()->json();

        return ['revision' => $revision, 'requestId' => (string) Str::uuid(), 'formVersion' => LocalProfileForm::VERSION,
            'workspaceContext' => $workspace['workspaceContext'], ...LocalProfileForm::blank(), '_token' => $this->token()];
    }

    public function test_local_full_form_round_trips_encrypted_with_immutable_history_and_false_answers(): void
    {
        $this->login();
        $input = $this->payload();
        $input['profile']['full_name'] = 'Local reviewer fixture';
        $input['profile']['postal_address'] = 'Test barangay, Test city, Test province';
        $input['profile']['senior_high_attended'] = false;
        $input['profile']['tertiary_vocational_attended'] = false;
        $input['questionnaire']['bsit_first_choice'] = false;
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertOk()
            ->assertJsonPath('revision', 1)->assertJsonPath('questionnaire.bsit_first_choice', false)
            ->assertJsonPath('completion.required', 11)->assertJsonPath('completion.answered', 5);
        $row = LocalProfileSchema::database()->selectCollection('profile_revisions')->findOne(['account_id' => $this->accountId]);
        self::assertStringNotContainsString('Local reviewer fixture', $row['ciphertext']->getData());
        $this->callBrowser('GET', '/api/v1/development/local-profile')->assertOk()->assertJsonPath('profile.full_name', 'Local reviewer fixture');
        $this->callBrowser('GET', '/api/v1/development/local-profile/history')->assertOk()->assertJsonCount(1, 'revisions');
        $next = $this->payload(1);
        $next['profile']['full_name'] = 'Changed local fixture';
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $next)->assertOk()->assertJsonPath('revision', 2);
        $this->callBrowser('GET', '/api/v1/development/local-profile/revisions/1')->assertOk()->assertJsonPath('profile.full_name', 'Local reviewer fixture');
        $this->callBrowser('GET', '/api/v1/development/workspace')->assertOk()->assertJsonPath('revision', 0);
    }

    public function test_school_pathways_and_required_questionnaire_denominator(): void
    {
        $this->login();
        $input = $this->payload();
        $input['profile']['senior_high_attended'] = true;
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertOk()
            ->assertJsonPath('profile.last_school_pathway', 'senior_high')->assertJsonPath('completion.required', 14);
        $both = $this->payload(1);
        $both['profile']['senior_high_attended'] = true;
        $both['profile']['tertiary_vocational_attended'] = true;
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $both)->assertOk()->assertJsonPath('completion.required', 17);
        foreach (LocalProfileForm::definition()['sections'] as $section => $fields) {
            foreach ($fields as $field) {
                if ($field['required']) {
                    $both[$section][$field['key']] = $field['type'] === 'boolean' ? true : 'Local test response';
                }
            }
        }
        $both['profile']['last_school_pathway'] = 'tertiary_vocational';
        $both['revision'] = 2;
        $both['requestId'] = (string) Str::uuid();
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $both)->assertOk()->assertJsonPath('completion.answered', 17);
    }

    public function test_unknown_fields_hidden_answers_invalid_types_and_unattended_path_are_rejected(): void
    {
        $this->login();
        $base = $this->payload();
        $bad = [];
        $bad[] = ['profile', 'role', 'system_administrator'];
        $bad[] = ['profile', 'senior_high_school', 'Hidden value'];
        $bad[] = ['profile', 'senior_high_attended', 'false'];
        $bad[] = ['profile', 'last_school_pathway', 'senior_high'];
        $bad[] = ['questionnaire', 'bsit_motivation', str_repeat('x', 2001)];
        foreach ($bad as [$section, $field, $value]) {
            $input = $base;
            $input[$section][$field] = $value;
            $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertUnprocessable();
        }
        self::assertSame(0, LocalProfileSchema::database()->selectCollection('profile_revisions')->countDocuments(['account_id' => $this->accountId]));
    }

    public function test_context_and_request_id_do_not_cross_workspaces_or_allow_stale_overwrites(): void
    {
        $this->login();
        $input = $this->payload();
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertOk()->assertJsonPath('revision', 1);
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertOk()->assertJsonPath('revision', 1);
        $input['profile']['full_name'] = 'Changed retry';
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertConflict();
        $input['requestId'] = (string) Str::uuid();
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertConflict();
        $input = $this->payload(1);
        $input['workspaceContext'] = $this->callBrowser('GET', '/api/v1/development/workspace')->json('workspaceContext');
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertConflict();
    }

    public function test_local_feature_flag_host_and_current_session_remain_default_deny(): void
    {
        $this->callBrowser('GET', '/api/v1/development/local-profile')->assertUnauthorized();
        $this->login();
        $input = $this->payload();
        unset($input['_token']);
        $this->callBrowser('PUT', '/api/v1/development/local-profile', $input)->assertStatus(419);
        config(['development.local_profiles_enabled' => false]);
        $this->callBrowser('GET', '/api/v1/development/local-profile')->assertNotFound();
        config(['development.local_profiles_enabled' => true]);
        $this->database->selectCollection('development_accounts')->updateOne(['_id' => $this->accountId], ['$set' => ['enabled' => false]]);
        $this->callBrowser('GET', '/api/v1/development/local-profile')->assertUnauthorized();
        $this->getJson('http://studentity.onrender.com/api/v1/development/local-profile')->assertNotFound();
    }

    public function test_local_cross_database_write_fence_rejects_revoked_account_without_insert(): void
    {
        $this->login();
        $data = $this->payload();
        $this->database->selectCollection('development_accounts')->updateOne(['_id' => $this->accountId], ['$inc' => ['session_epoch' => 1]]);
        try {
            app(LocalProfileDraftStore::class)->save($this->accountId, 0, $data);
            self::fail('Revoked epoch wrote a local profile.');
        } catch (HttpExceptionInterface $error) {
            self::assertSame(401, $error->getStatusCode());
        }
        self::assertSame(0, LocalProfileSchema::database()->selectCollection('profile_revisions')->countDocuments(['account_id' => $this->accountId]));
    }

    public function test_two_real_processes_cannot_create_duplicate_local_profile_revisions(): void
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
                fwrite($pipes[0], json_encode(['accountId' => $this->accountId, 'requestId' => $id, 'mode' => 'local-profile']));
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
            self::assertSame(1, LocalProfileSchema::database()->selectCollection('profile_revisions')->countDocuments(['account_id' => $this->accountId]));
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
}
