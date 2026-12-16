<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Identity\UserKind;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\RoleGrant;
use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;
use MongoDB\Driver\Session;

final class SyntheticAccountState
{
    public function __construct(private Database $database) {}

    public static function eligible(array|\ArrayAccess $user, bool $reset = false): bool
    {
        return $user['kind'] === 'student'
            ? in_array($user['account_state'], ['active', 'provisional', 'inactive', 'withdrawn', 'graduated'], true)
            : ! $reset && $user['account_state'] === 'active';
    }

    public function context(string $userId, Session $session): AuthorizationContext
    {
        $user = $this->database->selectCollection('users')->findOne(['_id' => $userId], ['session' => $session]);
        abort_if($user === null, 401);
        $grants = [];
        foreach ($this->database->selectCollection('role_grants')->find(['user_id' => $userId, 'is_active' => true, 'revoked_at' => ['$exists' => false]], ['session' => $session]) as $grant) {
            $grants[] = new RoleGrant($grant['_id'], UserKind::from($grant['role_name']), $grant['program_id'] ?? null, json_decode(json_encode($grant['permission_set'], JSON_THROW_ON_ERROR), true));
        }
        $epoch = (int) (string) $user['security_epoch'];

        return new AuthorizationContext($userId, UserKind::from($user['kind']), $user['account_state'], $epoch, $epoch, str_repeat('0', 64), time(), time() + 600, null, null, $grants);
    }

    public function lock(string $userId, int $epoch, Session $session): AuthorizationContext
    {
        $result = $this->database->selectCollection('users')->updateOne(['_id' => $userId, 'security_epoch' => $epoch], ['$inc' => ['auth_admission_revision' => 1]], ['session' => $session]);
        abort_unless($result->getMatchedCount() === 1, 401);

        return $this->context($userId, $session);
    }

    public static function credentialFingerprint(Database $database, string $userId, ?Session $session = null): string
    {
        $rows = $database->selectCollection('credentials')->find(['user_id' => $userId, 'credential_type' => 'password', 'invalidated_at' => ['$exists' => false]], $session ? ['session' => $session] : [])->toArray();

        return self::fingerprint($rows);
    }

    public static function fingerprint(array $rows): string
    {
        $values = [];
        foreach ($rows as $row) {
            $values[] = [$row['_id'], $row['secret_hash'] ?? null];
        }
        usort($values, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    /** Only a new registration transaction may enroll an account; missing authority is not first login. */
    public function bootstrap(AuthorizationContext $context, Session $session): void
    {
        (new Database($this->database->getManager(), 'studentity_synthetic_m1_authority'))->selectCollection('accounts')->insertOne([
            '_id' => $context->userId, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest(),
            'credential_fingerprint' => self::credentialFingerprint($this->database, $context->userId, $session),
        ], ['session' => $session]);
    }

    /** Recovery pins survive application-only restores; legacy enrolled fixtures have no email pin. */
    public static function emailSafe(Database $database, string $userId, ?Session $session = null): bool
    {
        $row = (new Database($database->getManager(), 'studentity_synthetic_m1_authority'))->selectCollection('accounts')->findOne(['_id' => $userId], $session ? ['session' => $session] : []);

        return $row && ! isset($row['recovery_hold']) && (! isset($row['email_fingerprint']) || hash_equals($row['email_fingerprint'], SyntheticRecoveryService::emails($database, $userId, $session)));
    }

    public function checkpoint(AuthorizationContext $context, Session $session): void
    {
        abort_unless(LocalRoleAccounts::ready($this->database, $context->userId, $session), 401);
        if (! self::emailSafe($this->database, $context->userId, $session)) {
            throw new SecurityStateUnavailable('Recovered email checkpoint mismatch.');
        }
        $accounts = (new Database($this->database->getManager(), 'studentity_synthetic_m1_authority'))->selectCollection('accounts');
        $locked = $accounts->updateOne([
            '_id' => $context->userId, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest(),
            'credential_fingerprint' => self::credentialFingerprint($this->database, $context->userId, $session),
        ], ['$inc' => ['auth_admission_revision' => 1]], ['session' => $session]);
        if ($locked->getMatchedCount() !== 1) {
            throw new SecurityStateUnavailable('Synthetic checkpoint mismatch.');
        }
    }
}
