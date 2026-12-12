<?php

namespace App\Infrastructure\SyntheticDemo;

use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\SyntheticM1\SyntheticNoticeVersions;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;

final class DemoSetup
{
    public const NOTICE = 'Synthetic demonstration only. Use fictional details and an @example.invalid address. Saved drafts are not official submissions, identity verification or processing consent.';

    public const PROGRAMS = [
        ['id' => 'd1700000-0000-4000-8000-000000000001', 'departmentId' => 'd1700000-0000-4000-8000-000000000010', 'label' => 'BS Information Technology (demo)'],
        ['id' => 'd1700000-0000-4000-8000-000000000002', 'departmentId' => 'd1700000-0000-4000-8000-000000000010', 'label' => 'BS Computer Science (demo)'],
    ];

    public static function database(): Database
    {
        return new Database(app(SyntheticStaffAccess::class)->db()->getManager(), 'studentity_synthetic_demo');
    }

    public function schema(bool $initialize = false): void
    {
        if (config('synthetic_demo.enabled') !== true) {
            throw new SecurityStateUnavailable('Demo unavailable.');
        }
        // Allow local/testing environments OR production with hosted demo database configured.
        $isLocalEnvironment = app()->environment('local', 'testing');
        $isHostedDemo = app()->environment('production') && env('STUDENTITY_DEMO_HOSTED_MONGODB', false) === true;
        if (! ($isLocalEnvironment || $isHostedDemo)) {
            throw new SecurityStateUnavailable('Demo unavailable.');
        }
        $string = ['bsonType' => 'string'];
        $object = static fn (array $keys) => ['bsonType' => 'object', 'additionalProperties' => false, 'required' => $keys, 'properties' => array_fill_keys($keys, $string)];
        $fields = ['_id' => $string, 'namespace' => $string, 'revision' => ['bsonType' => 'int', 'minimum' => 1], 'profile' => $object(['displayName', 'city', 'about']), 'questionnaire' => $object(['preference', 'goal', 'note']), 'updated_at' => ['bsonType' => 'date']];
        $validator = ['$jsonSchema' => ['bsonType' => 'object', 'additionalProperties' => false, 'required' => array_keys($fields), 'properties' => $fields]];
        $db = self::database();
        $infos = iterator_to_array($db->listCollections(['filter' => ['name' => 'student_drafts_v1']]));
        if (! $infos && $initialize) {
            $db->createCollection('student_drafts_v1', ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
            $infos = iterator_to_array($db->listCollections(['filter' => ['name' => 'student_drafts_v1']]));
        }
        $options = $infos ? json_decode(json_encode($infos[0]->getOptions()), true) : [];
        if (! $infos || ($options['validator'] ?? null) != $validator || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
            throw new SecurityStateUnavailable('Initialize the demo first; schema is never repaired automatically.');
        }
    }

    public function initialize(): void
    {
        $this->schema(true);
        $access = app(SyntheticStaffAccess::class);
        $db = $access->db();
        $a = $access->authority();
        $ns = config('synthetic_demo.namespace');
        $map = array_column(self::PROGRAMS, 'departmentId', 'id');
        $catalogue = $a->selectCollection('academic_catalogue')->findOne(['_id' => $ns]);
        if (! $catalogue) {
            $a->selectCollection('academic_catalogue')->insertOne(['_id' => $ns, 'programDepartments' => (object) $map, 'yearLevels' => [1, 2, 3, 4]]);
        } elseif (json_decode(json_encode($catalogue['programDepartments']), true) != $map) {
            throw new SecurityStateUnavailable('Demo catalogue differs; no repair.');
        }
        foreach (['privacy_notice', 'terms'] as $kind) {
            $hash = hash('sha256', self::NOTICE.':'.$kind, true);
            $row = $db->selectCollection('official_notice_versions')->findOne(['document_kind' => $kind, 'version_label' => $ns]);
            if (! $row) {
                $row = ['_id' => (string) Str::uuid(), 'document_kind' => $kind, 'version_label' => $ns, 'content_hash' => new Binary($hash), 'effective_at' => new UTCDateTime((time() - 10) * 1000), 'approval_id' => (string) Str::uuid(), 'stored_object_id' => (string) Str::uuid(), 'status' => 'active', 'schema_version' => 1];
                $db->selectCollection('official_notice_versions')->insertOne($row);
            }
            if ($row['status'] !== 'active' || ! hash_equals($hash, $row['content_hash']->getData())) {
                throw new SecurityStateUnavailable('Demo notice differs; no repair.');
            }
            $pin = $a->selectCollection('notices')->findOne(['_id' => $ns.':'.$kind]);
            if (! $pin) {
                $a->selectCollection('notices')->insertOne(['_id' => $ns.':'.$kind, 'version_id' => $row['_id'], 'content_hash' => bin2hex($hash), 'metadata_hash' => SyntheticNoticeVersions::metadataHash($row), 'fixture_owner' => $ns]);
            } elseif ($pin['version_id'] !== $row['_id'] || ! hash_equals($pin['metadata_hash'], SyntheticNoticeVersions::metadataHash($row))) {
                throw new SecurityStateUnavailable('Demo notice pin differs; no repair.');
            }
        }
    }
}
