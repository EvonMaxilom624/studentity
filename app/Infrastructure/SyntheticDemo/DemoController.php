<?php

namespace App\Infrastructure\SyntheticDemo;

use App\Infrastructure\SyntheticM1\SyntheticLoginLimiter;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationCrypto;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Http\Request;

final class DemoController
{
    private function closed(Request $r, array $keys): void
    {
        abort_if(array_diff(array_keys($r->all()), [...$keys, '_token']) !== [], 422);
    }

    public function bootstrap(Request $r)
    {
        return response()->json(['verificationChannel' => app()->environment('local', 'testing') ? 'local-mailbox' : 'unavailable', 'programs' => DemoSetup::PROGRAMS, 'noticeVersion' => config('synthetic_demo.namespace'), 'noticeText' => DemoSetup::NOTICE, 'pendingChallenge' => $r->session()->get('student_demo.challenge')])->header('Cache-Control', 'no-store');
    }

    public function register(Request $r, SyntheticRegistrationService $registration)
    {
        abort_unless(app()->environment('local', 'testing'), 503, 'Email delivery is not configured.');
        abort_unless((new SyntheticLoginLimiter(app(SyntheticStaffAccess::class)->db()))->attempt('demo-registration:'.config('synthetic_demo.namespace').':'.hash('sha256', $r->ip())), 429, '', ['Retry-After' => '60']);
        $result = $registration->start($r->except('_token'));
        $r->session()->put('student_demo.challenge', $result['challengeId']);

        return response()->json($result, 202)->header('Cache-Control', 'no-store');
    }

    public function code(Request $r, SyntheticRegistrationCrypto $crypto)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $this->closed($r, []);
        $id = $r->session()->get('student_demo.challenge');
        abort_unless(is_string($id), 404);
        $access = app(SyntheticStaffAccess::class);
        $challenge = $access->db()->selectCollection('auth_challenges')->findOne(['_id' => $id, 'purpose' => 'synthetic.registration.email.v1', 'consumed_at' => ['$exists' => false], '$expr' => ['$gt' => ['$expires_at', '$$NOW']]]);
        abort_unless($challenge, 404);
        $mail = $access->authority()->selectCollection('registration_mailbox_v1')->findOne(['_id' => $id]);
        abort_unless($mail, 404);
        $cipher = $crypto->cipher();

        return response()->json(json_decode($cipher->open($mail['ciphertext'], $cipher->keyId, 'synthetic.registration.mailbox.v1:'.$id), true, 16, JSON_THROW_ON_ERROR))->header('Cache-Control', 'no-store');
    }

    public function verify(Request $r, SyntheticRegistrationService $registration)
    {
        $this->closed($r, ['oneTimeCode']);
        $data = $r->validate(['oneTimeCode' => ['required', 'string', 'regex:/\A[0-9]{6}\z/D']]);
        $id = $r->session()->get('student_demo.challenge');
        abort_unless(is_string($id), 409);
        $result = $registration->verify($id, $data['oneTimeCode']);
        $r->session()->forget('student_demo.challenge');

        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    public function workspace(Request $r, DemoDrafts $drafts)
    {
        $this->closed($r, []);

        return response()->json($drafts->workspace((string) $r->user('sanctum')->getAuthIdentifier(), hash('sha256', $r->session()->getId())))->header('Cache-Control', 'no-store');
    }

    public function save(Request $r, DemoDrafts $drafts)
    {
        $this->closed($r, ['revision', 'profile', 'questionnaire']);
        $data = $r->validate(['revision' => 'required|integer|min:0|max:2147483646', 'profile' => 'required|array:displayName,city,about',
            'profile.displayName' => 'present|nullable|string|max:80', 'profile.city' => 'present|nullable|string|max:80', 'profile.about' => 'present|nullable|string|max:500',
            'questionnaire' => 'required|array:preference,goal,note', 'questionnaire.preference' => 'present|nullable|in:reading,practice,discussion',
            'questionnaire.goal' => 'present|nullable|string|max:500', 'questionnaire.note' => 'present|nullable|string|max:500']);

        return response()->json($drafts->workspace((string) $r->user('sanctum')->getAuthIdentifier(), hash('sha256', $r->session()->getId()), $data))->header('Cache-Control', 'no-store');
    }
}
