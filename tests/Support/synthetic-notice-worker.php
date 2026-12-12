<?php

declare(strict_types=1);
use App\Infrastructure\SyntheticM1\SyntheticNoticeAcknowledgmentService;
use App\Infrastructure\SyntheticM1\SyntheticNoticeVersions;
use App\Infrastructure\SyntheticM1\SyntheticSelfAccess;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Contracts\Console\Kernel;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['synthetic_m1.notice_namespace' => $input['user']]);
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true) {
        throw new RuntimeException('Worker refused.');
    }
    $access = app(SyntheticStaffAccess::class);
    $barriers = $access->db()->selectCollection('notice_test_barriers');
    $wait = function (int $ready) use ($barriers, $input): void {
        $until = microtime(true) + 15;
        while (microtime(true) < $until) {
            if (($barriers->findOne(['_id' => $input['barrier']])['ready'] ?? 0) >= $ready) {
                return;
            }usleep(10000);
        }
        throw new RuntimeException('Worker deadline.');
    };
    if ($input['kind'] === 'publish') {
        $wait(1);
        $tx = $access->db()->getManager()->startSession();
        try {
            $tx->startTransaction();
            $pin = $access->authority()->selectCollection('notices')->findOne(['_id' => $input['user'].':terms'], ['session' => $tx]);
            $row = (array) $access->db()->selectCollection('official_notice_versions')->findOne(['_id' => $pin['version_id']], ['session' => $tx]);
            unset($row['admission_revision']);
            $row['_id'] = $input['newId'];
            $row['version_label'] = $input['newLabel'];
            $row['content_hash'] = new Binary(hash('sha256', 'SYNTHETIC CONCURRENT NOTICE '.$input['newId'], true));
            $row['effective_at'] = new UTCDateTime((time() - 1) * 1000);
            $access->db()->selectCollection('official_notice_versions')->insertOne($row, ['session' => $tx]);
            $access->db()->selectCollection('official_notice_versions')->updateOne(['_id' => $pin['version_id']], ['$set' => ['status' => 'retired']], ['session' => $tx]);
            $access->authority()->selectCollection('notices')->updateOne(['_id' => $pin['_id']], ['$set' => ['version_id' => $row['_id'], 'content_hash' => bin2hex($row['content_hash']->getData()), 'metadata_hash' => SyntheticNoticeVersions::metadataHash($row)]], ['session' => $tx]);
            $tx->commitTransaction();
        } finally {
            if ($tx->isInTransaction()) {
                $tx->abortTransaction();
            }$tx->endSession();
        }
        $barriers->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]]);
    } else {
        $barrier = function () use ($barriers, $input, $wait): void {
            $barriers->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]], ['upsert' => true]);
            $wait(2);
        };
        (new SyntheticNoticeAcknowledgmentService($access, new SyntheticSelfAccess($access), $barrier))->acknowledge($input['user'], $input['digest'], $input['body']);
    }
    echo json_encode(['status' => 200]);
} catch (HttpExceptionInterface $e) {
    echo json_encode(['status' => $e->getStatusCode()]);
} catch (Throwable $e) {
    echo json_encode(['status' => 500, 'type' => $e::class]);
}
