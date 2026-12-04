<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Session;

/** Closed event vocabulary. No request payload, alias, password, cookie or token is accepted. */
class SyntheticAuthenticationAudit
{
    public function record(Database $database, bool $allowed, ?string $actor, ?Session $session = null): void
    {
        $event = ['_id' => (string) Str::uuid(), 'action' => 'authentication.decision', 'target_type' => 'account',
            'correlation_id' => (string) Str::uuid(), 'event_redacted' => (object) ['allowed' => $allowed],
            'occurred_at' => new UTCDateTime, 'schema_version' => 1];
        if ($actor !== null) {
            $event['actor_user_id'] = $actor;
        }
        $event['event_hash'] = new Binary(hash('sha256', json_encode($event, JSON_THROW_ON_ERROR), true));
        $database->selectCollection('audit_events')->insertOne($event, $session === null ? [] : ['session' => $session]);
    }
}
