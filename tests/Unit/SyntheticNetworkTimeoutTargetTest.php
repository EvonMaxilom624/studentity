<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SyntheticNetworkTimeoutTargetTest extends TestCase
{
    public function test_fault_targets_are_closed_to_the_exact_namespace_and_command(): void
    {
        require_once dirname(__DIR__).'/Support/synthetic-network-guard.php';
        $authority = 'studentity_synthetic_m1_authority';
        foreach ([
            ['stall_handshake', ['hello' => 1, '$db' => 'admin']],
            ['stall_before_commit', ['commitTransaction' => 1, '$db' => 'admin']],
            ['stall_authority_read', ['find' => 'accounts', '$db' => $authority]],
            ['stall_receipt_read', ['find' => 'recovery_completion_receipts_v1', '$db' => $authority]],
            ['stall_delivery_read', ['find' => 'recovery_mailbox_v1', '$db' => $authority]],
            ['stall_delivery_insert', ['insert' => 'recovery_mailbox_v1', '$db' => $authority]],
        ] as [$mode, $doc]) {
            self::assertTrue(syntheticNetworkStallTarget($mode, $doc));
            self::assertFalse(syntheticNetworkStallTarget($mode, array_replace($doc, ['$db' => 'studentity_test_m0'])));
            self::assertFalse(syntheticNetworkStallTarget($mode, ['dropDatabase' => 1, '$db' => $doc['$db']]));
        }
        self::assertFalse(syntheticNetworkStallTarget('stall_after_commit', ['commitTransaction' => 1, '$db' => 'admin']), 'Reply stalls require a confirmed successful upstream response.');
        self::assertFalse(syntheticNetworkStallTarget('before_commit', ['commitTransaction' => 1, '$db' => 'admin']));
        self::assertFalse(syntheticNetworkStallTarget('stall_arbitrary', ['find' => 'accounts', '$db' => $authority]));
    }
}
