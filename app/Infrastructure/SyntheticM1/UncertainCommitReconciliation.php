<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pure proposal-only intent keys and observation classification for
 * uncertain (dropped-request / dropped-reply) transaction commits.
 *
 * This class is the §1 policy of the IAM-06/07 uncertain-commit spec. It is
 * *additive*: it does not change how a service commit propagates a driver
 * error; it only accepts caller-supplied observations against pins and
 * cannot establish a durable commit or rollback by itself. It remains unbound and
 * fail-closed. It performs no mutation and never invents institutional state.
 */
final class UncertainCommitReconciliation
{
    /** Stable commit-outcome vocabulary. */
    public const COMMITTED = 'committed';

    public const ABORTED = 'aborted';

    public const UNKNOWN = 'unknown';

    /**
     * @param  array<string, mixed>  $intent  the exact pins that bound this intent
     */
    private function __construct(
        public readonly string $idempotencyKey,
        public readonly array $intent,
        public readonly string $targetRevision,
        public readonly string $operation,
    ) {}

    /**
     * Build a durable intent record with a purpose-bound, domain-separated,
     * *deterministic* idempotency key. The key is the command digest itself, so
     * a replay of the same request (same operation, actor, target revision and
     * closed input) deduplicates to the exact same key and outcome. No APP_KEY
     * fallback: the digest is the existing `SyntheticIdentityRegistry::hash`
     * domain primitive (sha256 canonical JSON), the same separation the
     * identity and registration crypto already use.
     *
     * @param  array<string, mixed>  $inputDigest  the canonical, closed input to bind
     */
    public static function intent(string $operation, string $actor, string $targetRevision, array $inputDigest): self
    {
        $command = SyntheticIdentityRegistry::hash([$operation, $actor, $targetRevision, $inputDigest, 'studentity-m1-uncertain-commit-v1']);

        return new self($command, ['operation' => $operation, 'actor' => $actor, 'target_revision' => $targetRevision, 'input_digest' => $command], $targetRevision, $operation);
    }

    /**
     * Rebuild an intent from a previously-persisted key and prove it still binds
     * the exact same operation / actor / revision / input. A key that no longer
     * matches the supplied pins means the intent was superseded (a different
     * request is now racing the same target), so the caller must not treat the
     * stale intent as reusable: fail closed with a conflict.
     */
    public static function fromKey(string $key, string $operation, string $actor, string $targetRevision, array $inputDigest): self
    {
        $command = SyntheticIdentityRegistry::hash([$operation, $actor, $targetRevision, $inputDigest, 'studentity-m1-uncertain-commit-v1']);
        if ($command !== $key) {
            // A key that no longer matches the supplied pins means this intent has
            // been superseded; fail closed with a conflict (semantically the 409
            // abort the service layer would raise), but raise it directly so this
            // pure policy primitive stays framework-independent and unit-testable.
            throw new HttpException(409, 'Uncertain-commit intent key does not match its pins');
        }

        return new self($command, ['operation' => $operation, 'actor' => $actor, 'target_revision' => $targetRevision, 'input_digest' => $command], $targetRevision, $operation);
    }

    /**
     * Classify a commit outcome from an observation of owned side-effects
     * taken against the exact intent pins.
     *
     * The state machine is bounded and fail-closed:
     *  - observed exactly the expected owned side-effects, at the pinned
     *    revision, not revoked and not a restored snapshot → committed
     *  - zero owned side-effects observed → unknown (never authorize replay)
     *  - anything else → unknown (no auto-resolution, no flip)
     *
     * @param  array{observed:int, expected:int, revision:string, revoked?:bool, restored?:bool}  $observation
     * @return array{outcome:string, retryable:bool}
     */
    public function classify(array $observation): array
    {
        $observed = (int) ($observation['observed'] ?? 0);
        $expected = (int) ($observation['expected'] ?? 0);
        $revision = (string) ($observation['revision'] ?? '');
        $revoked = (bool) ($observation['revoked'] ?? false);
        $restored = (bool) ($observation['restored'] ?? false);

        // No-op rule (AGENTS.md): a restored old snapshot or a revoked authority
        // must never flip an unknown intent to committed or revive retired state.
        if ($restored || $revoked) {
            return ['outcome' => self::UNKNOWN, 'retryable' => false];
        }
        // A pin that moved out from under this intent is not this intent's commit.
        if ($revision !== $this->targetRevision) {
            return ['outcome' => self::UNKNOWN, 'retryable' => false];
        }
        if ($observed === $expected && $expected > 0) {
            return ['outcome' => self::COMMITTED, 'retryable' => false];
        }
        if ($observed === 0) {
            return ['outcome' => self::UNKNOWN, 'retryable' => false];
        }

        return ['outcome' => self::UNKNOWN, 'retryable' => false];
    }
}
