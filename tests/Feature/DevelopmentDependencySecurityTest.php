<?php

namespace Tests\Feature;

use App\Models\DevelopmentAccount;
use Illuminate\Support\Facades\Validator;
use Tests\Support\DevelopmentBrowser;
use Tests\TestCase;

final class DevelopmentDependencySecurityTest extends TestCase
{
    use DevelopmentBrowser;

    public function test_extreme_exponents_are_rejected_by_numeric_multiple_validation(): void
    {
        foreach (['1e10001', '1e-10001', '1E10001'] as $value) {
            self::assertTrue(Validator::make(['amount' => $value], ['amount' => 'numeric|multiple_of:2'])->fails());
        }
        self::assertTrue(Validator::make(['amount' => '4'], ['amount' => 'numeric|multiple_of:2'])->passes());
    }

    public function test_query_authorization_callbacks_apply_to_reads_and_updates(): void
    {
        $query = fn () => DevelopmentAccount::query()->where('_id', $this->accountId)->toBase()
            ->beforeQuery(fn ($builder) => $builder->where('enabled', false));
        self::assertNull($query()->first());
        self::assertSame(0, $query()->update(['enabled' => false]));
        $account = $this->database->selectCollection('development_accounts')->findOne(['_id' => $this->accountId]);
        self::assertTrue($account['enabled']);
    }

    public function test_increment_extra_cannot_evaluate_mongodb_expressions_or_field_references(): void
    {
        $collection = $this->database->selectCollection('development_accounts');
        $before = $collection->findOne(['_id' => $this->accountId]);
        foreach (['$password', ['$literal' => 'developer']] as $expression) {
            try {
                DevelopmentAccount::query()->where('_id', $this->accountId)->toBase()
                    ->incrementEach(['session_epoch' => 1], ['role' => $expression]);
                self::fail('Expression injection was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame($before['role'], $collection->findOne(['_id' => $this->accountId])['role']);
            }
        }
        $after = $collection->findOne(['_id' => $this->accountId]);
        self::assertSame($before['session_epoch'] ?? null, $after['session_epoch'] ?? null);
        self::assertSame($before['password'], $after['password']);
    }
}
