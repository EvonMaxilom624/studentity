<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use MongoDB\Database;
use MongoDB\Operation\FindOneAndUpdate;

/** Shared fixed-window bounds for the synthetic runtime only. Expiry is checked in MongoDB. */
final class SyntheticLoginLimiter
{
    public function __construct(private Database $database, private string $collection = 'login_limits')
    {
        if (! in_array($collection, ['login_limits', 'mfa_attempt_limits_v1'], true)
            || ($collection === 'mfa_attempt_limits_v1' && $database->getDatabaseName() !== 'studentity_synthetic_m1_authority')) {
            throw new \LogicException('Unsupported synthetic limiter.');
        }
    }

    public function attempt(string $key, int $limit = 5, int $seconds = 60): bool
    {
        if ($limit < 1 || $limit > 5 || $seconds < 1 || $seconds > 60) {
            throw new \LogicException('Unsupported synthetic limit.');
        }
        $expired = ['$lte' => [['$ifNull' => ['$expires', '$$NOW']], '$$NOW']];
        $row = $this->database->selectCollection($this->collection)->findOneAndUpdate(['_id' => $key], [['$set' => [
            'attempts' => ['$cond' => [$expired, 1, ['$min' => [$limit + 1, ['$add' => [['$ifNull' => ['$attempts', 0]], 1]]]]]],
            'expires' => ['$cond' => [$expired, ['$dateAdd' => ['startDate' => '$$NOW', 'unit' => 'second', 'amount' => $seconds]], '$expires']],
        ]]], ['upsert' => true, 'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);

        return $row['attempts'] <= $limit;
    }
}
