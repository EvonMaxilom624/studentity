<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use MongoDB\Database;
use MongoDB\Operation\FindOneAndUpdate;

/** Shared fixed-window bounds for the synthetic runtime only. Expiry is checked in MongoDB. */
final class SyntheticLoginLimiter
{
    public function __construct(private Database $database) {}

    public function attempt(string $key): bool
    {
        $expired = ['$lte' => [['$ifNull' => ['$expires', '$$NOW']], '$$NOW']];
        $row = $this->database->selectCollection('login_limits')->findOneAndUpdate(['_id' => $key], [['$set' => [
            'attempts' => ['$cond' => [$expired, 1, ['$min' => [6, ['$add' => [['$ifNull' => ['$attempts', 0]], 1]]]]]],
            'expires' => ['$cond' => [$expired, ['$dateAdd' => ['startDate' => '$$NOW', 'unit' => 'second', 'amount' => 60]], '$expires']],
        ]]], ['upsert' => true, 'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);

        return $row['attempts'] <= 5;
    }
}
