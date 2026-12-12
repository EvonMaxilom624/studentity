<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Documents\FileSecurityUnavailable;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Http\FoundationProblemResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class FoundationProblemResponseTest extends TestCase
{
    public function test_contract_bad_request_and_conflict_preserve_status_without_reflection(): void
    {
        foreach ([400 => 'bad_request', 409 => 'conflict'] as $status => $code) {
            $response = FoundationProblemResponse::render(new HttpException($status, 'synthetic-sensitive-record', null, ['X-Secret' => 'synthetic-sensitive', 'Retry-After' => '17']));
            self::assertSame($status, $response->getStatusCode());
            self::assertSame($code, $response->getData(true)['code']);
            self::assertStringNotContainsString('synthetic-sensitive', $response->getContent());
            self::assertFalse($response->headers->has('X-Secret'));
            self::assertFalse($response->headers->has('Retry-After'));
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_security_state_unavailable_maps_to_503_problem(): void
    {
        $response = FoundationProblemResponse::render(new SecurityStateUnavailable('synthetic-dsn'));

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $data = $response->getData(true);
        self::assertSame(['type', 'title', 'status', 'code', 'correlationId'], array_keys($data));
        self::assertSame('about:blank', $data['type']);
        self::assertSame('Security state unavailable', $data['title']);
        self::assertSame('security_state_unavailable', $data['code']);
        self::assertSame(503, $data['status']);
        self::assertTrue(Str::isUuid($data['correlationId']));
    }

    public function test_file_security_unavailable_maps_to_503_problem(): void
    {
        $response = FoundationProblemResponse::render(new FileSecurityUnavailable('synthetic-storage'));

        self::assertSame(503, $response->getStatusCode());
        $data = $response->getData(true);
        self::assertSame('security_state_unavailable', $data['code']);
        self::assertSame(503, $data['status']);
    }

    public function test_token_mismatch_maps_to_419_problem(): void
    {
        $response = FoundationProblemResponse::render(new TokenMismatchException);

        self::assertSame(419, $response->getStatusCode());
        $data = $response->getData(true);
        self::assertSame('csrf_mismatch', $data['code']);
        self::assertSame(419, $data['status']);
    }

    public function test_authentication_exception_maps_to_401_problem(): void
    {
        $response = FoundationProblemResponse::render(new AuthenticationException);

        self::assertSame(401, $response->getStatusCode());
        $data = $response->getData(true);
        self::assertSame('authentication_required', $data['code']);
        self::assertSame(401, $data['status']);
    }

    public function test_http_exception_maps_to_its_status_code(): void
    {
        $response = FoundationProblemResponse::render(new NotFoundHttpException);

        self::assertSame(404, $response->getStatusCode());
        $data = $response->getData(true);
        self::assertSame('not_found', $data['code']);
        self::assertSame(404, $data['status']);
    }

    public function test_unknown_exception_maps_to_500_problem(): void
    {
        $response = FoundationProblemResponse::render(new \RuntimeException('synthetic-unexpected'));

        self::assertSame(500, $response->getStatusCode());
        $data = $response->getData(true);
        self::assertSame('internal_error', $data['code']);
        self::assertSame(500, $data['status']);
    }

    public function test_429_retains_valid_integer_retry_after(): void
    {
        $error = new HttpException(429, '', null, ['Retry-After' => '17']);
        $response = FoundationProblemResponse::render($error);

        self::assertSame(429, $response->getStatusCode());
        self::assertSame('17', $response->headers->get('Retry-After'));
        $data = $response->getData(true);
        self::assertSame('throttled', $data['code']);
    }

    public function test_429_rejects_invalid_retry_after(): void
    {
        $error = new HttpException(429, '', null, ['Retry-After' => 'synthetic-secret']);
        $response = FoundationProblemResponse::render($error);

        self::assertSame(429, $response->getStatusCode());
        self::assertFalse($response->headers->has('Retry-After'));
    }

    public function test_429_rejects_injection_retry_after(): void
    {
        $error = new HttpException(429, '', null, ['Retry-After' => "secret\r\nInjected: true"]);
        $response = FoundationProblemResponse::render($error);

        self::assertSame(429, $response->getStatusCode());
        self::assertFalse($response->headers->has('Retry-After'));
    }

    public function test_each_call_generates_fresh_correlation_id(): void
    {
        $error = new \RuntimeException('synthetic');
        $first = FoundationProblemResponse::render($error)->getData(true);
        $second = FoundationProblemResponse::render($error)->getData(true);

        self::assertTrue(Str::isUuid($first['correlationId']));
        self::assertTrue(Str::isUuid($second['correlationId']));
        self::assertNotSame($first['correlationId'], $second['correlationId']);
    }

    public function test_response_contains_no_sensitive_raw_details(): void
    {
        $response = FoundationProblemResponse::render(new \RuntimeException('sensitive-secret-message'));

        $content = $response->getContent();
        self::assertStringNotContainsString('sensitive-secret-message', $content);
        $data = $response->getData(true);
        self::assertNotSame('sensitive-secret-message', $data['title']);
        self::assertNotSame('sensitive-secret-message', $data['code']);
    }

    public function test_http_exception_interface_is_safe_type(): void
    {
        $error = new class(403) extends \RuntimeException implements HttpExceptionInterface
        {
            public function __construct(int $code)
            {
                parent::__construct('synthetic', $code);
            }

            public function getStatusCode(): int
            {
                return 403;
            }

            public function getHeaders(): array
            {
                return [];
            }
        };
        $response = FoundationProblemResponse::render($error);

        self::assertSame(403, $response->getStatusCode());
        $data = $response->getData(true);
        self::assertSame('permission_denied', $data['code']);
    }

    /**
     * §2 (IAM-06/07 uncertain-commit): a driver exception carrying the
     * `UnknownTransactionCommitResult` label must be surfaced as a distinct 503
     * RFC 7807 problem, never a 200, and never echo the raw driver message.
     */
    public function test_uncertain_commit_result_maps_to_503_transaction_problem(): void
    {
        $error = self::labeledDriverException('UnknownTransactionCommitResult', 'commit result unknown; internal detail');
        $response = FoundationProblemResponse::render($error);

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $data = $response->getData(true);
        self::assertSame('about:blank', $data['type']);
        self::assertSame('Transaction commit result unknown', $data['title']);
        self::assertSame(503, $data['status']);
        self::assertSame('transaction_result_unknown', $data['code']);
        self::assertTrue(Str::isUuid($data['correlationId']));
        // Never echo the raw driver exception or any private message.
        self::assertStringNotContainsString('internal detail', $response->getContent());
    }

    /** A driver exception labeled with something other than unknown-commit must not hit the branch. */
    public function test_other_driver_label_falls_through_to_500(): void
    {
        $error = self::labeledDriverException('TransientTransactionError', 'transient detail');
        $response = FoundationProblemResponse::render($error);

        self::assertSame(500, $response->getStatusCode());
        $data = $response->getData(true);
        self::assertSame('internal_error', $data['code']);
    }

    /** Unlabeled driver exception behaves exactly as the pre-§2 floor: a 500. */
    public function test_unlabeled_driver_exception_falls_through_to_500(): void
    {
        $response = FoundationProblemResponse::render(new \MongoDB\Driver\Exception\RuntimeException('driver detail'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('internal_error', $response->getData(true)['code']);
    }

    /**
     * Construct a concrete driver `RuntimeException` and attach the driver error
     * label via its private `errorLabels` property (the driver interface has no
     * public label factory), so `hasErrorLabel()` reports true exactly as it
     * would for a real dropped-reply commit.
     */
    private static function labeledDriverException(string $label, string $message): \MongoDB\Driver\Exception\RuntimeException
    {
        $error = new \MongoDB\Driver\Exception\RuntimeException($message);
        $property = new \ReflectionProperty($error, 'errorLabels');
        $property->setAccessible(true);
        $property->setValue($error, [$label]);

        return $error;
    }
}
