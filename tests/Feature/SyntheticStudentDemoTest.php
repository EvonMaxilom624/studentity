<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Infrastructure\SyntheticDemo\DemoSetup;
use Illuminate\Support\Env;
use MongoDB\Client;
use MongoDB\Database;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticStudentDemoTest extends SyntheticM1TestCase
{
    private array $registered = [];

    protected function setUp(): void
    {
        Env::getRepository()->set('STUDENTITY_STUDENT_DEMO', 'true');
        parent::setUp();
        config(['synthetic_demo.namespace' => $this->id, 'synthetic_m1.notice_namespace' => $this->id,
            'synthetic_m1.registration_key' => 'base64:'.base64_encode(random_bytes(32))]);
        if (class_exists(DemoSetup::class)) {
            app(DemoSetup::class)->initialize();
        }
    }

    private function csrf(): string
    {
        $cookie = $this->cookie($this->get('/sanctum/csrf-cookie')->assertNoContent());
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase(config('synthetic_m1.sessions'))->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function register(): string
    {
        $csrf = $this->csrf();
        $setup = $this->getJson('/api/v1/demo/bootstrap')->assertOk()->json();
        $program = $setup['programs'][0];
        $r = $this->postJson('/api/v1/demo/registrations', ['email' => 'demo-'.$this->id.'@example.invalid', 'password' => 'synthetic-demo-password',
            'programId' => $program['id'], 'departmentId' => $program['departmentId'], 'yearLevel' => 1, 'classification' => 'Incoming Freshman',
            'noticeVersion' => $setup['noticeVersion'], 'termsVersion' => $setup['noticeVersion'], 'acknowledged' => true, '_token' => $csrf])->assertStatus(202);
        $this->registered[] = $r->json('challengeId');

        return $csrf;
    }

    private function loginRegistered(): string
    {
        $csrf = $this->register();
        $mail = $this->getJson('/api/v1/demo/verification-code')->assertOk()->json();
        $this->postJson('/api/v1/demo/verify', ['oneTimeCode' => $mail['oneTimeCode'], '_token' => $csrf])->assertOk();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $r = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => 'demo-'.$this->id.'@example.invalid', 'password' => 'synthetic-demo-password', '_token' => $csrf])->assertOk();
        $this->cookie($r);

        return $this->csrf();
    }

    private function draft(int $revision = 0): array
    {
        return ['revision' => $revision, 'profile' => ['displayName' => 'Alex Demo', 'city' => 'Sample City', 'about' => 'A fictional student.'],
            'questionnaire' => ['preference' => 'practice', 'goal' => 'Build a synthetic project', 'note' => 'Example answers only.']];
    }

    public function test_student_can_register_verify_login_save_reload_and_logout(): void
    {
        $csrf = $this->loginRegistered();
        $this->getJson('/api/v1/demo/workspace')->assertOk()->assertJsonPath('revision', 0);
        $this->putJson('/api/v1/demo/draft', $this->draft() + ['_token' => $csrf])->assertOk()->assertJsonPath('revision', 1)->assertJsonPath('profile.displayName', 'Alex Demo');
        $this->getJson('/api/v1/demo/workspace')->assertOk()->assertJsonPath('questionnaire.goal', 'Build a synthetic project')->assertJsonPath('requirements.1.status', 'done')->assertJsonPath('requirements.2.status', 'done');
        $this->cookie($this->deleteJson('/api/v1/auth/sessions/current', ['_token' => $csrf])->assertOk());
        $this->getJson('/api/v1/demo/workspace')->assertUnauthorized();
        $csrf = $this->csrf();
        $r = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => 'demo-'.$this->id.'@example.invalid', 'password' => 'synthetic-demo-password', '_token' => $csrf])->assertOk();
        $this->cookie($r);
        $this->getJson('/api/v1/demo/workspace')->assertOk()->assertJsonPath('revision', 1)->assertJsonPath('profile.displayName', 'Alex Demo');
    }

    public function test_save_requires_csrf_and_ownership_and_rejects_stale_revision(): void
    {
        $csrf = $this->loginRegistered();
        $this->putJson('/api/v1/demo/draft', $this->draft())->assertStatus(419);
        $this->putJson('/api/v1/demo/draft', $this->draft() + ['userId' => $this->id, '_token' => $csrf])->assertStatus(422);
        $this->putJson('/api/v1/demo/draft', $this->draft() + ['_token' => $csrf])->assertOk();
        $this->putJson('/api/v1/demo/draft', $this->draft() + ['_token' => $csrf])->assertStatus(409);
        $this->getJson('/api/v1/demo/workspace')->assertOk()->assertJsonPath('revision', 1);
        $a = new Database($this->db->getManager(), config('synthetic_m1.authority'));
        $a->selectCollection('sessions')->updateMany(['user' => $this->registered[0]], ['$set' => ['revoked' => true]]);
        $this->putJson('/api/v1/demo/draft', $this->draft(1) + ['_token' => $csrf])->assertUnauthorized();
    }

    public function test_demo_mailbox_is_owned_by_the_initiating_anonymous_session(): void
    {
        $this->register();
        $ownerCookie = $this->defaultCookies['studentity_synthetic_m1'];
        unset($this->defaultCookies['studentity_synthetic_m1']);
        app('auth')->forgetGuards();
        app('session')->forgetDrivers();
        $this->csrf();
        $this->getJson('/api/v1/demo/verification-code')->assertNotFound();
        $this->withCookie('studentity_synthetic_m1', $ownerCookie);
        app('auth')->forgetGuards();
        app('session')->forgetDrivers();
        $this->getJson('/api/v1/demo/verification-code')->assertOk();
        config(['synthetic_demo.enabled' => false]);
        $this->getJson('/api/v1/demo/bootstrap')->assertNotFound();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->db)) {
                $a = new Database($this->db->getManager(), config('synthetic_m1.authority'));
                foreach ($this->registered as $id) {
                    foreach (['credentials', 'role_grants', 'user_emails', 'user_sessions', 'notice_acknowledgments'] as $name) {
                        $this->db->selectCollection($name)->deleteMany(['user_id' => $id]);
                    }
                    $this->db->selectCollection('users')->deleteOne(['_id' => $id]);
                    $this->db->selectCollection('auth_challenges')->deleteOne(['_id' => $id]);
                    $this->db->selectCollection('audit_events')->deleteMany(['$or' => [['actor_user_id' => $id], ['target_id' => $id]]]);
                    foreach (['accounts', 'system_ids_v1', 'identity_subjects_v1', 'registration_mailbox_v1'] as $name) {
                        $a->selectCollection($name)->deleteOne(['_id' => $id]);
                    }
                    $a->selectCollection('sessions')->deleteMany(['user' => $id]);
                    (new Database($this->db->getManager(), 'studentity_synthetic_demo'))->selectCollection('student_drafts_v1')->deleteOne(['_id' => $id]);
                }
                $a->selectCollection('academic_catalogue')->deleteOne(['_id' => $this->id]);
            }
        } finally {
            Env::getRepository()->clear('STUDENTITY_STUDENT_DEMO');
            parent::tearDown();
        }
    }
}
