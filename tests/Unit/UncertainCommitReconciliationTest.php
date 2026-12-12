<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Infrastructure\SyntheticM1\UncertainCommitReconciliation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class UncertainCommitReconciliationTest extends TestCase
{
    public function test_intent_generates_deterministic_purpose_bound_idempotency_key(): void
    {
        $input = ['digest' => 'sha256-synthetic-test-input-v1'];
        $first = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', $input);
        $second = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', $input);

        self::assertSame($first->idempotencyKey, $second->idempotencyKey);
        self::assertSame('notice_acknowledge', $first->operation);
        self::assertSame('rev-1', $first->targetRevision);
        // The key is a purpose-bound sha256 digest (hex, 64 chars) of the closed
        // intent pins; distinct inputs must produce distinct keys.
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first->idempotencyKey);
        $distinct = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-2', $input);
        self::assertNotSame($first->idempotencyKey, $distinct->idempotencyKey);
    }

    public function test_from_key_verifies_exact_pins_and_fails_closed_on_tampering(): void
    {
        $input = ['digest' => 'sha256-synthetic-test-input-v1'];
        $intent = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', $input);

        $reconstructed = UncertainCommitReconciliation::fromKey($intent->idempotencyKey, 'notice_acknowledge', 'user-1', 'rev-1', $input);
        self::assertSame($intent->idempotencyKey, $reconstructed->idempotencyKey);

        $this->expectException(HttpException::class);
        UncertainCommitReconciliation::fromKey('tampered-key-sha256', 'notice_acknowledge', 'user-1', 'rev-1', $input);
    }

    public function test_classify_exact_observed_side_effects_matches_committed(): void
    {
        $intent = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', ['d' => 1]);
        $classified = $intent->classify([
            'observed' => 1,
            'expected' => 1,
            'revision' => 'rev-1',
        ]);

        self::assertSame(UncertainCommitReconciliation::COMMITTED, $classified['outcome']);
        self::assertFalse($classified['retryable']);
    }

    public function test_classify_zero_observed_side_effects_stays_unknown_without_retry(): void
    {
        $intent = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', ['d' => 1]);
        $classified = $intent->classify([
            'observed' => 0,
            'expected' => 1,
            'revision' => 'rev-1',
        ]);

        self::assertSame(UncertainCommitReconciliation::UNKNOWN, $classified['outcome']);
        self::assertFalse($classified['retryable']);
    }

    public function test_classify_restored_snapshot_fails_closed_to_unknown(): void
    {
        $intent = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', ['d' => 1]);
        $classified = $intent->classify([
            'observed' => 1,
            'expected' => 1,
            'revision' => 'rev-1',
            'restored' => true,
        ]);

        self::assertSame(UncertainCommitReconciliation::UNKNOWN, $classified['outcome']);
        self::assertFalse($classified['retryable']);
    }

    public function test_classify_revoked_authority_fails_closed_to_unknown(): void
    {
        $intent = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', ['d' => 1]);
        $classified = $intent->classify([
            'observed' => 1,
            'expected' => 1,
            'revision' => 'rev-1',
            'revoked' => true,
        ]);

        self::assertSame(UncertainCommitReconciliation::UNKNOWN, $classified['outcome']);
        self::assertFalse($classified['retryable']);
    }

    public function test_classify_stale_or_advanced_revision_fails_closed_to_unknown(): void
    {
        $intent = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', ['d' => 1]);
        $classified = $intent->classify([
            'observed' => 1,
            'expected' => 1,
            'revision' => 'rev-2',
        ]);

        self::assertSame(UncertainCommitReconciliation::UNKNOWN, $classified['outcome']);
        self::assertFalse($classified['retryable']);
    }

    public function test_classify_unexpected_observation_count_fails_closed_to_unknown(): void
    {
        $intent = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', ['d' => 1]);
        $classified = $intent->classify([
            'observed' => 2,
            'expected' => 1,
            'revision' => 'rev-1',
        ]);

        self::assertSame(UncertainCommitReconciliation::UNKNOWN, $classified['outcome']);
        self::assertFalse($classified['retryable']);
    }

    public function test_missing_revision_never_confirms_commit(): void
    {
        $intent = UncertainCommitReconciliation::intent('notice_acknowledge', 'user-1', 'rev-1', ['d' => 1]);
        self::assertSame(['outcome' => 'unknown', 'retryable' => false], $intent->classify(['observed' => 1, 'expected' => 1]));
    }
}
