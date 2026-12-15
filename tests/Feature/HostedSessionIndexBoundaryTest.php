<?php

namespace Tests\Feature;

use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\SyntheticM1\EncryptedSessionLabSchema;
use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Database;
use MongoDB\Model\CollectionInfo;
use MongoDB\Model\IndexInfo;
use Tests\TestCase;

final class HostedSessionIndexBoundaryTest extends TestCase
{
    public function test_hosted_requests_cannot_repair_missing_indexes(): void
    {
        $this->app->instance('env', 'production');
        config(['synthetic_m1.enabled' => true, 'synthetic_m1.hosted' => true,
            'synthetic_m1.uri' => 'mongodb+srv://database.example.invalid/',
            'app.url' => 'https://studentity.onrender.com']);
        foreach (['mfa_key', 'authentication_key', 'registration_key'] as $key) {
            config(['synthetic_m1.'.$key => 'base64:'.base64_encode(random_bytes(32))]);
        }
        // Only primary/hello are read from local rs0. Collection/index snapshots
        // are doubles; this regression never removes or modifies a live index.
        $real = (new Client('mongodb://127.0.0.1:27017/?replicaSet=rs0'))->selectDatabase('studentity_synthetic_m1_sessions');
        $db = \Mockery::mock(Database::class);
        $db->shouldReceive('getDatabaseName')->andReturn('studentity_synthetic_m1_sessions');
        $db->shouldReceive('getManager')->andReturn($real->getManager());
        $db->shouldReceive('command')->andReturnUsing(fn ($command) => $real->command($command));
        $db->shouldReceive('listCollections')->andReturn(new \ArrayIterator([new CollectionInfo([
            'name' => 'envelopes_v1', 'type' => 'collection', 'options' => [
                'validator' => EncryptedSessionLabSchema::validator(), 'validationLevel' => 'strict', 'validationAction' => 'error'],
        ])]));
        $collection = \Mockery::mock(Collection::class);
        $collection->shouldReceive('listIndexes')->andReturn(new \ArrayIterator([
            new IndexInfo(['name' => '_id_', 'key' => ['_id' => 1], 'v' => 2]),
        ]));
        $collection->shouldNotReceive('createIndex');
        $db->shouldReceive('selectCollection')->with('envelopes_v1')->andReturn($collection);
        $this->expectException(SecurityStateUnavailable::class);
        EncryptedSessionLabSchema::ensure($db);
    }
}
