<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use MongoDB\Database;
use MongoDB\Driver\Session;

/** Current test-authority pins, not institutional legal approval. Shared by registration and reacknowledgment. */
final class SyntheticNoticeVersions
{
    /** Digest supplied by explicit publication authority, never auto-enrolled from restored data. */
    public static function metadataHash(mixed $notice): string
    {
        $row = (array) $notice;
        unset($row['admission_revision']);

        return SyntheticIdentityRegistry::hash($row);
    }

    public static function resolve(Database $database, Database $authority, string $terms, string $privacy): array
    {
        $result = [];
        foreach (['privacy_notice' => $privacy, 'terms' => $terms] as $kind => $version) {
            $pin = $authority->selectCollection('notices')->findOne(['_id' => config('synthetic_m1.notice_namespace', 'runtime').':'.$kind]);
            abort_if($pin === null || ! is_string($pin['metadata_hash'] ?? null) || ! preg_match('/\A[a-f0-9]{64}\z/D', $pin['metadata_hash']), 503);
            $notice = $database->selectCollection('official_notice_versions')->findOne(['_id' => $pin['version_id'], 'document_kind' => $kind, 'version_label' => $version, 'status' => 'active']);
            abort_if($notice === null || $notice['effective_at']->toDateTime()->getTimestamp() > time()
                || ! hash_equals($pin['content_hash'], bin2hex($notice['content_hash']->getData())) || ! hash_equals($pin['metadata_hash'], self::metadataHash($notice)), 409);
            $result[$kind] = is_array($notice) ? $notice : iterator_to_array($notice);
        }

        return $result;
    }

    public static function lock(Database $database, Database $authority, array $notices, Session $tx): void
    {
        foreach ($notices as $kind => $notice) {
            $pin = $authority->selectCollection('notices')->updateOne([
                '_id' => config('synthetic_m1.notice_namespace', 'runtime').':'.$kind, 'version_id' => $notice['_id'], 'content_hash' => bin2hex($notice['content_hash']->getData()), 'metadata_hash' => self::metadataHash($notice),
            ], ['$inc' => ['admission_revision' => 1]], ['session' => $tx]);
            abort_unless($pin->getMatchedCount() === 1, 409);
            $filter = $notice;
            unset($filter['admission_revision']);
            $filter['$expr'] = ['$lte' => ['$effective_at', '$$NOW']];
            $local = $database->selectCollection('official_notice_versions')->updateOne($filter, ['$inc' => ['admission_revision' => 1]], ['session' => $tx]);
            abort_unless($local->getMatchedCount() === 1, 409);
        }
    }
}
