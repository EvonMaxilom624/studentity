<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Models\AuthenticatedUser;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

final class SyntheticCredentialProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $alias = $credentials['identifier'] ?? null;
        if (! is_string($alias) || strlen($alias) > 254) {
            return null;
        }
        $db = app('db')->connection('mongodb')->getDatabase();
        $email = $db->selectCollection('user_emails')->findOne(['email_normalized' => strtolower(trim($alias)), 'is_current' => true, 'verified_at' => ['$exists' => true]]);
        $id = $email['user_id'] ?? null;
        if ($id === null) {
            $user = $db->selectCollection('users')->findOne(['system_id' => $alias, 'kind' => 'student']);
            $id = $user['_id'] ?? null;
        }
        if ($id === null) {
            return null;
        }
        $user = AuthenticatedUser::find($id);

        return $user && in_array($user->account_state, ['active', 'provisional', 'inactive', 'withdrawn', 'graduated'], true) ? $user : null;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials)
    {
        $password = $credentials['password'] ?? null;
        $rows = app('db')->connection('mongodb')->getDatabase()->selectCollection('credentials')->find(['user_id' => (string) $user->getAuthIdentifier(), 'credential_type' => 'password', 'invalidated_at' => ['$exists' => false]])->toArray();

        return is_string($password) && strlen($password) <= 72 && count($rows) === 1 && is_string($rows[0]['secret_hash'] ?? null) && $this->hasher->check($password, $rows[0]['secret_hash']);
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false) {}
}
