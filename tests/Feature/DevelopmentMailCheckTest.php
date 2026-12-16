<?php

namespace Tests\Feature;

use App\Infrastructure\Development\DevelopmentMailCheck;
use App\Infrastructure\Development\DevelopmentMailTransport;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Actual Laravel/SDK serialization with a fake network boundary; no mailbox or DB touched. */
final class DevelopmentMailCheckTest extends TestCase
{
    private array $requests = [];

    private MockHandler $network;

    protected function setUp(): void
    {
        parent::setUp();
        config(['development.enabled' => true, 'development.mail_external_enabled' => true,
            'services.resend.key' => 're_test_not_a_real_credential', 'mail.from.address' => 'onboarding@resend.dev']);
        $this->network = new MockHandler([new Response(200, ['Content-Type' => 'application/json'], '{"id":"test-message"}')]);
        $stack = HandlerStack::create($this->network);
        $stack->push(Middleware::history($this->requests));
        $http = new Client(['handler' => $stack, 'timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false]);
        Mail::extend('development_resend', fn () => DevelopmentMailTransport::make($http));
        $this->app->make(Kernel::class)->registerCommand($this->app->make(DevelopmentMailCheck::class));
    }

    public function test_default_is_local_inspection_without_external_requests(): void
    {
        $this->artisan('development:mail-check')->expectsOutput('Local inspection only. No external delivery.')
            ->expectsOutput(DevelopmentMailCheck::SUBJECT)->expectsOutput(DevelopmentMailCheck::BODY)->assertSuccessful();
        self::assertSame([], $this->requests);
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        self::assertCount(1, $messages);
        self::assertSame(DevelopmentMailCheck::RECIPIENT, $messages->first()->getOriginalMessage()->getTo()[0]->getAddress());
    }

    public function test_https_transport_sends_only_fixed_static_message_to_authorized_recipient(): void
    {
        $this->artisan('development:mail-check', ['--send' => true])->expectsOutput('Provider accepted the check. Inbox receipt is not yet verified; confirm it in the authorized mailbox.')->assertSuccessful();
        self::assertCount(1, $this->requests);
        $request = $this->requests[0]['request'];
        self::assertSame('https://api.resend.com/emails', (string) $request->getUri());
        self::assertSame('POST', $request->getMethod());
        $body = json_decode((string) $request->getBody(), true, 64, JSON_THROW_ON_ERROR);
        self::assertSame([DevelopmentMailCheck::RECIPIENT], $body['to']);
        self::assertSame([], $body['cc']);
        self::assertSame([], $body['bcc']);
        self::assertSame([], $body['attachments']);
        self::assertSame(DevelopmentMailCheck::BODY, $body['text']);
    }

    public function test_disabled_missing_and_invalid_settings_fail_before_any_provider_request(): void
    {
        foreach ([['development.mail_external_enabled', false], ['services.resend.key', ''],
            ['mail.from.address', 'hello@example.com'], ['mail.from.address', 'admin@studentity.test'],
            ['mail.from.address', ['invalid']], ['mail.mailers.development_resend.transport', 'log']] as [$key, $value]) {
            $original = config($key);
            config([$key => $value]);
            $this->artisan('development:mail-check', ['--send' => true])->assertFailed();
            config([$key => $original]);
        }
        self::assertSame([], $this->requests);
    }

    public function test_hosted_environment_is_denied_even_with_credentials_and_opt_in(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('development:mail-check', ['--send' => true])
            ->expectsOutput('Local development access is required. Hosted delivery is not authorized by the local testing document.')->assertFailed();
        self::assertSame([], $this->requests);
    }

    public function test_provider_failure_is_generic_no_retry_and_no_false_receipt_claim(): void
    {
        $this->network->reset();
        $this->network->append(new Response(429, ['Content-Type' => 'application/json'], '{"statusCode":429,"message":"re_test_not_a_real_credential","name":"rate_limit_exceeded"}'));
        $this->artisan('development:mail-check', ['--send' => true])
            ->expectsOutput('Email check failed. No delivery claim; check provider settings privately. No automatic retry.')->assertFailed();
        self::assertCount(1, $this->requests);
    }
}
