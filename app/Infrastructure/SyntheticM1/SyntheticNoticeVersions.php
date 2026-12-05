<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use MongoDB\Database;

/** Current test-authority pins, not institutional legal approval. Shared by registration and reacknowledgment. */
final class SyntheticNoticeVersions
{
    public static function resolve(Database $database, Database $authority, string $terms, string $privacy): array
    {
        $result = [];
        foreach (['privacy_notice' => $privacy, 'terms' => $terms] as $kind => $version) {
            $pin = $authority->selectCollection('notices')->findOne(['_id' => config('synthetic_m1.notice_namespace', 'runtime').':'.$kind]);
            abort_if($pin === null, 503);
            $notice = $database->selectCollection('official_notice_versions')->findOne(['_id' => $pin['version_id'], 'document_kind' => $kind, 'version_label' => $version, 'status' => 'active']);
            abort_if($notice === null || $notice['effective_at']->toDateTime()->getTimestamp() > time()
                || ! hash_equals($pin['content_hash'], bin2hex($notice['content_hash']->getData())), 409);
            $result[$kind] = is_array($notice) ? $notice : iterator_to_array($notice);
        }

        return $result;
    }
}
